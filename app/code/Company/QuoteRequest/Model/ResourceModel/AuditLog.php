<?php
/**
 * AuditLog resource model.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class AuditLog extends AbstractDb
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init('company_quote_request_audit_log', 'audit_id');
    }
}
