<?php
/**
 * Customer rejects the current quotation (negotiation continues).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Guest;

use Company\QuoteRequest\Model\GuestAccess;
use Company\QuoteRequest\Model\QuotationManager;
use Company\QuoteRequest\Model\StatusHistory;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Reject extends Action implements HttpPostActionInterface
{
    /**
     * @param Context $context
     * @param GuestAccess $guestAccess
     * @param QuotationManager $quotationManager
     */
    public function __construct(
        Context $context,
        private readonly GuestAccess $guestAccess,
        private readonly QuotationManager $quotationManager
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $token = (string)$this->getRequest()->getParam('token', '');
        $redirect = $this->resultRedirectFactory->create()->setPath('quoterequest/guest/view', ['token' => $token]);

        try {
            $request = $this->guestAccess->resolve($token);

            $quotationId = (int)$this->getRequest()->getParam('quotation_id');
            if ($quotationId !== (int)$request->getData('current_quotation_id')) {
                throw new LocalizedException(__('This quotation is no longer available.'));
            }

            $this->quotationManager->reject(
                $quotationId,
                StatusHistory::ACTOR_CUSTOMER,
                null,
                (string)$request->getData('customer_email'),
                $this->getRequest()->getClientIp()
            );

            $this->messageManager->addSuccessMessage(
                __('Thank you. Our team will contact you to discuss an adjusted quotation.')
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }
}
