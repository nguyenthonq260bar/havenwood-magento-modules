<?php
/**
 * Creates (or reuses) the payOS payment link of an order converted from an
 * accepted quotation and emails it to the customer.
 *
 * All payment logic stays inside Company_PayOS (PaymentLinkManager, Token,
 * PaymentLinkResult). This service only decides eligibility, builds the
 * storefront return/cancel URLs and sends the payment link email.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Payment;

use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\PaymentLinkResult;
use Company\PayOS\Model\Checkout\Token as PayosToken;
use Company\PayOS\Model\Config as PayosConfig;
use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Email\Sender;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

class PayosLinkService
{
    public const PAYOS_METHOD_CODE = 'payos';

    /**
     * @param PaymentLinkManager $paymentLinkManager
     * @param PayosToken $payosToken
     * @param PayosConfig $payosConfig
     * @param Config $config
     * @param Sender $emailSender
     * @param UrlInterface $urlBuilder
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly PaymentLinkManager $paymentLinkManager,
        private readonly PayosToken $payosToken,
        private readonly PayosConfig $payosConfig,
        private readonly Config $config,
        private readonly Sender $emailSender,
        private readonly UrlInterface $urlBuilder,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * payOS active + đủ 3 credentials decrypt được cho store.
     *
     * @param int $storeId
     * @return bool
     */
    public function isAvailable(int $storeId): bool
    {
        return $this->payosConfig->isActive($storeId) && $this->payosConfig->isConfigured($storeId);
    }

    /**
     * @return string
     */
    public function getUnavailableReason(): string
    {
        return (string)__(
            'payOS is not available: the method is disabled or Client ID / API Key / Checksum Key are missing or cannot be decrypted. Configure payOS in Stores > Configuration > Sales > Payment Methods before converting to a payOS order.'
        );
    }

    /**
     * @param OrderInterface $order
     * @return bool
     */
    public function isPayosOrder(OrderInterface $order): bool
    {
        $payment = $order->getPayment();

        return $payment !== null && (string)$payment->getMethod() === self::PAYOS_METHOD_CODE;
    }

    /**
     * Create/reuse the payOS link and (optionally) email it.
     *
     * @param QuoteRequest $request
     * @param Quotation|null $quotation
     * @param OrderInterface $order
     * @param bool $forceResend email again even when the link already existed
     * @return array{state: string, message: string, checkout_url: string|null, email_error: string}
     */
    public function createAndSend(
        QuoteRequest $request,
        ?Quotation $quotation,
        OrderInterface $order,
        bool $forceResend = false
    ): array {
        $result = ['state' => 'skipped', 'message' => '', 'checkout_url' => null, 'email_error' => ''];

        if (!$this->isPayosOrder($order)) {
            return $result;
        }

        $storeId = (int)$order->getStoreId();
        if (!$this->isAvailable($storeId)) {
            $result['state'] = 'error';
            $result['message'] = $this->getUnavailableReason();

            return $result;
        }

        $token = $this->payosToken->generate($order);
        $returnUrl = $this->urlBuilder->getUrl('payos/checkout/return', [
            'order' => (int)$order->getEntityId(),
            'token' => $token,
            '_nosid' => true,
            '_scope' => $storeId,
        ]);
        $cancelUrl = $this->urlBuilder->getUrl('payos/checkout/return', [
            'order' => (int)$order->getEntityId(),
            'token' => $token,
            'cancel' => 1,
            '_nosid' => true,
            '_scope' => $storeId,
        ]);

        $linkResult = $this->paymentLinkManager->getOrCreate($order, $returnUrl, $cancelUrl);
        $result['state'] = $linkResult->getState();
        $result['message'] = $linkResult->getMessage();
        $result['checkout_url'] = $linkResult->getCheckoutUrl();

        if (!$linkResult->isRedirect()) {
            $this->logger->warning('QuoteRequest payOS link not created', [
                'order_id' => (int)$order->getEntityId(),
                'state' => $linkResult->getState(),
                'message' => $linkResult->getMessage(),
            ]);

            return $result;
        }

        $isNewLink = $linkResult->getState() === PaymentLinkResult::CREATED;
        if (!$isNewLink && !$forceResend) {
            $result['message'] = (string)__('The payOS payment link already exists; the customer was not emailed again.');

            return $result;
        }

        $result['email_error'] = $this->emailSender->sendPaymentLink(
            $request,
            $quotation,
            $order,
            (string)$linkResult->getCheckoutUrl()
        );

        return $result;
    }
}
