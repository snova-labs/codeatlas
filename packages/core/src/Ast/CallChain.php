<?php

declare(strict_types=1);

namespace CodeAtlas\Core\Ast;

/**
 * One fluent call chain rooted at a receiver whose class is known:
 *
 *   User::query()->where('active', true)->first()
 *   -> rootFqcn App\Models\User, methods ['query', 'where', 'first']
 *
 *   $this->model->newQuery()->get()
 *   -> rootFqcn App\Models\Order, methods ['newQuery', 'get']
 *
 * CallSite answers "which classes does this method call". A chain answers
 * "what sequence of calls was made on one receiver", which is the only
 * way to see a query builder: every link after the first has a receiver
 * that is the return value of the link before it, so each one on its own
 * resolves to nothing.
 *
 * `methods` is in source order, outermost last. A chain is recorded only
 * when every link names its method statically and the root resolves to a
 * class; one dynamic link discards the whole chain rather than reporting
 * a partial sequence that reads as complete.
 */
final readonly class CallChain
{
    public const KIND_INSTANCE = 'instance';

    public const KIND_STATIC = 'static';

    /**
     * @param list<string> $methods
     */
    public function __construct(
        public string $rootFqcn,
        public array $methods,
        public int $line,
        public string $kind = self::KIND_INSTANCE,
        public ?string $via = null,
    ) {}

    public function length(): int
    {
        return count($this->methods);
    }

    /**
     * The first call in the chain — the one made directly on the root.
     */
    public function entryMethod(): string
    {
        return $this->methods[0];
    }

    /**
     * The chain as source-like text: "App\Models\User::query()->first()".
     */
    public function reference(): string
    {
        $calls = array_map(static fn(string $m): string => $m . '()', $this->methods);

        return $this->rootFqcn . '::' . implode('->', $calls);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'root' => $this->rootFqcn,
            'methods' => $this->methods,
            'kind' => $this->kind,
            'via' => $this->via,
            'line' => $this->line,
        ];
    }
}
