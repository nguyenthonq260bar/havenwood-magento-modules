<?php
/**
 * Customer accepts the current quotation.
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

class Accept extends Action implements HttpPostActionInterface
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

            if ((int)$this->getRequest()->getParam('confirm', 0) !== 1) {
                throw new LocalizedException(__('Please confirm the quotation acceptance.'));
            }

            $quotationId = (int)$this->getRequest()->getParam('quotation_id');
            if ($quotationId !== (int)$request->getData('current_quotation_id')) {
                throw new LocalizedException(__('This quotation is no longer available.'));
            }

            $this->quotationManager->accept(
                $quotationId,
                StatusHistory::ACTOR_CUSTOMER,
                null,
                (string)$request->getData('customer_email'),
                $this->getRequest()->getClientIp()
            );

            $this->messageManager->addSuccessMessage(
                __('Thank you. Your quotation has been accepted and our team will contact you.')
            );
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect;
    }
}
