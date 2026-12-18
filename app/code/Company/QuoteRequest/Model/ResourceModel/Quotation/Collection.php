<?php
/**
 * Quotation collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\Quotation;

use Company\QuoteRequest\Model\Quotation as QuotationModel;
use Company\QuoteRequest\Model\ResourceModel\Quotation as QuotationResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuotationModel::class, QuotationResource::class);
    }
}
