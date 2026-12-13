<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Order;
use App\Support\Concerns\Paginates;
use App\Support\Contracts\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Model inferred from the constructor -- the highest-confidence route.
 */
class OrderRepository extends AbstractRepository implements OrderRepositoryInterface
{
    use Paginates;

    private LoggerInterface $logger;

    public function __construct(
        private readonly Order $model,
        LoggerInterface $logger,
        private readonly AuditRepository $audits,
    ) {
        $this->logger = $logger;
    }

    public function recent(): array
    {
        return $this->model->newQuery()->where('status', 'open')->orderBy('id')->get();
    }

    public function find(int $id)
    {
        return $this->model->newQuery()->find($id);
    }

    /**
     * No query here -- a mapping helper, so it must stay out of
     * query_methods even though the class is full of queries.
     */
    public function label(string $status): string
    {
        return ucfirst($status);
    }
}
