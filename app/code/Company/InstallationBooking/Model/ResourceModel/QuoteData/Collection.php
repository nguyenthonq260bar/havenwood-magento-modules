<?php
/**
 * Quote installation data collection.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\ResourceModel\QuoteData;

use Company\InstallationBooking\Model\QuoteData;
use Company\InstallationBooking\Model\ResourceModel\QuoteData as QuoteDataResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteData::class, QuoteDataResource::class);
    }
}
