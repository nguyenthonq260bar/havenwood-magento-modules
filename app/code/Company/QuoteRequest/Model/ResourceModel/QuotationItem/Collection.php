<?php
/**
 * QuotationItem collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuotationItem;

use Company\QuoteRequest\Model\QuotationItem as QuotationItemModel;
use Company\QuoteRequest\Model\ResourceModel\QuotationItem as QuotationItemResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuotationItemModel::class, QuotationItemResource::class);
    }
}
