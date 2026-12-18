<?php
/**
 * Creates the installation booking once the order has an id.
 *
 * Errors must never break order placement, so everything is caught and logged;
 * the reconciliation cron picks up missed bookings.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Observer;

use Company\InstallationBooking\Model\BookingManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

class CreateBookingAfterOrder implements ObserverInterface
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
        $quote = $observer->getEvent()->getQuote();

        if (!$order instanceof OrderInterface || !$quote instanceof Quote) {
            return;
        }

        try {
            $this->bookingManager->createFromQuote($quote, $order);
        } catch (\Throwable $exception) {
            $this->logger->error(
                sprintf(
                    'Installation booking was not created for order %s: %s',
                    (string)$order->getIncrementId(),
                    $exception->getMessage()
                ),
                ['exception' => $exception]
            );
        }
    }
}
