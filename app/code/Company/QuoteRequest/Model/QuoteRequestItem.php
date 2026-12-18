<?php
/**
 * Quote request item.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequestItem as ItemResource;
use Magento\Framework\Model\AbstractModel;

class QuoteRequestItem extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(ItemResource::class);
    }

    /**
     * Original customer specification as a readable array (never overwritten).
     *
     * @return array<string, mixed>
     */
    public function getOriginalSpec(): array
    {
        return [
            'name' => (string)$this->getData('product_name'),
            'sku' => (string)$this->getData('product_sku'),
            'is_custom' => (bool)$this->getData('is_custom'),
            'description' => (string)$this->getData('description'),
            'width' => $this->getData('width'),
            'height' => $this->getData('height'),
            'depth' => $this->getData('depth'),
            'dimension_unit' => (string)$this->getData('dimension_unit'),
            'material' => (string)$this->getData('material'),
            'color' => (string)$this->getData('color'),
            'qty' => $this->getData('qty'),
        ];
    }

    /**
     * Revised specification (set by admin after survey/design review).
     *
     * @return array<string, mixed>
     */
    public function getRevisedSpec(): array
    {
        $raw = (string)$this->getData('spec_revised');

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
