<?php
/**
 * Admin quotation create/edit form block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block\Adminhtml\Quotation;

use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuotationItemFactory;
use Company\QuoteRequest\Model\QuoteRequest;
use Company\QuoteRequest\Model\QuoteRequestItemFactory;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;

class Form extends Template
{
    /**
     * @param Context $context
     * @param QuoteRequestItemFactory $requestItemFactory
     * @param QuotationItemFactory $quotationItemFactory
     * @param Config $config
     * @param FormKey $formKeyGenerator
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestItemFactory $requestItemFactory,
        private readonly QuotationItemFactory $quotationItemFactory,
        private readonly Config $config,
        private readonly FormKey $formKeyGenerator,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return QuoteRequest|null
     */
    public function getQuoteRequest(): ?QuoteRequest
    {
        $request = $this->getData('quote_request');

        return $request instanceof QuoteRequest ? $request : null;
    }

    /**
     * @return Quotation|null
     */
    public function getQuotation(): ?Quotation
    {
        $quotation = $this->getData('quotation');

        return $quotation instanceof Quotation ? $quotation : null;
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return (string)$this->formKeyGenerator->getFormKey();
    }

    /**
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('quoterequest/quotation/save');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getItems(): array
    {
        $quotation = $this->getQuotation();
        if ($quotation) {
            $rows = [];
            foreach ($this->quotationItemFactory->create()->getCollection()
                         ->addFieldToFilter('quotation_id', (int)$quotation->getId())
                         ->setOrder('sort_order', 'ASC') as $line) {
                $rows[] = [
                    'request_item_id' => (int)$line->getData('request_item_id'),
                    'name' => (string)$line->getData('name'),
                    'sku' => (string)$line->getData('sku'),
                    'description' => (string)$line->getData('description'),
                    'qty' => (float)$line->getData('qty'),
                    'unit_price' => (float)$line->getData('unit_price'),
                    'discount_amount' => (float)$line->getData('discount_amount'),
                    'tax_rate' => (float)$line->getData('tax_rate'),
                ];
            }

            return $rows;
        }

        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        $rows = [];
        foreach ($this->requestItemFactory->create()->getCollection()
                     ->addFieldToFilter('request_id', (int)$request->getId()) as $item) {
            $rows[] = [
                'request_item_id' => (int)$item->getId(),
                'name' => (string)$item->getData('product_name'),
                'sku' => (string)$item->getData('product_sku'),
                'description' => (string)$item->getData('description'),
                'qty' => (float)$item->getData('qty'),
                'unit_price' => 0,
                'discount_amount' => 0,
                'tax_rate' => 0,
            ];
        }

        return $rows;
    }

    /**
     * @return string
     */
    public function getItemsJson(): string
    {
        return (string)json_encode($this->getItems(), JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return string
     */
    public function getDefaultPaymentTerms(): string
    {
        return (string)$this->getQuotation()?->getData('payment_terms')
            ?: $this->config->getPaymentTermsDefault();
    }

    /**
     * @return string
     */
    public function getDefaultWarranty(): string
    {
        return (string)$this->getQuotation()?->getData('warranty_terms')
            ?: $this->config->getWarrantyDefault();
    }

    /**
     * @return string
     */
    public function getDefaultValidUntil(): string
    {
        $value = (string)$this->getQuotation()?->getData('valid_until');

        return $value !== '' ? $value : date('Y-m-d', strtotime('+' . $this->config->getQuoteValidDays() . ' days'));
    }
}
