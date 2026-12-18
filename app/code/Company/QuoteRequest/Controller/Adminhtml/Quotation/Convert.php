<?php
/**
 * Convert-to-order form (GET).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Quotation;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

class Convert extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_convert';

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
        $redirect = $this->resultRedirectFactory->create();

        try {
            $quotation = $this->quotationRepository->getById($quotationId);
            $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));

            if ((string)$quotation->getData('status') !== Quotation::STATUS_ACCEPTED) {
                throw new LocalizedException(__('Only an accepted quotation can be converted to an order.'));
            }
            if ((string)$quotation->getData('order_id') !== '') {
                throw new LocalizedException(__(
                    'This quotation was already converted to order %1.',
                    (string)$quotation->getData('order_increment_id')
                ));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $redirect->setPath('quoterequest/quotation/view', ['quotation_id' => $quotationId]);
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_QuoteRequest::quotation_list');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Convert quotation %1 to order', (string)$quotation->getData('quotation_number'))
        );

        $block = $resultPage->getLayout()->getBlock('quoterequest.quotation.convert');
        if ($block) {
            $block->setData('quotation', $quotation);
            $block->setData('quote_request', $quoteRequest);
        }

        return $resultPage;
    }
}
