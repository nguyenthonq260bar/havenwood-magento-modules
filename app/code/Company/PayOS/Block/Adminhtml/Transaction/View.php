<?php
declare(strict_types=1);

namespace Company\PayOS\Block\Adminhtml\Transaction;

use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;

class View extends Template
{
    private Registry $registry;

    public function __construct(Context $context, Registry $registry, array $data = [])
    {
        $this->registry = $registry;
        parent::__construct($context, $data);
        $this->setTemplate('Company_PayOS::transaction/view.phtml');
    }

    public function getTransaction(): ?Transaction
    {
        $transaction = $this->registry->registry('company_payos_transaction');

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function getOrderUrl(): ?string
    {
        $transaction = $this->getTransaction();
        if ($transaction === null || $transaction->getOrderId() === null) {
            return null;
        }

        return $this->getUrl('sales/order/view', ['order_id' => (int)$transaction->getOrderId()]);
    }

    public function isNeedsAttention(): bool
    {
        $transaction = $this->getTransaction();
        if ($transaction === null) {
            return false;
        }

        return in_array((string)$transaction->getLastResult(), [
            WebhookResult::NEEDS_REVIEW,
            WebhookResult::INVOICE_CONFLICT,
            WebhookResult::ORDER_AMOUNT_MISMATCH,
            WebhookResult::TRANSACTION_AMOUNT_MISMATCH,
            WebhookResult::CURRENCY_MISMATCH,
            WebhookResult::PAYMENT_LINK_MISMATCH,
            WebhookResult::ORDER_ID_MISSING,
            WebhookResult::PROCESSING_ERROR,
        ], true);
    }
}
