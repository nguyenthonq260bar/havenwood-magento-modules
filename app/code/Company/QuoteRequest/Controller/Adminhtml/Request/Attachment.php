<?php
/**
 * Downloads a customer attachment (admin only).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Request;

use Company\QuoteRequest\Model\AttachmentStorage;
use Company\QuoteRequest\Model\QuoteRequestAttachmentFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Exception\LocalizedException;

class Attachment extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::request_view';

    /**
     * @param Context $context
     * @param QuoteRequestAttachmentFactory $attachmentFactory
     * @param AttachmentStorage $attachmentStorage
     * @param FileFactory $fileFactory
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestAttachmentFactory $attachmentFactory,
        private readonly AttachmentStorage $attachmentStorage,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $attachmentId = (int)$this->getRequest()->getParam('attachment_id');
        $attachment = $this->attachmentFactory->create()->load($attachmentId);

        if (!$attachment->getId()) {
            $this->messageManager->addErrorMessage(__('Attachment not found.'));

            return $this->resultRedirectFactory->create()->setPath('quoterequest/request/index');
        }

        try {
            return $this->fileFactory->create(
                (string)$attachment->getData('original_name'),
                $this->attachmentStorage->read((string)$attachment->getData('stored_path')),
                DirectoryList::VAR_DIR,
                (string)$attachment->getData('mime_type')
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $this->resultRedirectFactory->create()->setPath(
                'quoterequest/request/view',
                ['request_id' => (int)$attachment->getData('request_id')]
            );
        }
    }
}
