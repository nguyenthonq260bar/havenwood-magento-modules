<?php
/**
 * Trang khách được payOS redirect về.
 *
 * KHÔNG xác nhận thanh toán từ query string, KHÔNG capture/invoice,
 * KHÔNG đổi state order. Chỉ đọc transaction nội bộ và hiển thị trạng thái.
 * Việc xác nhận thanh toán do webhook (WebhookProcessor) xử lý.
 */
declare(strict_types=1);

namespace Company\PayOS\Controller\Checkout;

use Company\PayOS\Model\Checkout\Token;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\OrderRepositoryInterface;

class ReturnAction extends Action implements HttpGetActionInterface
{
    public const REGISTRY_ORDER = 'payos_checkout_return_order';
    public const REGISTRY_TRANSACTION = 'payos_checkout_return_transaction';

    private OrderRepositoryInterface $orderRepository;

    private TransactionRepository $transactionRepository;

    private Token $token;

    private Registry $registry;

    private PageFactory $pageFactory;

    private RedirectFactory $redirectFactory;

    public function __construct(
        Context $context,
        OrderRepositoryInterface $orderRepository,
        TransactionRepository $transactionRepository,
        Token $token,
        Registry $registry,
        PageFactory $pageFactory,
        RedirectFactory $redirectFactory
    ) {
        parent::__construct($context);
        $this->orderRepository = $orderRepository;
        $this->transactionRepository = $transactionRepository;
        $this->token = $token;
        $this->registry = $registry;
        $this->pageFactory = $pageFactory;
        $this->redirectFactory = $redirectFactory;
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
            return $this->redirectToHome();
        }

        $this->registry->register(self::REGISTRY_ORDER, $order, true);
        $this->registry->register(
            self::REGISTRY_TRANSACTION,
            $this->transactionRepository->getLatestByOrderId($orderId),
            true
        );

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('payOS payment result'));

        return $page;
    }

    private function redirectToHome(): ResultInterface
    {
        return $this->redirectFactory->create()->setPath('/');
    }
}
