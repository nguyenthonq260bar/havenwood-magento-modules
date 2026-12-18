<?php
/**
 * Primary staff assignment of a quote request.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequestAssignment as AssignmentResource;
use Magento\Framework\Model\AbstractModel;

class QuoteRequestAssignment extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(AssignmentResource::class);
    }
}
