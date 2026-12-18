<?php
/**
 * Installation booking collection.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\ResourceModel\Booking;

use Company\InstallationBooking\Model\Booking;
use Company\InstallationBooking\Model\ResourceModel\Booking as BookingResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'booking_id';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(Booking::class, BookingResource::class);
    }
}
