<?php
/**
 * QuotationItem resource model.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class QuotationItem extends AbstractDb
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init('company_quote_request_quotation_item', 'quotation_item_id');
    }
}
