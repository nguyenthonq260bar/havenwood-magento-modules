<?php
/**
 * Quotation detail page (admin).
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

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_view';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $quotationId = (int)$this->getRequest()->getParam('quotation_id');

        try {
            $quotation = $this->quotationRepository->getById($quotationId);
            $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $this->resultRedirectFactory->create()->setPath('quoterequest/quotation/index');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_QuoteRequest::quotation_list');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Quotation %1 (v%2)', (string)$quotation->getData('quotation_number'), (int)$quotation->getData('version'))
        );

        $block = $resultPage->getLayout()->getBlock('quoterequest.quotation.view');
        if ($block) {
            $block->setData('quotation', $quotation);
            $block->setData('quote_request', $quoteRequest);
        }

        return $resultPage;
    }
}
