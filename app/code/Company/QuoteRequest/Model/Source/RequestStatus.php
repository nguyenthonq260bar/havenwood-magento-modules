<?php
/**
 * Quote request status source.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Source;

use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\Data\OptionSourceInterface;

class RequestStatus implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (QuoteRequest::getStatusLabels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
