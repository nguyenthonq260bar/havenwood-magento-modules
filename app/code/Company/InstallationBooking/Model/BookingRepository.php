<?php
/**
 * Installation booking repository.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\ResourceModel\Booking as BookingResource;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

class BookingRepository implements BookingRepositoryInterface
{
    /**
     * @param BookingFactory $bookingFactory
     * @param BookingResource $resource
     */
    public function __construct(
        private readonly BookingFactory $bookingFactory,
        private readonly BookingResource $resource
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getById(int $bookingId): Booking
    {
        $booking = $this->bookingFactory->create();
        $this->resource->load($booking, $bookingId);

        if (!$booking->getId()) {
            throw new NoSuchEntityException(
                __('Installation booking with id "%1" does not exist.', $bookingId)
            );
        }

        return $booking;
    }

    /**
     * @inheritdoc
     */
    public function getByOrderId(int $orderId): ?Booking
    {
        $booking = $this->bookingFactory->create();
        $this->resource->load($booking, $orderId, 'order_id');

        return $booking->getId() ? $booking : null;
    }

    /**
     * @inheritdoc
     */
    public function save(Booking $booking): Booking
    {
        try {
            $this->resource->save($booking);
        } catch (\Throwable $exception) {
            throw new CouldNotSaveException(
                __('Could not save the installation booking: %1', $exception->getMessage()),
                $exception
            );
        }

        return $booking;
    }

    /**
     * @inheritdoc
     */
    public function delete(Booking $booking): void
    {
        $this->resource->delete($booking);
    }
}
