<?php
/**
 * Booking status option source.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\Source;

use Company\InstallationBooking\Model\Booking;
use Magento\Framework\Data\OptionSourceInterface;

class Status implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, string>>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Booking::getStatusLabels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
