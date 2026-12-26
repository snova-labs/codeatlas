<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\Extraction;

use CodeAtlas\Analyzers\Jobs\DTOs\JobData;
use CodeAtlas\Analyzers\Jobs\Enums\UniquenessKind;
use CodeAtlas\Core\Ast\ClassShape;
use CodeAtlas\Core\Ast\ClassShapeExtractor;
use CodeAtlas\Core\Ast\MethodShape;
use CodeAtlas\Core\Ast\PropertyReader;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Reads a job class: its queue configuration, its uniqueness contract and
 * the middleware it puts itself behind.
 *
 * Framework names are matched as strings. Nothing here imports Laravel,
 * and nothing is executed.
 */
final class JobExtractor
{
    private const QUEUED_INTERFACE = 'Illuminate\Contracts\Queue\ShouldQueue';

    private const BATCHABLE_TRAIT = 'Illuminate\Bus\Batchable';

    /** Interface suffix => what it means for the lock. */
    private const UNIQUENESS = [
        'ShouldBeUniqueUntilProcessing' => UniquenessKind::UntilProcessing,
        'ShouldBeUnique' => UniquenessKind::Unique,
    ];

    private const MIDDLEWARE_METHOD = 'middleware';

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        // See ChainExtractor: resolve(Name) keeps an absolute name absolute.
        $this->types = new TypeRenderer($file);
    }

    /**
     * @return list<JobData>
     */
    public function extractAll(): array
    {
        $jobs = [];
        $reader = new PropertyReader($this->file);
        $shapes = (new ClassShapeExtractor($this->file))->extractAll();

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($shapes as $shape) {
            $class = $this->classFor($classes, $shape);

            if ($class === null) {
                continue;
            }

            $jobs[] = $this->job($shape, $class, $reader);
        }

        return $jobs;
    }

    /**
     * @param list<Class_> $classes
     */
    private function classFor(array $classes, ClassShape $shape): ?Class_
    {
        foreach ($classes as $class) {
            if ($class->name !== null && $class->name->toString() === $shape->name) {
                return $class;
            }
        }

        return null;
    }

    private function job(ClassShape $shape, Class_ $class, PropertyReader $reader): JobData
    {
        return new JobData(
            fqcn: $shape->fqcn,
            name: $shape->name,
            namespace: $shape->namespace,
            queue: $reader->string($class, 'queue'),
            connection: $reader->string($class, 'connection'),
            tries: $reader->int($class, 'tries'),
            timeout: $reader->int($class, 'timeout'),
            backoff: $reader->ints($class, 'backoff') ?? [],
            uniqueness: $this->uniqueness($shape),
            batchable: $this->usesBatchable($shape),
            queued: $this->isQueued($shape),
            abstract: $shape->abstract,
            middleware: $this->middleware($class),
            methods: array_map(static fn(MethodShape $m): string => $m->name, $shape->declaredMethods()),
            dispatchSites: [],
            chains: [],
            line: $shape->lineStart,
        );
    }

    private function isQueued(ClassShape $shape): bool
    {
        foreach ($shape->interfaces as $interface) {
            if ($interface === self::QUEUED_INTERFACE || str_ends_with($interface, '\\ShouldQueue')) {
                return true;
            }
        }

        return false;
    }

    private function usesBatchable(ClassShape $shape): bool
    {
        foreach ($shape->traits as $trait) {
            if ($trait === self::BATCHABLE_TRAIT || str_ends_with($trait, '\\Batchable')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The strongest uniqueness contract the class implements.
     *
     * UniqueUntilProcessing is checked first because a class implementing
     * it also matches a suffix test for ShouldBeUnique.
     */
    private function uniqueness(ClassShape $shape): ?UniquenessKind
    {
        foreach (self::UNIQUENESS as $suffix => $kind) {
            foreach ($shape->interfaces as $interface) {
                if ($interface === $suffix || str_ends_with($interface, '\\' . $suffix)) {
                    return $kind;
                }
            }
        }

        return null;
    }

    /**
     * Classes returned by `middleware()`.
     *
     *     public function middleware(): array
     *     {
     *         return [new RateLimited('reports'), new WithoutOverlapping()];
     *     }
     *
     * Only the instantiations are read; anything built up in statements is
     * left alone rather than half-interpreted.
     *
     * @return list<string>
     */
    private function middleware(Class_ $class): array
    {
        $found = [];

        foreach ($class->getMethods() as $method) {
            if ($method->name->toString() !== self::MIDDLEWARE_METHOD) {
                continue;
            }

            foreach ($this->instantiations($method) as $fqcn) {
                $found[$fqcn] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * @return list<string>
     */
    private function instantiations(ClassMethod $method): array
    {
        $names = [];

        /** @var list<New_> $news */
        $news = $this->finder->findInstanceOf($method, New_::class);

        foreach ($news as $new) {
            if (!$new->class instanceof Name) {
                continue;
            }

            $fqcn = $this->types->resolve($new->class);

            if (!TypeRenderer::isBuiltin($fqcn)) {
                $names[] = ltrim($fqcn, '\\');
            }
        }

        return $names;
    }
}
