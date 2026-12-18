<?php
/**
 * Cron: đối soát các payOS transaction còn PENDING.
 */
declare(strict_types=1);

namespace Company\PayOS\Cron;

use Company\PayOS\Model\Reconciliation\PaymentReconciler;
use Psr\Log\LoggerInterface;

class ReconcilePayments
{
    /**
     * @param PaymentReconciler $reconciler
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly PaymentReconciler $reconciler,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        try {
            $summary = $this->reconciler->run();
            $this->logger->info('payOS reconciliation cron finished', $summary);
        } catch (\Throwable $exception) {
            $this->logger->error('payOS reconciliation cron failed: ' . $exception->getMessage());
        }
    }
}
