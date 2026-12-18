<?php
/**
 * Quotation line item.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuotationItem as ItemResource;
use Magento\Framework\Model\AbstractModel;

class QuotationItem extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(ItemResource::class);
    }
}
