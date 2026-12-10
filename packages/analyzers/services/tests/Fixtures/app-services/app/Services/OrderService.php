<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Repositories\OrderRepository;
use App\Support\Concerns\LogsActivity;
use App\Support\Contracts\OrderServiceInterface;
use Psr\Log\LoggerInterface;

class OrderService extends AbstractService implements OrderServiceInterface
{
    use LogsActivity;

    private NotificationService $notifier;

    private LoggerInterface $logger;

    public function __construct(
        private readonly OrderRepository $orders,
        NotificationService $notifier,
        LoggerInterface $logger,
        private readonly ?AuditService $audit = null,
        private readonly string $region = 'eu',
    ) {
        $this->notifier = $notifier;
        $this->logger = $logger;
    }

    public function name(): string
    {
        return 'orders';
    }

    public function place(array $data): mixed
    {
        $order = $this->orders->create($data);
        $this->orders->touch($order);
        $this->notifier->sendReceipt($order);

        return $order;
    }

    public function lookup(int $id): ?Order
    {
        return Order::query();
    }

    protected function tidy(): void
    {
        $this->orders->touch(new Order());
    }
}
