<?php
/**
 * Adds an internal note.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Request;

use Company\QuoteRequest\Model\QuoteRequestManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Note extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::request_manage';

    /**
     * @param Context $context
     * @param QuoteRequestManager $requestManager
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestManager $requestManager,
        private readonly AuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $requestId = (int)$this->getRequest()->getParam('request_id');
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/view', ['request_id' => $requestId]);

        if (!$this->getRequest()->isPost()) {
            return $redirect;
        }

        $user = $this->authSession->getUser();

        try {
            $this->requestManager->addNote(
                $requestId,
                (string)$this->getRequest()->getParam('note', ''),
                $user && $user->getId() ? (int)$user->getId() : null,
                $user ? (string)$user->getUserName() : null
            );
            $this->messageManager->addSuccessMessage(__('The internal note has been saved.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }
}
