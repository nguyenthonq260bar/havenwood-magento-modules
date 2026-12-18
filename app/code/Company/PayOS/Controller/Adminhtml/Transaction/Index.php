<?php
/**
 * Admin: danh sách transaction payOS (read-only).
 */
declare(strict_types=1);

namespace Company\PayOS\Controller\Adminhtml\Transaction;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_PayOS::transactions';

    private PageFactory $resultPageFactory;

    public function __construct(Context $context, PageFactory $resultPageFactory)
    {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
    }

    public function execute()
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_PayOS::transactions');
        $resultPage->getConfig()->getTitle()->prepend(__('payOS Transactions'));

        return $resultPage;
    }
}
