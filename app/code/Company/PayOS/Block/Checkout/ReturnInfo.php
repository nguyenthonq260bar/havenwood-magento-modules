<?php
/**
 * Dữ liệu hiển thị cho trang return. Chỉ đọc, không ghi DB.
 */
declare(strict_types=1);

namespace Company\PayOS\Block\Checkout;

use Company\PayOS\Controller\Checkout\ReturnAction;
use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\Token;
use Company\PayOS\Model\Transaction;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Api\Data\OrderInterface;

class ReturnInfo extends Template
{
    private Registry $registry;

    private UrlInterface $urlBuilder;

    private Token $token;

    private PriceCurrencyInterface $priceCurrency;

    public function __construct(
        Template\Context $context,
        Registry $registry,
        UrlInterface $urlBuilder,
        Token $token,
        PriceCurrencyInterface $priceCurrency,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->registry = $registry;
        $this->urlBuilder = $urlBuilder;
        $this->token = $token;
        $this->priceCurrency = $priceCurrency;
    }

    public function getOrder(): ?OrderInterface
    {
        $order = $this->registry->registry(ReturnAction::REGISTRY_ORDER);

        return $order instanceof OrderInterface ? $order : null;
    }

    public function getTransaction(): ?Transaction
    {
        $transaction = $this->registry->registry(ReturnAction::REGISTRY_TRANSACTION);

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function isPaid(): bool
    {
        $transaction = $this->getTransaction();

        return $transaction !== null
            && strtoupper((string)$transaction->getStatus()) === Transaction::STATUS_PAID;
    }

    public function getOrderIncrementId(): string
    {
        $order = $this->getOrder();

        return $order !== null ? (string)$order->getIncrementId() : '';
    }

    public function getFormattedTotal(): string
    {
        $order = $this->getOrder();
        if ($order === null) {
            return '';
        }

        return (string)$this->priceCurrency->format(
            (float)$order->getGrandTotal(),
            false,
            \Magento\Framework\Pricing\PriceCurrencyInterface::DEFAULT_PRECISION,
            null,
            (string)$order->getOrderCurrencyCode()
        );
    }

    public function getStatusMessage(): string
    {
        $transaction = $this->getTransaction();

        if ($transaction === null) {
            return (string)__('No payOS transaction was found for this order. You can try paying again.');
        }

        $status = strtoupper((string)$transaction->getStatus());
        $lastResult = (string)$transaction->getLastResult();

        if ($status === Transaction::STATUS_PAID) {
            return (string)__(
                'Payment confirmed. Your order is being processed by the store.'
            );
        }

        if ($status === Transaction::STATUS_PROCESSING) {
            return (string)__('payOS is processing the transaction. Please wait a few minutes.');
        }

        if ($status === Transaction::STATUS_CANCELLED) {
            return (string)__('The payment transaction was cancelled. You can create a new payment link.');
        }

        if ($status === Transaction::STATUS_FAILED) {
            if ($lastResult === PaymentLinkManager::LAST_CREDENTIALS_REJECTED) {
                return (string)__(
                    'The store payOS payment configuration is incomplete. Please contact the store for assistance.'
                );
            }
            if ($lastResult === PaymentLinkManager::LAST_RATE_LIMITED) {
                return (string)__('The store is receiving too many payment requests. Please try again in a few minutes.');
            }

            return (string)__(
                'Unable to create a payment link. Please try again or choose another payment method.'
            );
        }

        if (in_array($lastResult, [
            PaymentLinkManager::LAST_CREATE_STARTED,
            PaymentLinkManager::LAST_SERVER_ERROR,
            PaymentLinkManager::LAST_TIMEOUT,
            PaymentLinkManager::LAST_INVALID_RESPONSE,
            PaymentLinkManager::LAST_MISSING_LINK,
            PaymentLinkManager::LAST_LINK_NOT_PERSISTED,
        ], true)) {
            return (string)__(
                'We could not determine the result of the payment link creation. '
                . 'Please do not pay again immediately; the store will check and contact you.'
            );
        }

        return (string)__(
            'We have not received payment confirmation from payOS. '
            . 'If you have already paid, the order updates automatically when payOS sends the notification. '
            . 'Please do not pay again immediately.'
        );
    }

    public function canRetry(): bool
    {
        $transaction = $this->getTransaction();
        if ($transaction === null) {
            return true;
        }

        $status = strtoupper((string)$transaction->getStatus());
        if ($status === Transaction::STATUS_CANCELLED) {
            return true;
        }

        if ($status === Transaction::STATUS_FAILED) {
            return in_array((string)$transaction->getLastResult(), PaymentLinkManager::RETRYABLE_RESULTS, true);
        }

        return false;
    }

    public function getRetryUrl(): string
    {
        $order = $this->getOrder();
        if ($order === null) {
            return '';
        }

        $token = $this->token->generate($order);
        if ($token === '') {
            return '';
        }

        return (string)$this->urlBuilder->getUrl('payos/checkout/redirect', [
            'order' => (int)$order->getEntityId(),
            'token' => $token,
            '_nosid' => true,
        ]);
    }

    public function getContinueUrl(): string
    {
        return (string)$this->urlBuilder->getUrl('/');
    }
}
