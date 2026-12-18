<?php
/**
 * Audit log entry.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\AuditLog as AuditResource;
use Magento\Framework\Model\AbstractModel;

class AuditLog extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(AuditResource::class);
    }
}
