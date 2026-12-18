<?php
/**
 * Safety net: creates a pending booking for orders that have the installation
 * service but no booking (for example when the observer failed).
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Cron;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\Booking;
use Company\InstallationBooking\Model\BookingFactory;
use Company\InstallationBooking\Model\Config;
use Company\InstallationBooking\Model\HistoryWriter;
use Company\InstallationBooking\Model\Eligibility;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Psr\Log\LoggerInterface;

class ReconcileBookings
{
    private const LOOKBACK_DAYS = 30;

    private const LOCK_NAME = 'company_installation_booking_reconcile';

    /**
     * @param Config $config
     * @param Eligibility $eligibility
     * @param BookingRepositoryInterface $bookingRepository
     * @param BookingFactory $bookingFactory
     * @param HistoryWriter $historyWriter
     * @param OrderCollectionFactory $orderCollectionFactory
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly Eligibility $eligibility,
        private readonly BookingRepositoryInterface $bookingRepository,
        private readonly BookingFactory $bookingFactory,
        private readonly HistoryWriter $historyWriter,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        // Không cho 2 tiến trình cron chạy cùng lúc (tránh tạo booking trùng).
        if (!$this->lockManager->lock(self::LOCK_NAME, 1)) {
            return;
        }

        try {
            $this->reconcile();
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
    }

    /**
     * @return void
     */
    private function reconcile(): void
    {
        $from = date('Y-m-d H:i:s', strtotime('-' . self::LOOKBACK_DAYS . ' days'));

        $collection = $this->orderCollectionFactory->create()
            ->addFieldToFilter('created_at', ['gteq' => $from])
            ->addFieldToFilter('status', [
                'nin' => [Order::STATE_CANCELED, Order::STATE_CLOSED, Order::STATE_COMPLETE],
            ]);

        $created = 0;
        foreach ($collection as $order) {
            try {
                if ($this->bookingRepository->getByOrderId((int)$order->getId())) {
                    continue;
                }

                if (!$this->eligibility->isAvailableForOrder($order)) {
                    continue;
                }

                $booking = $this->bookingFactory->create();
                $booking->setData([
                    'order_id' => (int)$order->getId(),
                    'order_increment_id' => (string)$order->getIncrementId(),
                    'customer_id' => $order->getCustomerIsGuest() ? null : ((int)$order->getCustomerId() ?: null),
                    'customer_email' => (string)$order->getCustomerEmail(),
                    'customer_name' => trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname()),
                    'status' => Booking::STATUS_PENDING,
                ]);
                $this->bookingRepository->save($booking);

                $this->historyWriter->log(
                    (int)$booking->getId(),
                    'created_by_cron',
                    null,
                    Booking::STATUS_PENDING,
                    'Order contains the installation service but had no booking'
                );
                $created++;
            } catch (\Throwable $exception) {
                $this->logger->error(
                    sprintf(
                        'Installation booking reconciliation failed for order %s: %s',
                        (string)$order->getIncrementId(),
                        $exception->getMessage()
                    )
                );
            }
        }

        if ($created > 0) {
            $this->logger->info(sprintf('Installation booking reconciliation created %d booking(s).', $created));
        }
    }
}
