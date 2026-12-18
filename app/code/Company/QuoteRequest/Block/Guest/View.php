<?php
/**
 * Guest / customer quote request view block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block\Guest;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\GuestAccess;
use Company\QuoteRequest\Model\Money;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuotationItemFactory;
use Company\QuoteRequest\Model\QuoteRequest;
use Company\QuoteRequest\Model\QuoteRequestAttachmentFactory;
use Company\QuoteRequest\Model\QuoteRequestItemFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class View extends Template
{
    private ?QuoteRequest $request = null;

    /**
     * @param Context $context
     * @param GuestAccess $guestAccess
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestItemFactory $itemFactory
     * @param QuoteRequestAttachmentFactory $attachmentFactory
     * @param QuotationItemFactory $quotationItemFactory
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly GuestAccess $guestAccess,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestItemFactory $itemFactory,
        private readonly QuoteRequestAttachmentFactory $attachmentFactory,
        private readonly QuotationItemFactory $quotationItemFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Resolve the request for the token from the URL.
     *
     * @return QuoteRequest|null
     */
    public function getQuoteRequest(): ?QuoteRequest
    {
        if ($this->request !== null) {
            return $this->request;
        }

        try {
            $this->request = $this->guestAccess->resolve($this->getToken());
        } catch (LocalizedException $exception) {
            $this->request = null;
            $this->setData('error_message', $exception->getMessage());
        }

        return $this->request;
    }

    /**
     * @return string
     */
    public function getToken(): string
    {
        return (string)$this->getRequest()->getParam('token', '');
    }

    /**
     * @return string
     */
    public function getErrorMessage(): string
    {
        return (string)$this->getData('error_message');
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuoteRequestItem>
     */
    public function getItems(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        $collection = $this->itemFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->setOrder('item_id', 'ASC');

        return array_values($collection->getItems());
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuoteRequestAttachment>
     */
    public function getAttachments(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        $collection = $this->attachmentFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId());

        return array_values($collection->getItems());
    }

    /**
     * @return Quotation|null
     */
    public function getCurrentQuotation(): ?Quotation
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return null;
        }

        $quotationId = (int)$request->getData('current_quotation_id');
        if (!$quotationId) {
            return $this->quotationRepository->getCurrentForRequest((int)$request->getId());
        }

        try {
            return $this->quotationRepository->getById($quotationId);
        } catch (LocalizedException $exception) {
            return null;
        }
    }

    /**
     * @param Quotation $quotation
     * @return array<int, \Company\QuoteRequest\Model\QuotationItem>
     */
    public function getQuotationItems(Quotation $quotation): array
    {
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
     * @param string $path
     * @param array<string, mixed> $params
     * @return string
     */
    public function getActionUrl(string $path, array $params = []): string
    {
        return $this->getUrl($path, array_merge(['token' => $this->getToken()], $params));
    }

    /**
     * @param \Company\QuoteRequest\Model\QuoteRequestItem $item
     * @return string
     */
    public function formatDimensions($item): string
    {
        $parts = [];
        foreach (['width', 'height', 'depth'] as $field) {
            $value = $item->getData($field);
            if ($value !== null && $value !== '' && (float)$value > 0) {
                $parts[] = rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
            }
        }

        return $parts === []
            ? (string)__('Not specified')
            : implode(' × ', $parts) . ' ' . (string)$item->getData('dimension_unit');
    }
}
