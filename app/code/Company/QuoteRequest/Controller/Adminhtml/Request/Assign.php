<?php
/**
 * Assigns the primary staff member.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Request;

use Company\QuoteRequest\Model\QuoteRequestManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\UserFactory;

class Assign extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::request_assign';

    /**
     * @param Context $context
     * @param QuoteRequestManager $requestManager
     * @param AuthSession $authSession
     * @param UserFactory $userFactory
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestManager $requestManager,
        private readonly AuthSession $authSession,
        private readonly UserFactory $userFactory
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

        $adminUserId = (int)$this->getRequest()->getParam('admin_user_id');
        $adminUserName = null;

        if ($adminUserId > 0) {
            $user = $this->userFactory->create()->load($adminUserId);
            if (!$user->getId()) {
                $this->messageManager->addErrorMessage(__('The selected staff member does not exist.'));

                return $redirect;
            }
            $adminUserName = (string)$user->getUserName();
        }

        try {
            $this->requestManager->assign(
                $requestId,
                $adminUserId > 0 ? $adminUserId : null,
                $adminUserName,
                $this->getAdminUserId(),
                $this->getAdminUserName()
            );
            $this->messageManager->addSuccessMessage(__('The assignment has been updated.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }

    /**
     * @return int|null
     */
    private function getAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user && $user->getId() ? (int)$user->getId() : null;
    }

    /**
     * @return string|null
     */
    private function getAdminUserName(): ?string
    {
        $user = $this->authSession->getUser();

        return $user ? (string)$user->getUserName() : null;
    }
}
