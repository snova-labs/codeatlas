<?php

declare(strict_types=1);

namespace CodeAtlas\Analyzers\Jobs\Extraction;

use CodeAtlas\Analyzers\Jobs\DTOs\JobChain;
use CodeAtlas\Core\Ast\TypeRenderer;
use CodeAtlas\Core\Parser\ParsedFile;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * Finds job chains and batches.
 *
 *     Bus::chain([new A, new B, new C])->dispatch();
 *     SendInvoice::withChain([new Settle])->dispatch();
 *     Bus::batch([new A, new B])->then(...)->dispatch();
 *
 * A chain is ordered and a batch is not, which is the whole difference
 * between them: a chain's second job runs only if the first succeeded.
 * Both are read, and the ordering of a chain is kept as written.
 */
final class ChainExtractor
{
    private const CHAIN_METHODS = ['chain', 'withChain'];

    private const BATCH_METHOD = 'batch';

    private const BUS_SUFFIX = '\\Bus';

    private const BUS_NAMES = ['Illuminate\Support\Facades\Bus', 'Bus'];

    private readonly NodeFinder $finder;

    private readonly TypeRenderer $types;

    public function __construct(private readonly ParsedFile $file)
    {
        $this->finder = new NodeFinder();
        // resolve(Name) honours an already-absolute \App\Jobs\X; going
        // through the raw string loses that, because Name::toString()
        // drops the leading backslash and the file then prepends its own
        // namespace.
        $this->types = new TypeRenderer($file);
    }

    /**
     * Ordered chains.
     *
     * @return list<JobChain>
     */
    public function chains(): array
    {
        return $this->collect(self::CHAIN_METHODS);
    }

    /**
     * Batches, returned in the same shape; their order carries no meaning.
     *
     * @return list<JobChain>
     */
    public function batches(): array
    {
        return $this->collect([self::BATCH_METHOD]);
    }

    /**
     * @param list<string> $methods
     *
     * @return list<JobChain>
     */
    private function collect(array $methods): array
    {
        $found = [];

        /** @var list<Class_> $classes */
        $classes = $this->finder->findInstanceOf($this->file->ast(), Class_::class);

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $namespace = $this->file->namespace();
            $fqcn = $namespace === null
                ? $class->name->toString()
                : $namespace . '\\' . $class->name->toString();

            foreach ($class->getMethods() as $method) {
                foreach ($this->inMethod($method, $fqcn, $methods) as $chain) {
                    $found[] = $chain;
                }
            }
        }

        return $found;
    }

    /**
     * @param list<string> $methods
     *
     * @return list<JobChain>
     */
    private function inMethod(ClassMethod $method, string $class, array $methods): array
    {
        $chains = [];
        $name = $method->name->toString();

        /** @var list<StaticCall> $statics */
        $statics = $this->finder->findInstanceOf($method, StaticCall::class);

        foreach ($statics as $call) {
            if (!$call->name instanceof Identifier || !in_array($call->name->toString(), $methods, true)) {
                continue;
            }

            if (!$call->class instanceof Name) {
                continue;
            }

            $receiver = ltrim($this->types->resolve($call->class), '\\');
            $jobs = $this->jobsIn($call->args);

            if ($jobs === []) {
                continue;
            }

            // Job::withChain([...]) puts the receiver at the head of the
            // run: it is the job the chain hangs off.
            $isBus = in_array($receiver, self::BUS_NAMES, true) || str_ends_with($receiver, self::BUS_SUFFIX);

            if (!$isBus && !TypeRenderer::isBuiltin($receiver)) {
                $jobs = [$receiver, ...$jobs];
            }

            $chains[] = new JobChain(
                jobs: $jobs,
                class: $class,
                method: $name,
                line: $call->getStartLine(),
            );
        }

        /** @var list<MethodCall> $instances */
        $instances = $this->finder->findInstanceOf($method, MethodCall::class);

        foreach ($instances as $call) {
            if (!$call->name instanceof Identifier || !in_array($call->name->toString(), $methods, true)) {
                continue;
            }

            $jobs = $this->jobsIn($call->args);

            if ($jobs === []) {
                continue;
            }

            $chains[] = new JobChain(
                jobs: $jobs,
                class: $class,
                method: $name,
                line: $call->getStartLine(),
            );
        }

        return $chains;
    }

    /**
     * The job classes in the array argument, in order.
     *
     * Both `new A` and `A::class` are accepted, since Laravel takes
     * either. An entry that is neither is skipped rather than guessed at,
     * so a partially dynamic chain yields the part that is static.
     *
     * Keyed arbitrarily rather than by position: a named argument gives
     * getArgs() a string key, and this only iterates — foreach keeps
     * insertion order whatever the keys are.
     *
     * @param array<Arg|\PhpParser\Node\VariadicPlaceholder> $args
     *
     * @return list<string>
     */
    private function jobsIn(array $args): array
    {
        foreach ($args as $arg) {
            if (!$arg instanceof Arg || !$arg->value instanceof Array_) {
                continue;
            }

            $jobs = [];

            foreach ($arg->value->items as $item) {
                if (!$item instanceof ArrayItem) {
                    continue;
                }

                $fqcn = $this->classOf($item->value);

                if ($fqcn !== null) {
                    $jobs[] = $fqcn;
                }
            }

            if ($jobs !== []) {
                return $jobs;
            }
        }

        return [];
    }

    private function classOf(Expr $expr): ?string
    {
        if ($expr instanceof New_ && $expr->class instanceof Name) {
            $fqcn = ltrim($this->types->resolve($expr->class), '\\');

            return TypeRenderer::isBuiltin($fqcn) ? null : $fqcn;
        }

        if ($expr instanceof ClassConstFetch
            && $expr->name instanceof Identifier
            && $expr->name->toString() === 'class'
            && $expr->class instanceof Name) {
            $fqcn = ltrim($this->types->resolve($expr->class), '\\');

            return TypeRenderer::isBuiltin($fqcn) ? null : $fqcn;
        }

        return null;
    }
}
