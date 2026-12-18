<?php
/**
 * Installation booking model.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Model\ResourceModel\Booking as BookingResource;
use Magento\Framework\Model\AbstractModel;

class Booking extends AbstractModel
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(BookingResource::class);
    }

    /**
     * @return string
     */
    public function getStatusLabel(): string
    {
        return self::getStatusLabels()[$this->getData('status')] ?? (string)$this->getData('status');
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_PENDING => (string)__('Pending'),
            self::STATUS_CONFIRMED => (string)__('Confirmed'),
            self::STATUS_COMPLETED => (string)__('Completed'),
            self::STATUS_CANCELLED => (string)__('Cancelled'),
        ];
    }
}
