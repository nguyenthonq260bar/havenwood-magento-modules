<?php
/**
 * Create / edit quotation form.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

class NewAction extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_create';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationRepositoryInterface $quotationRepository
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationRepositoryInterface $quotationRepository
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $quotationId = (int)$this->getRequest()->getParam('quotation_id');
        $requestId = (int)$this->getRequest()->getParam('request_id');
        $redirect = $this->resultRedirectFactory->create();

        try {
            if ($quotationId) {
                $quotation = $this->quotationRepository->getById($quotationId);
                $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));
            } else {
                $quotation = null;
                $quoteRequest = $this->requestRepository->getById($requestId);
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $redirect->setPath('quoterequest/request/index');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_QuoteRequest::request_list');
        $resultPage->getConfig()->getTitle()->prepend(
            $quotation
                ? __('Edit quotation %1 (draft)', (string)$quotation->getData('quotation_number'))
                : __('New quotation for %1', (string)$quoteRequest->getData('request_number'))
        );

        $block = $resultPage->getLayout()->getBlock('quoterequest.quotation.form');
        if ($block) {
            $block->setData('quote_request', $quoteRequest);
            $block->setData('quotation', $quotation);
        }

        return $resultPage;
    }
}
