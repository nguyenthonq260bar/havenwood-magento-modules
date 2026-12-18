<?php
/**
 * Printable quotation document (shared by storefront and admin).
 *
 * The controller may inject `quotation` and `quote_request` into the block.
 * On the storefront the document is resolved from the guest token instead.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\GuestAccess;
use Company\QuoteRequest\Model\Money;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuotationItemFactory;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class QuotationDocument extends Template
{
    /**
     * @param Context $context
     * @param GuestAccess $guestAccess
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationItemFactory $quotationItemFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly GuestAccess $guestAccess,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationItemFactory $quotationItemFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return Quotation|null
     */
    public function getQuotation(): ?Quotation
    {
        $injected = $this->getData('quotation');
        if ($injected instanceof Quotation) {
            return $injected;
        }

        $token = (string)$this->getRequest()->getParam('token', '');
        if ($token === '') {
            return null;
        }

        try {
            $request = $this->guestAccess->resolve($token);
        } catch (LocalizedException $exception) {
            return null;
        }

        $quotationId = (int)$request->getData('current_quotation_id');
        if (!$quotationId) {
            return null;
        }

        try {
            return $this->quotationRepository->getById($quotationId);
        } catch (LocalizedException $exception) {
            return null;
        }
    }

    /**
     * @return QuoteRequest|null
     */
    public function getQuoteRequest(): ?QuoteRequest
    {
        $injected = $this->getData('quote_request');
        if ($injected instanceof QuoteRequest) {
            return $injected;
        }

        $quotation = $this->getQuotation();
        if (!$quotation) {
            return null;
        }

        try {
            return $this->requestRepository->getById((int)$quotation->getData('request_id'));
        } catch (LocalizedException $exception) {
            return null;
        }
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuotationItem>
     */
    public function getItems(): array
    {
        $quotation = $this->getQuotation();
        if (!$quotation) {
            return [];
        }

        $collection = $this->quotationItemFactory->create()->getCollection()
            ->addFieldToFilter('quotation_id', (int)$quotation->getId())
            ->setOrder('sort_order', 'ASC');

        return array_values($collection->getItems());
    }

    /**
     * @param mixed $amount
     * @return string
     */
    public function formatMoney($amount): string
    {
        return number_format(Money::fromDb($amount), 0, ',', '.') . ' ₫';
    }

    /**
     * @return array<string, string>
     */
    public function getStoreInfo(): array
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $store = $this->storeManager->getStore($storeId);

        return [
            'name' => (string)$this->scopeConfig->getValue('general/store_information/name', 'store', $storeId)
                ?: $store->getName(),
            'phone' => (string)$this->scopeConfig->getValue('general/store_information/phone', 'store', $storeId),
            'address' => (string)$this->scopeConfig->getValue('general/store_information/address', 'store', $storeId),
            'email' => (string)$this->scopeConfig->getValue('trans_email/ident_sales/email', 'store', $storeId),
        ];
    }

    /**
     * @return string
     */
    public function getPrintUrl(): string
    {
        return $this->getUrl('quoterequest/guest/quotation', [
            'token' => (string)$this->getRequest()->getParam('token', ''),
        ]);
    }
}
