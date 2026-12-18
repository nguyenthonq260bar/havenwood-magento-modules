<?php
/**
 * Shows the installation booking inside the admin order view.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Block\Adminhtml\Order;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\Booking as BookingModel;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;

class Booking extends Template
{
    private ?BookingModel $booking = null;

    private bool $isLoaded = false;

    /**
     * @param Template\Context $context
     * @param BookingRepositoryInterface $bookingRepository
     * @param Registry $registry
     * @param array<string, mixed> $data
     */
    public function __construct(
        Template\Context $context,
        private readonly BookingRepositoryInterface $bookingRepository,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return BookingModel|null
     */
    public function getBooking(): ?BookingModel
    {
        if ($this->isLoaded) {
            return $this->booking;
        }

        $this->isLoaded = true;
        $order = $this->registry->registry('sales_order') ?: $this->registry->registry('current_order');

        if ($order && $order->getId()) {
            $this->booking = $this->bookingRepository->getByOrderId((int)$order->getId());
        }

        return $this->booking;
    }

    /**
     * @return string
     */
    public function getStatusLabel(): string
    {
        $booking = $this->getBooking();

        return $booking ? $booking->getStatusLabel() : '';
    }

    /**
     * @return string
     */
    public function getBookingUrl(): string
    {
        $booking = $this->getBooking();

        return $booking
            ? $this->getUrl('installationbooking/booking/view', ['booking_id' => $booking->getId()])
            : '';
    }
}
