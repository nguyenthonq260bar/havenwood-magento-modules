<?php
/**
 * Internal note of a quote request (never exposed to customers).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequestNote as NoteResource;
use Magento\Framework\Model\AbstractModel;

class QuoteRequestNote extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(NoteResource::class);
    }
}
