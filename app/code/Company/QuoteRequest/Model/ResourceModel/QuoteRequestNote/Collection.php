<?php
/**
 * QuoteRequestNote collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequestNote;

use Company\QuoteRequest\Model\QuoteRequestNote as QuoteRequestNoteModel;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequestNote as QuoteRequestNoteResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestNoteModel::class, QuoteRequestNoteResource::class);
    }
}
