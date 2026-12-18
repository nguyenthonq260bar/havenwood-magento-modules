<?php
/**
 * Installation booking service contract.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Api;

use Company\InstallationBooking\Model\Booking;
use Magento\Framework\Exception\NoSuchEntityException;

interface BookingRepositoryInterface
{
    /**
     * @param int $bookingId
     * @return Booking
     * @throws NoSuchEntityException
     */
    public function getById(int $bookingId): Booking;

    /**
     * @param int $orderId
     * @return Booking|null
     */
    public function getByOrderId(int $orderId): ?Booking;

    /**
     * @param Booking $booking
     * @return Booking
     */
    public function save(Booking $booking): Booking;

    /**
     * @param Booking $booking
     * @return void
     */
    public function delete(Booking $booking): void;
}
