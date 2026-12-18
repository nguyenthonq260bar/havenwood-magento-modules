<?php
/**
 * QuoteRequestItem collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequestItem;

use Company\QuoteRequest\Model\QuoteRequestItem as QuoteRequestItemModel;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequestItem as QuoteRequestItemResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestItemModel::class, QuoteRequestItemResource::class);
    }
}
