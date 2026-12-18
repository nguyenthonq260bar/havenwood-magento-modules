<?php
/**
 * Tạo (hoặc tái sử dụng) payment link rồi redirect khách sang payOS.
 *
 * Chỉ nhận order_id + token do module sinh ra; không nhận amount/orderCode
 * từ request. Không đổi state order, không tạo invoice.
 */
declare(strict_types=1);

namespace Company\PayOS\Controller\Checkout;

use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\Token;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

class Redirect extends Action implements HttpGetActionInterface
{
    private OrderRepositoryInterface $orderRepository;

    private Token $token;

    private PaymentLinkManager $paymentLinkManager;

    private UrlInterface $urlBuilder;

    private RedirectFactory $redirectFactory;

    private LoggerInterface $logger;

    public function __construct(
        Context $context,
        OrderRepositoryInterface $orderRepository,
        Token $token,
        PaymentLinkManager $paymentLinkManager,
        UrlInterface $urlBuilder,
        RedirectFactory $redirectFactory,
        LoggerInterface $logger
    ) {
        parent::__construct($context);
        $this->orderRepository = $orderRepository;
        $this->token = $token;
        $this->paymentLinkManager = $paymentLinkManager;
        $this->urlBuilder = $urlBuilder;
        $this->redirectFactory = $redirectFactory;
        $this->logger = $logger;
    }

    public function execute(): ResultInterface
    {
        $orderId = (int)$this->getRequest()->getParam('order');
        $token = (string)$this->getRequest()->getParam('token');

        if ($orderId < 1 || $token === '') {
            return $this->redirectToHome();
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (NoSuchEntityException $e) {
            return $this->redirectToHome();
        }

        if (!$this->token->isValid($order, $token)) {
            $this->logger->warning('payOS redirect: invalid token', ['order_id' => $orderId]);

            return $this->redirectToHome();
        }

        $returnUrl = $this->urlBuilder->getUrl('payos/checkout/return', [
            'order' => $orderId,
            'token' => $token,
            '_nosid' => true,
        ]);
        $cancelUrl = $this->urlBuilder->getUrl('payos/checkout/return', [
            'order' => $orderId,
            'token' => $token,
            'cancel' => 1,
            '_nosid' => true,
        ]);

        $result = $this->paymentLinkManager->getOrCreate($order, $returnUrl, $cancelUrl);

        if ($result->isRedirect()) {
            return $this->redirectFactory->create()->setUrl((string)$result->getCheckoutUrl());
        }

        // PAID / lỗi / đang xử lý: để trang return hiển thị trạng thái từ DB.
        return $this->redirectFactory->create()->setUrl($returnUrl);
    }

    private function redirectToHome(): ResultInterface
    {
        return $this->redirectFactory->create()->setPath('/');
    }
}
