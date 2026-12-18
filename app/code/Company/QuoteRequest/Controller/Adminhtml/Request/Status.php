<?php
/**
 * Request level status actions (start review / close).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Request;

use Company\QuoteRequest\Model\QuoteRequest;
use Company\QuoteRequest\Model\QuoteRequestManager;
use Company\QuoteRequest\Model\StatusHistory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Status extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::request_manage';

    private const ACTIONS = [
        'start_review' => QuoteRequest::STATUS_IN_REVIEW,
        'close' => QuoteRequest::STATUS_CLOSED,
        'reopen' => QuoteRequest::STATUS_IN_REVIEW,
    ];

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
        $action = (string)$this->getRequest()->getParam('action');
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/view', ['request_id' => $requestId]);

        if (!$this->getRequest()->isPost() || !isset(self::ACTIONS[$action])) {
            $this->messageManager->addErrorMessage(__('Invalid action.'));

            return $redirect;
        }

        $user = $this->authSession->getUser();

        try {
            $this->requestManager->changeStatus(
                $requestId,
                self::ACTIONS[$action],
                StatusHistory::ACTOR_ADMIN,
                $user && $user->getId() ? (int)$user->getId() : null,
                $user ? (string)$user->getUserName() : null,
                trim((string)$this->getRequest()->getParam('comment', '')) ?: null
            );
            $this->messageManager->addSuccessMessage(__('The quote request status has been updated.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }
}
