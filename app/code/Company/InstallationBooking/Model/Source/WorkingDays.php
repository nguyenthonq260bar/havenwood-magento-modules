<?php
/**
 * Working days option source (ISO-8601: 1 = Monday).
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class WorkingDays implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, string|int>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 1, 'label' => __('Monday')],
            ['value' => 2, 'label' => __('Tuesday')],
            ['value' => 3, 'label' => __('Wednesday')],
            ['value' => 4, 'label' => __('Thursday')],
            ['value' => 5, 'label' => __('Friday')],
            ['value' => 6, 'label' => __('Saturday')],
            ['value' => 7, 'label' => __('Sunday')],
        ];
    }
}
