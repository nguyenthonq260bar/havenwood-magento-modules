<?php
/**
 * QuoteRequestAssignment collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequestAssignment;

use Company\QuoteRequest\Model\QuoteRequestAssignment as QuoteRequestAssignmentModel;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequestAssignment as QuoteRequestAssignmentResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestAssignmentModel::class, QuoteRequestAssignmentResource::class);
    }
}
