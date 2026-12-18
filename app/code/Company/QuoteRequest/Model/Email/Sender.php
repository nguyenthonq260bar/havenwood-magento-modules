<?php
/**
 * Sends quote request notifications through TransportBuilder.
 *
 * The sender never throws: it returns an error message so callers can keep
 * persisted data intact and record delivery failures for an admin retry.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Email;

use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Money;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\App\Area;
use Magento\Framework\Escaper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Sender
{
    /**
     * @param TransportBuilder $transportBuilder
     * @param Escaper $escaper
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TransportBuilder $transportBuilder,
        private readonly Escaper $escaper,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param string $type request_received|quotation_sent|accepted|rejected
     * @param QuoteRequest $request
     * @param Quotation|null $quotation
     * @param string|null $accessUrl
     * @return string empty string on success, error message otherwise
     */
    public function send(string $type, QuoteRequest $request, ?Quotation $quotation = null, ?string $accessUrl = null): string
    {
        $email = trim((string)$request->getData('customer_email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return (string)__('The customer email address is invalid.');
        }

        $storeId = (int)$request->getData('store_id');
        $templateId = $this->config->getEmailTemplate($type, $storeId);
        if ($templateId === '') {
            return (string)__('The email template is not configured.');
        }

        try {
            $transport = $this->transportBuilder
                ->setTemplateIdentifier($templateId)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars([
                    'data' => $this->buildVars($request, $quotation, $accessUrl),
                ])
                ->setFromByScope($this->config->getEmailIdentity($storeId), $storeId)
                ->addTo($email, (string)$request->getData('customer_name'))
                ->getTransport();

            $transport->sendMessage();

            return '';
        } catch (\Throwable $exception) {
            $this->logger->error(sprintf(
                'Quote request email "%s" failed for #%s: %s',
                $type,
                (string)$request->getData('request_number'),
                $exception->getMessage()
            ));

            return $exception->getMessage();
        }
    }

    /**
     * Email the payOS payment link of a converted order.
     *
     * @param QuoteRequest $request
     * @param Quotation|null $quotation
     * @param OrderInterface $order
     * @param string $paymentUrl
     * @return string empty string on success, error message otherwise
     */
    public function sendPaymentLink(
        QuoteRequest $request,
        ?Quotation $quotation,
        OrderInterface $order,
        string $paymentUrl
    ): string {
        $email = trim((string)$request->getData('customer_email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return (string)__('The customer email address is invalid.');
        }
        $paymentUrl = trim($paymentUrl);
        if ($paymentUrl === '' || filter_var($paymentUrl, FILTER_VALIDATE_URL) === false) {
            return (string)__('The payment link is empty or invalid.');
        }
        $scheme = strtolower((string)parse_url($paymentUrl, PHP_URL_SCHEME));
        $host = (string)parse_url($paymentUrl, PHP_URL_HOST);
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return (string)__('The payment link scheme or host is invalid.');
        }

        $storeId = (int)$request->getData('store_id');
        $templateId = $this->config->getEmailTemplate('payment_link', $storeId);
        if ($templateId === '') {
            return (string)__('The email template is not configured.');
        }

        $vars = $this->buildVars($request, $quotation, null);
        $vars['order_increment_id'] = $this->escaper->escapeHtml((string)$order->getIncrementId());
        $vars['payment_url'] = $this->escaper->escapeUrl($paymentUrl);
        $vars['order_total'] = $this->escaper->escapeHtml(
            number_format((float)$order->getGrandTotal(), 0, ',', '.')
            . ' ' . (string)$order->getOrderCurrencyCode()
        );

        try {
            $transport = $this->transportBuilder
                ->setTemplateIdentifier($templateId)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars(['data' => $vars])
                ->setFromByScope($this->config->getEmailIdentity($storeId), $storeId)
                ->addTo($email, (string)$request->getData('customer_name'))
                ->getTransport();

            $transport->sendMessage();

            return '';
        } catch (\Throwable $exception) {
            $this->logger->error(sprintf(
                'Quote request payment link email failed for order #%s: %s',
                (string)$order->getIncrementId(),
                $exception->getMessage()
            ));

            return $exception->getMessage();
        }
    }

    /**
     * @param QuoteRequest $request
     * @param Quotation|null $quotation
     * @param string|null $accessUrl
     * @return array<string, mixed>
     */
    private function buildVars(QuoteRequest $request, ?Quotation $quotation, ?string $accessUrl): array
    {
        $vars = [
            'customer_name' => $this->escaper->escapeHtml((string)$request->getData('customer_name')),
            'request_number' => $this->escaper->escapeHtml((string)$request->getData('request_number')),
            'request_status' => $this->escaper->escapeHtml($request->getStatusLabel()),
            'access_url' => $accessUrl ? $this->escaper->escapeUrl($accessUrl) : '',
            'store_name' => $this->escaper->escapeHtml($this->getStoreName((int)$request->getData('store_id'))),
        ];

        if ($quotation !== null) {
            $vars['quotation_number'] = $this->escaper->escapeHtml((string)$quotation->getData('quotation_number'));
            $vars['quotation_version'] = (int)$quotation->getData('version');
            $vars['grand_total'] = $this->escaper->escapeHtml($this->formatAmount($quotation));
            $vars['valid_until'] = $this->escaper->escapeHtml((string)$quotation->getData('valid_until'));
            $vars['payment_terms'] = nl2br($this->escaper->escapeHtml((string)$quotation->getData('payment_terms')));
        }

        return $vars;
    }

    /**
     * Prefer the company name, then the store view name.
     *
     * @param int $storeId
     * @return string
     */
    private function getStoreName(int $storeId): string
    {
        $companyName = trim((string)$this->scopeConfig->getValue(
            'general/store_information/name',
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $storeId
        ));

        if ($companyName !== '') {
            return $companyName;
        }

        return (string)$this->storeManager->getStore($storeId)->getName();
    }

    /**
     * @param Quotation $quotation
     * @return string
     */
    private function formatAmount(Quotation $quotation): string
    {
        $amount = Money::fromDb($quotation->getData('grand_total'));

        return number_format($amount, 0, ',', '.') . ' ' . (string)$quotation->getData('currency');
    }
}
