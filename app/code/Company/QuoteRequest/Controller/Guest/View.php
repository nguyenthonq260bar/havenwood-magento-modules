<?php
/**
 * Secure guest request view.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Guest;

use Company\QuoteRequest\Model\GuestAccess;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

class View extends Action implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param GuestAccess $guestAccess
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly GuestAccess $guestAccess
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        try {
            $request = $this->guestAccess->resolve((string)$this->getRequest()->getParam('token', ''));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $this->resultRedirectFactory->create()->setPath('quoterequest');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->set(
            __('Quote Request %1', (string)$request->getData('request_number'))
        );

        return $resultPage;
    }
}
