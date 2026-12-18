<?php
/**
 * QuoteRequestAttachment collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequestAttachment;

use Company\QuoteRequest\Model\QuoteRequestAttachment as QuoteRequestAttachmentModel;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequestAttachment as QuoteRequestAttachmentResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestAttachmentModel::class, QuoteRequestAttachmentResource::class);
    }
}
