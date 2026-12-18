<?php
/**
 * AuditLog collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\AuditLog;

use Company\QuoteRequest\Model\AuditLog as AuditLogModel;
use Company\QuoteRequest\Model\ResourceModel\AuditLog as AuditLogResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(AuditLogModel::class, AuditLogResource::class);
    }
}
