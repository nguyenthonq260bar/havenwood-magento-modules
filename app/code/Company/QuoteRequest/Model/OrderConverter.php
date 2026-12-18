<?php
/**
 * Converts an accepted quotation into a native Magento Sales Order.
 *
 * The order is built through the native quote/order pipeline
 * (QuoteManagement::submit) so all Magento integrations (order emails,
 * invoices, payment methods, InstallationBooking observers, ...) keep working.
 *
 * Quotation financial values are authoritative: after totals collection the
 * quote totals are overwritten with the quotation snapshot, therefore the
 * created order keeps the exact figures the customer accepted.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Payment\PayosLinkService;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Payment\Model\Config as PaymentConfig;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\Quote\ItemFactory as QuoteItemFactory;
use Magento\Quote\Api\CartRepositoryInterface as QuoteRepository;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderConverter
{
    private const LOCK_PREFIX = 'company_quote_request_convert_';

    /**
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuoteRequestFactory $requestFactory
     * @param QuoteFactory $quoteFactory
     * @param QuoteItemFactory $quoteItemFactory
     * @param QuoteManagement $quoteManagement
     * @param QuoteRepository $quoteRepository
     * @param ProductRepositoryInterface $productRepository
     * @param CustomerRepositoryInterface $customerRepository
     * @param StoreManagerInterface $storeManager
     * @param PaymentConfig $paymentConfig
     * @param QuotationItemFactory $quotationItemFactory
     * @param StatusLogger $statusLogger
     * @param Config $config
     * @param LockManagerInterface $lockManager
     * @param ResourceConnection $resourceConnection
     * @param DataObjectFactory $dataObjectFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuoteFactory $quoteFactory,
        private readonly QuoteItemFactory $quoteItemFactory,
        private readonly QuoteManagement $quoteManagement,
        private readonly QuoteRepository $quoteRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly PaymentConfig $paymentConfig,
        private readonly QuotationItemFactory $quotationItemFactory,
        private readonly StatusLogger $statusLogger,
        private readonly Config $config,
        private readonly LockManagerInterface $lockManager,
        private readonly ResourceConnection $resourceConnection,
        private readonly DataObjectFactory $dataObjectFactory,
        private readonly LoggerInterface $logger,
        private readonly PayosLinkService $payosLinkService
    ) {
    }

    /**
     * @param int $quotationId
     * @param array<string, string> $address
     * @param string $paymentMethod
     * @param string|null $shippingMethod
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return OrderInterface
     * @throws LocalizedException
     */
    public function convert(
        int $quotationId,
        array $address,
        string $paymentMethod,
        ?string $shippingMethod = null,
        ?int $adminUserId = null,
        ?string $adminUserName = null,
        ?string $ip = null
    ): OrderInterface {
        $lockName = self::LOCK_PREFIX . $quotationId;
        if (!$this->lockManager->lock($lockName, 10)) {
            throw new LocalizedException(__('A conversion for this quotation is already in progress.'));
        }

        try {
            $order = $this->doConvert($quotationId, $address, $paymentMethod, $shippingMethod, $adminUserId, $adminUserName, $ip);
        } finally {
            $this->lockManager->unlock($lockName);
        }

        return $order;
    }

    /**
     * @param int $quotationId
     * @param array<string, string> $address
     * @param string $paymentMethod
     * @param string|null $shippingMethod
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return OrderInterface
     * @throws LocalizedException
     */
    private function doConvert(
        int $quotationId,
        array $address,
        string $paymentMethod,
        ?string $shippingMethod,
        ?int $adminUserId,
        ?string $adminUserName,
        ?string $ip
    ): OrderInterface {
        $quotation = $this->quotationRepository->getById($quotationId);
        $request = $this->requestRepository->getById((int)$quotation->getData('request_id'));

        try {
            if ((string)$quotation->getData('status') !== Quotation::STATUS_ACCEPTED) {
                throw new LocalizedException(__('Only an accepted quotation can be converted to an order.'));
            }
            if ((string)$quotation->getData('order_id') !== '') {
                throw new LocalizedException(__(
                    'This quotation was already converted to order %1.',
                    (string)$quotation->getData('order_increment_id')
                ));
            }
            if ((string)$request->getData('order_id') !== '') {
                throw new LocalizedException(__(
                    'This quote request was already converted to order %1.',
                    (string)$request->getData('order_increment_id')
                ));
            }

            $this->validateAddress($address);
            $this->validatePaymentMethod($paymentMethod);

            $storeId = (int)$request->getData('store_id') ?: null;
            $store = $this->storeManager->getStore($storeId);

            if ($paymentMethod === PayosLinkService::PAYOS_METHOD_CODE
                && !$this->payosLinkService->isAvailable((int)$store->getId())
            ) {
                throw new LocalizedException($this->payosLinkService->getUnavailableReason());
            }
            $methodCode = $shippingMethod ?: $this->config->getOrderShippingMethod((int)$store->getId());
            if (str_starts_with($methodCode, 'quotedelivery_') && !$this->config->isQuoteDeliveryEnabled((int)$store->getId())) {
                throw new LocalizedException(__(
                    'The "Quote Delivery" shipping method is disabled. Enable it in Stores > Configuration > Sales > Shipping Methods before converting a quotation.'
                ));
            }
            $items = $this->loadQuotationItems($quotationId);
            if ($items === []) {
                throw new LocalizedException(__('The quotation has no items to convert.'));
            }

            $quote = $this->buildQuote($quotation, $request, $items, $address, $paymentMethod, $shippingMethod, (int)$store->getId());
            $quote->collectTotals();

            /* collectTotals() resets the shipping method when no rates are collected. */
            $shippingAddress = $quote->getShippingAddress();
            $methodCode = $shippingMethod ?: $this->config->getOrderShippingMethod((int)$store->getId());
            $shippingAddress->setShippingMethod($methodCode);
            $shippingAddress->setShippingDescription((string)__('Quotation delivery'));

            if (!$shippingAddress->getShippingRateByCode($methodCode)) {
                throw new LocalizedException(__(
                    'The shipping method "%1" is not available for the address. Enable a shipping carrier or choose another method.',
                    $methodCode
                ));
            }

            $this->applyQuotationTotals($quote, $quotation, $items);
            $quote->setTotalsCollectedFlag(true);

            /* The quote must be persisted first: QuoteManagement::submit() maps
               order items by quote item id, so unpersisted items (null id) collapse. */
            $this->quoteRepository->save($quote);

            $order = $this->quoteManagement->submit($quote);
            if (!$order || !$order->getId()) {
                throw new LocalizedException(__('The order could not be created.'));
            }

            $quotation->setData('order_id', (int)$order->getEntityId());
            $quotation->setData('order_increment_id', (string)$order->getIncrementId());
            $quotation->setData('converted_at', date('Y-m-d H:i:s'));
            $this->quotationRepository->save($quotation);

            $request->setData('order_id', (int)$order->getEntityId());
            $request->setData('order_increment_id', (string)$order->getIncrementId());
            $this->requestRepository->save($request);

            $this->statusLogger->audit(
                (int)$request->getId(),
                $quotationId,
                'quotation_converted',
                StatusHistory::ACTOR_ADMIN,
                $adminUserId,
                $adminUserName,
                null,
                (string)$order->getIncrementId(),
                $ip
            );

            return $order;
        } catch (\Throwable $exception) {
            $this->statusLogger->audit(
                (int)$request->getId(),
                $quotationId,
                'conversion_failed',
                StatusHistory::ACTOR_ADMIN,
                $adminUserId,
                $adminUserName,
                null,
                mb_substr($exception->getMessage(), 0, 2000),
                $ip
            );
            $this->logger->error(sprintf(
                'Quote request: conversion of quotation #%s failed: %s',
                (string)$quotationId,
                $exception->getMessage()
            ), ['exception' => $exception]);

            throw $exception instanceof LocalizedException
                ? $exception
                : new LocalizedException(__('Could not convert the quotation: %1', $exception->getMessage()), $exception);
        }
    }

    /**
     * @param int $quotationId
     * @return array<int, QuotationItem>
     */
    private function loadQuotationItems(int $quotationId): array
    {
        $collection = $this->quotationItemFactory->create()->getCollection()
            ->addFieldToFilter('quotation_id', $quotationId)
            ->setOrder('sort_order', 'ASC');

        return array_values($collection->getItems());
    }

    /**
     * @param Quotation $quotation
     * @param QuoteRequest $request
     * @param array<int, QuotationItem> $items
     * @param array<string, string> $address
     * @param string $paymentMethod
     * @param string|null $shippingMethod
     * @param int $storeId
     * @return \Magento\Quote\Model\Quote
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    private function buildQuote(
        Quotation $quotation,
        QuoteRequest $request,
        array $items,
        array $address,
        string $paymentMethod,
        ?string $shippingMethod,
        int $storeId
    ): \Magento\Quote\Model\Quote {
        $quote = $this->quoteFactory->create();
        $quote->setStoreId($storeId);
        $quote->setStore($this->storeManager->getStore($storeId));
        $quote->setIsActive(false);
        $quote->setIsMultiShipping(false);
        $quote->setCustomerEmail($address['email']);
        $quote->setCustomerFirstname($address['firstname']);
        $quote->setCustomerLastname($address['lastname']);

        $customerId = (int)$request->getData('customer_id');
        if ($customerId > 0) {
            try {
                $customer = $this->customerRepository->getById($customerId);
                $quote->assignCustomer($customer);
                $quote->setCustomerIsGuest(0);
            } catch (NoSuchEntityException $exception) {
                $quote->setCustomerIsGuest(1);
            }
        } else {
            $quote->setCustomerIsGuest(1);
        }

        $addressData = array_merge($address, ['email' => $address['email']]);
        $quote->getBillingAddress()->addData($addressData);
        $shippingAddress = $quote->getShippingAddress()->addData($addressData);
        $shippingAddress->setShippingMethod($shippingMethod ?: $this->config->getOrderShippingMethod($storeId));
        $shippingAddress->setShippingDescription((string)__('Quotation delivery'));
        $shippingAddress->setCollectShippingRates(true);

        /* Makes the shipping fee of the accepted quotation available to the
           Quote Delivery carrier (only quotes marked here get a rate). */
        $quote->setData(
            'quote_request_shipping_fee',
            \Company\QuoteRequest\Model\Money::toDb(
                \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('shipping_fee'))
            )
        );

        $placeholderSku = $this->config->getOrderCustomItemSku($storeId);

        foreach ($items as $line) {
            $sku = trim((string)$line->getData('sku'));
            $product = null;
            if ($sku !== '') {
                try {
                    $product = $this->productRepository->get($sku, false, $storeId);
                } catch (NoSuchEntityException $exception) {
                    $product = null;
                }
            }

            if ($product === null) {
                $product = $this->resolveConfiguredProduct(
                    $placeholderSku,
                    $storeId,
                    (string)__('This quotation contains custom lines without a catalog SKU. Configure "Custom Line Placeholder SKU" (product must exist) first.')
                );
            }

            $unitPrice = \Company\QuoteRequest\Model\Money::fromDb($line->getData('unit_price'));
            $discount = \Company\QuoteRequest\Model\Money::fromDb($line->getData('discount_amount'));
            $tax = \Company\QuoteRequest\Model\Money::fromDb($line->getData('tax_amount'));
            $qty = (float)$line->getData('qty');

            /* Items are created manually (not via addProduct) so quoted prices are
               kept untouched and equal products are never merged into one line. */
            $this->addQuoteItem(
                $quote,
                $product,
                (string)$line->getData('name'),
                $sku !== '' ? $sku : $placeholderSku,
                $qty,
                $unitPrice,
                $discount,
                $tax
            );
        }

        $installation = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('installation_fee'));
        if ($installation > 0) {
            $installationSku = $this->config->getOrderInstallationSku($storeId);
            $this->addCustomLine(
                $quote,
                $installationSku,
                $storeId,
                (string)__('Installation service'),
                $installation
            );
        }

        /* The quote is not persisted yet, so the payment must be attached manually. */
        $payment = $quote->getPayment();
        $payment->setQuote($quote);
        $payment->importData(['method' => $paymentMethod]);
        $quote->setPayment($payment);

        return $quote;
    }

    /**
     * Add a synthetic order line (installation, custom product) using a
     * configured carrier product. The product is never created automatically.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param string $placeholderSku
     * @param int $storeId
     * @param string $name
     * @param int $price
     * @return void
     * @throws LocalizedException
     */
    private function addCustomLine($quote, string $placeholderSku, int $storeId, string $name, int $price): void
    {
        $product = $this->resolveConfiguredProduct(
            $placeholderSku,
            $storeId,
            (string)__('The installation line SKU is not configured or the product does not exist. Set "Installation Line SKU" in the module configuration.')
        );
        $this->addQuoteItem($quote, $product, $name, $placeholderSku, 1.0, $price, 0, 0);
    }

    /**
     * Create a quote item with a fixed (quoted) price.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param string $name
     * @param string $sku
     * @param float $qty
     * @param int $unitPrice
     * @param int $discount
     * @param int $tax
     * @return void
     */
    private function addQuoteItem(
        $quote,
        $product,
        string $name,
        string $sku,
        float $qty,
        int $unitPrice,
        int $discount,
        int $tax
    ): void {
        $quoteItem = $this->quoteItemFactory->create();
        $quoteItem->setQuote($quote);
        $quoteItem->setStoreId((int)$quote->getStoreId());
        $quoteItem->setProduct($product);
        $quoteItem->setProductId((int)$product->getId());
        $quoteItem->setProductType(\Magento\Catalog\Model\Product\Type::TYPE_SIMPLE);
        $quoteItem->setSku($sku);
        $quoteItem->setName($name);
        $quoteItem->setQty($qty);
        $quoteItem->setIsQtyDecimal(0);
        $quoteItem->setWeight(0.0);
        $quoteItem->setPrice(\Company\QuoteRequest\Model\Money::toDb($unitPrice));
        $quoteItem->setBasePrice(\Company\QuoteRequest\Model\Money::toDb($unitPrice));
        $quoteItem->setCustomPrice($unitPrice);
        $quoteItem->setOriginalCustomPrice($unitPrice);
        $quoteItem->setTaxClassId(0);
        $quoteItem->setTaxPercent(0);
        $quoteItem->setTaxAmount(\Company\QuoteRequest\Model\Money::toDb($tax));
        $quoteItem->setBaseTaxAmount(\Company\QuoteRequest\Model\Money::toDb($tax));
        $quoteItem->setDiscountAmount(-$discount);
        $quoteItem->setBaseDiscountAmount(-$discount);
        $rowTotal = (int)round($unitPrice * $qty) - $discount;
        $quoteItem->setRowTotal(\Company\QuoteRequest\Model\Money::toDb($rowTotal));
        $quoteItem->setBaseRowTotal(\Company\QuoteRequest\Model\Money::toDb($rowTotal));
        $quoteItem->setPriceInclTax(\Company\QuoteRequest\Model\Money::toDb($unitPrice));
        $quoteItem->setBasePriceInclTax(\Company\QuoteRequest\Model\Money::toDb($unitPrice));
        $quote->addItem($quoteItem);
    }

    /**
     * @param string $placeholderSku
     * @param int $storeId
     * @param string $missingMessage
     * @return \Magento\Catalog\Api\Data\ProductInterface
     * @throws LocalizedException
     */
    private function resolveConfiguredProduct(string $placeholderSku, int $storeId, string $missingMessage)
    {
        if ($placeholderSku === '') {
            throw new LocalizedException(__($missingMessage));
        }

        try {
            return $this->productRepository->get($placeholderSku, false, $storeId);
        } catch (NoSuchEntityException $exception) {
            throw new LocalizedException(__('The configured placeholder product "%1" does not exist.', $placeholderSku));
        }
    }

    /**
     * Overwrite the collected totals with the accepted quotation snapshot.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param Quotation $quotation
     * @param array<int, QuotationItem> $items
     * @return void
     */
    private function applyQuotationTotals($quote, Quotation $quotation, array $items): void
    {
        $subtotal = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('subtotal'));
        $discount = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('discount_amount'));
        $tax = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('tax_amount'));
        $shipping = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('shipping_fee'));
        $installation = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('installation_fee'));
        $grand = \Company\QuoteRequest\Model\Money::fromDb($quotation->getData('grand_total'));
        $shippingTotal = $shipping;
        $subtotalWithCustomLines = $subtotal + $installation;

        $quote->setSubtotal($subtotalWithCustomLines);
        $quote->setBaseSubtotal($subtotalWithCustomLines);
        $quote->setDiscountAmount(-$discount);
        $quote->setBaseDiscountAmount(-$discount);
        $quote->setTaxAmount($tax);
        $quote->setBaseTaxAmount($tax);
        $quote->setShippingAmount($shippingTotal);
        $quote->setBaseShippingAmount($shippingTotal);
        $quote->setGrandTotal($grand);
        $quote->setBaseGrandTotal($grand);

        foreach ([$quote->getShippingAddress(), $quote->getBillingAddress()] as $address) {
            $address->setSubtotal($subtotalWithCustomLines);
            $address->setBaseSubtotal($subtotalWithCustomLines);
            $address->setDiscountAmount(-$discount);
            $address->setBaseDiscountAmount(-$discount);
            $address->setTaxAmount($tax);
            $address->setBaseTaxAmount($tax);
            $address->setShippingAmount($shippingTotal);
            $address->setBaseShippingAmount($shippingTotal);
            $address->setGrandTotal($grand);
            $address->setBaseGrandTotal($grand);
            $address->setAppliedTaxes([]);
            $address->setItems($address->getItems());
        }
    }

    /**
     * @param array<string, string> $address
     * @return void
     * @throws LocalizedException
     */
    private function validateAddress(array $address): void
    {
        foreach (['firstname', 'lastname', 'street', 'city', 'postcode', 'country_id', 'telephone', 'email'] as $field) {
            if (trim((string)($address[$field] ?? '')) === '') {
                throw new LocalizedException(__('The %1 field is required.', $field));
            }
        }

        if (!filter_var($address['email'], FILTER_VALIDATE_EMAIL)) {
            throw new LocalizedException(__('The customer email address is invalid.'));
        }
    }

    /**
     * @param string $paymentMethod
     * @return void
     * @throws LocalizedException
     */
    private function validatePaymentMethod(string $paymentMethod): void
    {
        $active = $this->paymentConfig->getActiveMethods();
        if (!isset($active[$paymentMethod])) {
            throw new LocalizedException(__('Payment method "%1" is not active.', $paymentMethod));
        }
    }
}
