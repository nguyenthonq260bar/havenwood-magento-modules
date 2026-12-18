<?php
declare(strict_types=1);

namespace Company\PayOS\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Status implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'PENDING', 'label' => __('Pending')],
            ['value' => 'PROCESSING', 'label' => __('Processing')],
            ['value' => 'PAID', 'label' => __('Paid')],
            ['value' => 'CANCELLED', 'label' => __('Cancelled')],
            ['value' => 'FAILED', 'label' => __('Failed (link not created)')],
        ];
    }
}
