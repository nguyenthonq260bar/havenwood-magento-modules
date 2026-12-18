<?php
/**
 * Quotation status source.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Source;

use Company\QuoteRequest\Model\Quotation;
use Magento\Framework\Data\OptionSourceInterface;

class QuotationStatus implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Quotation::getStatusLabels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
