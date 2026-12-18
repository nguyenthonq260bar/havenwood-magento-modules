<?php
/**
 * Sends a draft quotation to the customer.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Model\QuotationManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Send extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_send';

    /**
     * @param Context $context
     * @param QuotationManager $quotationManager
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly QuotationManager $quotationManager,
        private readonly AuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $quotationId = (int)$this->getRequest()->getParam('quotation_id');
        $redirect = $this->resultRedirectFactory->create()->setPath(
            'quoterequest/quotation/view',
            ['quotation_id' => $quotationId]
        );

        if (!$this->getRequest()->isPost()) {
            return $redirect;
        }

        $user = $this->authSession->getUser();

        try {
            $this->quotationManager->send(
                $quotationId,
                $user && $user->getId() ? (int)$user->getId() : null,
                $user ? (string)$user->getUserName() : null,
                $this->getRequest()->getClientIp()
            );
            $this->messageManager->addSuccessMessage(__('The quotation has been sent to the customer.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }
}
