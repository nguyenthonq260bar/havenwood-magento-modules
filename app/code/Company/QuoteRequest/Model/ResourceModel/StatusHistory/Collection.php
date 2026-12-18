<?php
/**
 * StatusHistory collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\StatusHistory;

use Company\QuoteRequest\Model\StatusHistory as StatusHistoryModel;
use Company\QuoteRequest\Model\ResourceModel\StatusHistory as StatusHistoryResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(StatusHistoryModel::class, StatusHistoryResource::class);
    }
}
