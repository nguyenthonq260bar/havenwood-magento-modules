<?php
/**
 * Admin: chi tiết transaction payOS (read-only) + link sang Magento order.
 */
declare(strict_types=1);

namespace Company\PayOS\Controller\Adminhtml\Transaction;

use Company\PayOS\Model\TransactionRepository;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_PayOS::transactions';

    private TransactionRepository $transactionRepository;

    private Registry $registry;

    private PageFactory $resultPageFactory;

    public function __construct(
        Context $context,
        TransactionRepository $transactionRepository,
        Registry $registry,
        PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
        $this->transactionRepository = $transactionRepository;
        $this->registry = $registry;
        $this->resultPageFactory = $resultPageFactory;
    }

    public function execute()
    {
        $transactionId = (int)$this->getRequest()->getParam('transaction_id');
        $transaction = $this->transactionRepository->getById($transactionId);

        if ($transaction === null) {
            $this->messageManager->addErrorMessage(__('payOS transaction %1 does not exist.', $transactionId));
            return $this->resultRedirectFactory->create()->setPath('company_payos/transaction/index');
        }

        $this->registry->register('company_payos_transaction', $transaction, true);

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_PayOS::transactions');
        $resultPage->getConfig()->getTitle()->prepend(
            __('payOS Transaction #%1', $transaction->getId())
        );

        return $resultPage;
    }
}
