<?php
/**
 * QuoteRequest collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequest;

use Company\QuoteRequest\Model\QuoteRequest as QuoteRequestModel;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequest as QuoteRequestResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestModel::class, QuoteRequestResource::class);
    }
}
