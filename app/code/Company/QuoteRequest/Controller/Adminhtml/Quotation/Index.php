<?php
/**
 * Quotation grid page.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_view';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_QuoteRequest::quotation_list');
        $resultPage->getConfig()->getTitle()->prepend(__('Quotations'));

        return $resultPage;
    }
}
