<?php
/**
 * Request submitted confirmation page.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Index;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\PageFactory;

class Success extends Action implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param CustomerSession $customerSession
     * @param UrlInterface $urlBuilder
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly CustomerSession $customerSession,
        private readonly UrlInterface $urlBuilder
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = $this->customerSession->getData('quote_request_success');

        if (!is_array($data) || empty($data['token'])) {
            return $redirect->setPath('quoterequest');
        }

        $this->customerSession->unsetData('quote_request_success');

        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->set(__('Quote Request Received'));
        $resultPage->getLayout()->getBlock('quoterequest.success')
            ?->setData('request_number', (string)$data['request_number'])
            ->setData('access_url', $this->urlBuilder->getUrl('quoterequest/guest/view', ['token' => $data['token']]));

        return $resultPage;
    }
}
