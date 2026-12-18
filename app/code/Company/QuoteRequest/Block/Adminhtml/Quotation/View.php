<?php
/**
 * Admin quotation detail block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block\Adminhtml\Quotation;

use Company\QuoteRequest\Block\QuotationDocument;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuotationItemFactory;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class View extends QuotationDocument
{
    /**
     * @param Context $context
     * @param \Company\QuoteRequest\Model\GuestAccess $guestAccess
     * @param \Company\QuoteRequest\Api\QuotationRepositoryInterface $quotationRepository
     * @param \Company\QuoteRequest\Api\QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationItemFactory $quotationItemFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param FormKey $formKeyGenerator
     * @param OrderRepositoryInterface $orderRepository
     * @param \Company\PayOS\Model\TransactionRepository $payosTransactionRepository
     * @param LoggerInterface $logger
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        \Company\QuoteRequest\Model\GuestAccess $guestAccess,
        \Company\QuoteRequest\Api\QuotationRepositoryInterface $quotationRepository,
        \Company\QuoteRequest\Api\QuoteRequestRepositoryInterface $requestRepository,
        QuotationItemFactory $quotationItemFactory,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        private readonly FormKey $formKeyGenerator,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly \Company\PayOS\Model\TransactionRepository $payosTransactionRepository,
        private readonly LoggerInterface $logger,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $guestAccess,
            $quotationRepository,
            $requestRepository,
            $quotationItemFactory,
            $scopeConfig,
            $storeManager,
            $data
        );
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return (string)$this->formKeyGenerator->getFormKey();
    }

    /**
     * @return bool
     */
    public function canSend(): bool
    {
        $quotation = $this->getQuotation();

        return $quotation !== null && $quotation->isEditable();
    }

    /**
     * @return bool
     */
    public function canEdit(): bool
    {
        return $this->canSend();
    }

    /**
     * @return string
     */
    public function getPrintUrl(): string
    {
        $quotation = $this->getQuotation();

        return $this->getUrl('quoterequest/quotation/print', [
            'quotation_id' => $quotation ? (int)$quotation->getId() : 0,
        ]);
    }

    /**
     * @return string
     */
    public function getEmailStatusLabel(): string
    {
        return match ((string)$this->getQuotation()?->getData('email_status')) {
            Quotation::EMAIL_SENT => (string)__('Sent'),
            Quotation::EMAIL_FAILED => (string)__('Failed'),
            default => (string)__('Not sent'),
        };
    }

    /**
     * @return QuoteRequest|null
     */
    public function getRequest(): ?QuoteRequest
    {
        return $this->getQuoteRequest();
    }

    /**
     * @return OrderInterface|null
     */
    public function getOrder(): ?OrderInterface
    {
        $orderId = (int)($this->getQuotation()?->getData('order_id') ?? 0);
        if ($orderId < 1) {
            return null;
        }

        try {
            return $this->orderRepository->get($orderId);
        } catch (\Throwable $exception) {
            $this->logger->warning('QuoteRequest: cannot load order ' . $orderId . ': ' . $exception->getMessage());

            return null;
        }
    }

    /**
     * @return bool
     */
    public function isPayosOrder(): bool
    {
        $order = $this->getOrder();
        $payment = $order ? $order->getPayment() : null;

        return $payment !== null && (string)$payment->getMethod() === 'payos';
    }

    /**
     * @return \Company\PayOS\Model\Transaction|null
     */
    public function getPayosTransaction()
    {
        $order = $this->getOrder();
        if ($order === null) {
            return null;
        }

        try {
            return $this->payosTransactionRepository->getLatestByOrderId((int)$order->getEntityId());
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * @return string
     */
    public function getPayLinkUrl(): string
    {
        return $this->getUrl('quoterequest/quotation/paylink', [
            'quotation_id' => (int)($this->getQuotation()?->getId() ?? 0),
        ]);
    }
}
