<?php
/**
 * Module configuration reader.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_ENABLED = 'quote_request/general/enabled';
    private const XML_PATH_VALID_DAYS = 'quote_request/general/quote_valid_days';
    private const XML_PATH_TOKEN_DAYS = 'quote_request/general/access_token_days';
    private const XML_PATH_MAX_ATTACHMENTS = 'quote_request/general/max_attachments';
    private const XML_PATH_MAX_SIZE_MB = 'quote_request/general/max_attachment_size_mb';
    private const XML_PATH_ALLOWED_EXT = 'quote_request/general/allowed_extensions';
    private const XML_PATH_ORDER_CUSTOM_ITEM_SKU = 'quote_request/order/custom_item_sku';
    private const XML_PATH_ORDER_INSTALLATION_SKU = 'quote_request/order/installation_sku';
    private const XML_PATH_ORDER_PAYMENT = 'quote_request/order/payment_method';
    private const XML_PATH_ORDER_SHIPPING = 'quote_request/order/shipping_method';
    private const XML_PATH_QUOTE_DELIVERY_ACTIVE = 'carriers/quotedelivery/active';
    private const XML_PATH_PAYOS_AUTO_LINK = 'quote_request/order/payos_auto_link';
    private const XML_PATH_PAYMENT_TERMS = 'quote_request/general/payment_terms_default';
    private const XML_PATH_WARRANTY = 'quote_request/general/warranty_default';
    private const XML_PATH_EMAIL_IDENTITY = 'quote_request/email/email_sender_identity';
    private const XML_PATH_TPL_REQUEST = 'quote_request/email/email_template_request_received';
    private const XML_PATH_TPL_SENT = 'quote_request/email/email_template_quotation_sent';
    private const XML_PATH_TPL_ACCEPTED = 'quote_request/email/email_template_accepted';
    private const XML_PATH_TPL_REJECTED = 'quote_request/email/email_template_rejected';
    private const XML_PATH_TPL_PAYMENT_LINK = 'quote_request/email/email_template_payment_link';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function getQuoteValidDays(?int $storeId = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_VALID_DAYS, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function getAccessTokenDays(?int $storeId = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_TOKEN_DAYS, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function getMaxAttachments(?int $storeId = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_MAX_ATTACHMENTS, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function getMaxAttachmentSizeMb(?int $storeId = null): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_MAX_SIZE_MB, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param int|null $storeId
     * @return string[]
     */
    public function getAllowedExtensions(?int $storeId = null): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_ALLOWED_EXT, ScopeInterface::SCOPE_STORE, $storeId);

        return array_values(array_filter(array_map(
            static fn (string $ext): string => strtolower(trim($ext)),
            explode(',', $raw)
        )));
    }

    /**
     * Placeholder product SKU used to carry custom quotation lines in an order.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrderCustomItemSku(?int $storeId = null): string
    {
        return trim((string)$this->scopeConfig->getValue(
            self::XML_PATH_ORDER_CUSTOM_ITEM_SKU,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * Placeholder product SKU used for installation fee lines in an order.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrderInstallationSku(?int $storeId = null): string
    {
        return trim((string)$this->scopeConfig->getValue(
            self::XML_PATH_ORDER_INSTALLATION_SKU,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getOrderPaymentMethod(?int $storeId = null): string
    {
        $method = (string)$this->scopeConfig->getValue(
            self::XML_PATH_ORDER_PAYMENT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $method !== '' ? $method : 'checkmo';
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getOrderShippingMethod(?int $storeId = null): string
    {
        $method = (string)$this->scopeConfig->getValue(
            self::XML_PATH_ORDER_SHIPPING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $method !== '' ? $method : 'quotedelivery_delivery';
    }

    /**
     * Quote Delivery carrier status (carriers/quotedelivery/active).
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isQuoteDeliveryEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_QUOTE_DELIVERY_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Whether a payOS payment link is created and emailed right after conversion.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isPayosAutoLinkEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PAYOS_AUTO_LINK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getPaymentTermsDefault(?int $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_PAYMENT_TERMS, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getWarrantyDefault(?int $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_WARRANTY, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getEmailIdentity(?int $storeId = null): string
    {
        $identity = (string)$this->scopeConfig->getValue(self::XML_PATH_EMAIL_IDENTITY, ScopeInterface::SCOPE_STORE, $storeId);

        return $identity !== '' ? $identity : 'sales';
    }

    /**
     * @param string $type
     * @param int|null $storeId
     * @return string
     */
    public function getEmailTemplate(string $type, ?int $storeId = null): string
    {
        $paths = [
            'request_received' => self::XML_PATH_TPL_REQUEST,
            'quotation_sent' => self::XML_PATH_TPL_SENT,
            'accepted' => self::XML_PATH_TPL_ACCEPTED,
            'rejected' => self::XML_PATH_TPL_REJECTED,
            'payment_link' => self::XML_PATH_TPL_PAYMENT_LINK,
        ];

        if (!isset($paths[$type])) {
            return '';
        }

        return (string)$this->scopeConfig->getValue($paths[$type], ScopeInterface::SCOPE_STORE, $storeId);
    }
}
