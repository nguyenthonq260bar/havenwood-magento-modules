<?php
/**
 * Admin "convert accepted quotation to order" form block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block\Adminhtml\Quotation;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Money;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuotationItemFactory;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\Config as PaymentConfig;

class Convert extends Template
{
    /**
     * @param Context $context
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationItemFactory $quotationItemFactory
     * @param PaymentConfig $paymentConfig
     * @param PaymentHelper $paymentHelper
     * @param Config $config
     * @param FormKey $formKeyGenerator
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationItemFactory $quotationItemFactory,
        private readonly PaymentConfig $paymentConfig,
        private readonly PaymentHelper $paymentHelper,
        private readonly Config $config,
        private readonly FormKey $formKeyGenerator,
        array $data = []
    ) {
        parent::__construct($context, $data);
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
     * @return QuoteRequest|null
     */
    public function getQuoteRequest(): ?QuoteRequest
    {
        $request = $this->getData('quote_request');

        return $request instanceof QuoteRequest ? $request : null;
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

        return array_values($this->quotationItemFactory->create()->getCollection()
            ->addFieldToFilter('quotation_id', (int)$quotation->getId())
            ->setOrder('sort_order', 'ASC')
            ->getItems());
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
    public function getActionUrl(): string
    {
        return $this->getUrl('quoterequest/quotation/convertpost');
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getPaymentMethods(): array
    {
        $active = $this->paymentConfig->getActiveMethods();
        $options = [];
        foreach (array_keys($active) as $code) {
            try {
                $title = (string)$this->paymentHelper->getMethodInstance($code)->getTitle();
            } catch (\Throwable $exception) {
                $title = $code;
            }
            $options[] = ['value' => $code, 'label' => $title . ' (' . $code . ')'];
        }

        return $options;
    }

    /**
     * @return string
     */
    public function getDefaultPaymentMethod(): string
    {
        return $this->config->getOrderPaymentMethod();
    }

    /**
     * @return string
     */
    public function getDefaultShippingMethod(): string
    {
        return $this->config->getOrderShippingMethod();
    }

    /**
     * @return array<string, string>
     */
    public function getDefaultAddress(): array
    {
        $request = $this->getQuoteRequest();
        $name = $request ? (string)$request->getData('customer_name') : '';
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $firstname = (string)array_shift($parts);
        $lastname = $parts !== [] ? implode(' ', $parts) : $firstname;

        return [
            'firstname' => $firstname !== '' ? $firstname : 'Customer',
            'lastname' => $lastname,
            'email' => $request ? (string)$request->getData('customer_email') : '',
            'telephone' => $request ? (string)$request->getData('customer_phone') : '',
            'street' => '',
            'city' => '',
            'postcode' => '',
            'country_id' => 'VN',
            'region' => '',
        ];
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
     * @return string
     */
    public function getBackUrl(): string
    {
        $quotation = $this->getQuotation();

        return $this->getUrl('quoterequest/quotation/view', ['quotation_id' => $quotation ? (int)$quotation->getId() : 0]);
    }
}
