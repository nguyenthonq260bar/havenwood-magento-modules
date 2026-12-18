<?php
/**
 * Sau khi đặt hàng thành công (Onepage Success), chuyển khách sang
 * controller tạo payment link payOS.
 *
 * Không gọi API ở đây: việc tạo link (và lock/idempotency) nằm ở
 * Controller\Checkout\Redirect + PaymentLinkManager.
 */
declare(strict_types=1);

namespace Company\PayOS\Plugin\Checkout;

use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\Token;
use Magento\Checkout\Controller\Onepage\Success;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class SuccessPlugin
{
    private CheckoutSession $checkoutSession;

    private Token $token;

    private UrlInterface $urlBuilder;

    private RedirectFactory $redirectFactory;

    private LoggerInterface $logger;

    public function __construct(
        CheckoutSession $checkoutSession,
        Token $token,
        UrlInterface $urlBuilder,
        RedirectFactory $redirectFactory,
        LoggerInterface $logger
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->token = $token;
        $this->urlBuilder = $urlBuilder;
        $this->redirectFactory = $redirectFactory;
        $this->logger = $logger;
    }

    /**
     * @param ResultInterface $result
     * @return ResultInterface
     */
    public function afterExecute(Success $subject, $result)
    {
        try {
            $order = $this->checkoutSession->getLastRealOrder();
        } catch (\Throwable $e) {
            return $result;
        }

        if (!$order || !$order->getId()) {
            return $result;
        }

        $payment = $order->getPayment();
        if ($payment === null || (string)$payment->getMethod() !== PaymentLinkManager::PAYOS_METHOD_CODE) {
            return $result;
        }

        if ((string)$order->getState() !== Order::STATE_PENDING_PAYMENT) {
            return $result;
        }

        try {
            if (!$payment->getMethodInstance()->isAvailable()) {
                return $result;
            }
        } catch (\Throwable $e) {
            $this->logger->warning('payOS success redirect: cannot resolve method availability');

            return $result;
        }

        $token = $this->token->generate($order);
        if ($token === '') {
            return $result;
        }

        $url = $this->urlBuilder->getUrl('payos/checkout/redirect', [
            'order' => (int)$order->getEntityId(),
            'token' => $token,
            '_nosid' => true,
        ]);

        return $this->redirectFactory->create()->setUrl($url);
    }
}
