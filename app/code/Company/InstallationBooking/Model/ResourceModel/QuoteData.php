<?php
/**
 * Quote installation data resource model.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class QuoteData extends AbstractDb
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init('company_installation_quote_data', 'entity_id');
    }
}
