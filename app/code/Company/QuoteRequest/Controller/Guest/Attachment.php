<?php
/**
 * Authorized attachment download.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Guest;

use Company\QuoteRequest\Model\AttachmentStorage;
use Company\QuoteRequest\Model\GuestAccess;
use Company\QuoteRequest\Model\QuoteRequestAttachmentFactory;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class Attachment extends Action implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param GuestAccess $guestAccess
     * @param AttachmentStorage $attachmentStorage
     * @param FileFactory $fileFactory
     * @param QuoteRequestAttachmentFactory $attachmentFactory
     */
    public function __construct(
        Context $context,
        private readonly GuestAccess $guestAccess,
        private readonly AttachmentStorage $attachmentStorage,
        private readonly FileFactory $fileFactory,
        private readonly QuoteRequestAttachmentFactory $attachmentFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $token = (string)$this->getRequest()->getParam('token', '');

        try {
            $request = $this->guestAccess->resolve($token);
            $attachment = $this->loadAttachment((int)$request->getId(), (int)$this->getRequest()->getParam('id'));

            return $this->fileFactory->create(
                (string)$attachment->getData('original_name'),
                $this->attachmentStorage->read((string)$attachment->getData('stored_path')),
                DirectoryList::VAR_DIR,
                (string)$attachment->getData('mime_type')
            );
        } catch (LocalizedException | NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $redirect->setPath('quoterequest');
        }
    }

    /**
     * @param int $requestId
     * @param int $attachmentId
     * @return \Company\QuoteRequest\Model\QuoteRequestAttachment
     * @throws NoSuchEntityException
     */
    private function loadAttachment(int $requestId, int $attachmentId)
    {
        $attachment = $this->attachmentFactory->create()->load($attachmentId);

        if (!$attachment->getId() || (int)$attachment->getData('request_id') !== $requestId) {
            throw new NoSuchEntityException(__('Attachment not found.'));
        }

        return $attachment;
    }
}
