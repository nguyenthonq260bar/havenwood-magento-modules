<?php
/**
 * Cancels the booking when the Magento order is cancelled.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Observer;

use Company\InstallationBooking\Model\BookingManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

class CancelBookingOnOrderCancel implements ObserverInterface
{
    /**
     * @param BookingManager $bookingManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly BookingManager $bookingManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order instanceof OrderInterface || !$order->getEntityId()) {
            return;
        }

        try {
            $this->bookingManager->cancelByOrder((int)$order->getEntityId(), 'Magento order was cancelled');
        } catch (\Throwable $exception) {
            $this->logger->error(
                sprintf(
                    'Installation booking was not cancelled for order %s: %s',
                    (string)$order->getIncrementId(),
                    $exception->getMessage()
                )
            );
        }
    }
}
