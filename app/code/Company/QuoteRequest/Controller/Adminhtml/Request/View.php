<?php
/**
 * Quote request detail page.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Request;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::request_view';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param QuoteRequestRepositoryInterface $requestRepository
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly QuoteRequestRepositoryInterface $requestRepository
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $requestId = (int)$this->getRequest()->getParam('request_id');

        try {
            $quoteRequest = $this->requestRepository->getById($requestId);
        } catch (NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage(__('This quote request no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_QuoteRequest::request_list');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Quote Request %1', (string)$quoteRequest->getData('request_number'))
        );

        $block = $resultPage->getLayout()->getBlock('quoterequest.request.view');
        if ($block) {
            $block->setData('quote_request', $quoteRequest);
        }

        return $resultPage;
    }
}
