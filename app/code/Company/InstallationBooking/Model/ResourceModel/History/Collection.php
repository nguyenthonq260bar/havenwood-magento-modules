<?php
/**
 * Installation booking history collection.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\ResourceModel\History;

use Company\InstallationBooking\Model\History;
use Company\InstallationBooking\Model\ResourceModel\History as HistoryResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'history_id';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(History::class, HistoryResource::class);
    }
}
