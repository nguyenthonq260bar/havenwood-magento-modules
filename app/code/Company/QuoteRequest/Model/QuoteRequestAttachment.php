<?php
/**
 * Quote request attachment.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequestAttachment as AttachmentResource;
use Magento\Framework\Model\AbstractModel;

class QuoteRequestAttachment extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(AttachmentResource::class);
    }
}
