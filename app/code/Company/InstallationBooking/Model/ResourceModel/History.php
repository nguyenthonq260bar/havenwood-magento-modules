<?php
/**
 * Installation booking history resource model.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class History extends AbstractDb
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init('company_installation_booking_history', 'history_id');
    }
}
