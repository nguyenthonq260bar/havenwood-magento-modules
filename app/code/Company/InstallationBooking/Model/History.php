<?php
/**
 * Installation booking history entry.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Model\ResourceModel\History as HistoryResource;
use Magento\Framework\Model\AbstractModel;

class History extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(HistoryResource::class);
    }
}
