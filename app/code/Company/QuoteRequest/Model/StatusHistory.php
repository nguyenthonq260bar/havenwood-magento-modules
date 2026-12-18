<?php
/**
 * Status history entry (request or quotation).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\StatusHistory as HistoryResource;
use Magento\Framework\Model\AbstractModel;

class StatusHistory extends AbstractModel
{
    public const ENTITY_REQUEST = 'request';
    public const ENTITY_QUOTATION = 'quotation';

    public const ACTOR_CUSTOMER = 'customer';
    public const ACTOR_ADMIN = 'admin';
    public const ACTOR_SYSTEM = 'system';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(HistoryResource::class);
    }
}
