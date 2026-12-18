<?php
/**
 * payOS webhook endpoint: POST /payos/webhook
 *
 * Controller CHỈ làm HTTP adapter:
 *  - kiểm tra Content-Type / body JSON / shape object
 *  - gọi WebhookProcessor
 *  - map WebhookResult -> HTTP status
 * Không xử lý nghiệp vụ thanh toán, không đọc/ghi DB, không gọi payOS.
 */
declare(strict_types=1);

namespace Company\PayOS\Controller\Webhook;

use Company\PayOS\Model\Webhook\WebhookProcessor;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Psr\Log\LoggerInterface;

class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    private HttpRequest $request;

    private JsonFactory $resultJsonFactory;

    private JsonSerializer $jsonSerializer;

    private WebhookProcessor $webhookProcessor;

    private LoggerInterface $logger;

    public function __construct(
        HttpRequest $request,
        JsonFactory $resultJsonFactory,
        JsonSerializer $jsonSerializer,
        WebhookProcessor $webhookProcessor,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->resultJsonFactory = $resultJsonFactory;
        $this->jsonSerializer = $jsonSerializer;
        $this->webhookProcessor = $webhookProcessor;
        $this->logger = $logger;
    }

    /**
     * @return Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();

        // Defensive: trên real HTTP, HttpMethodValidator đã chặn non-POST trước khi vào action.
        if (!$this->request->isPost()) {
            $this->logger->warning('payOS webhook: rejected non-POST request');

            return $this->error($result, 405, 'Method Not Allowed');
        }

        $contentType = (string)$this->request->getHeader('Content-Type');
        if (stripos($contentType, 'application/json') === false) {
            $this->logger->warning('payOS webhook: rejected unsupported Content-Type');

            return $this->error($result, 415, 'Content-Type must be application/json');
        }

        $rawBody = (string)$this->request->getContent();
        if (trim($rawBody) === '') {
            $this->logger->warning('payOS webhook: rejected empty body');

            return $this->error($result, 400, 'Empty request body');
        }

        try {
            $payload = $this->jsonSerializer->unserialize($rawBody);
        } catch (\Throwable $e) {
            $this->logger->warning('payOS webhook: invalid JSON body');

            return $this->error($result, 400, 'Invalid JSON payload');
        }

        if (!is_array($payload) || array_is_list($payload)) {
            $this->logger->warning('payOS webhook: payload is not a JSON object');

            return $this->error($result, 400, 'Payload must be a JSON object');
        }

        try {
            $webhookResult = $this->webhookProcessor->process($payload);
        } catch (\Throwable $e) {
            // Không trả message/stack trace nội bộ ra HTTP.
            $this->logger->error('payOS webhook: unhandled exception', [
                'exception_class' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return $this->error($result, 500, 'Internal processing error');
        }

        [$httpStatus, $message] = $this->mapResult($webhookResult->getCode());

        /* payOS dashboard gửi "test webhook" theo payload mẫu cũ (không có field success).
           Chấp nhận (200) để lưu được webhook URL; mọi kiểm tra chữ ký/nghiệp vụ vẫn chạy,
           và payload test không khớp transaction nào nên không thay đổi dữ liệu. */
        if ($httpStatus === 400 && !array_key_exists('success', $payload)) {
            $message = 'Acknowledged (payOS test payload)';
            $httpStatus = 200;
        }

        $this->logger->info('payOS webhook handled', [
            'result' => $webhookResult->getCode(),
            'http_status' => $httpStatus,
            'order_code' => $webhookResult->getOrderCode(),
            'payment_link_id' => $this->scalarFromPayload($payload, 'paymentLinkId'),
            'reference' => $this->scalarFromPayload($payload, 'reference'),
        ]);

        return $result
            ->setHttpResponseCode($httpStatus)
            ->setData([
                'success' => $webhookResult->isPaidOrAlreadyProcessed(),
                'result' => $webhookResult->getCode(),
                'message' => $message,
            ]);
    }

    /**
     * CSRF không áp dụng cho webhook server-to-server (payOS không có form key/session).
     * Chỉ action này bypass; không tắt CSRF toàn module/website.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @return array{0:int,1:string}
     */
    private function mapResult(string $code): array
    {
        switch ($code) {
            case WebhookResult::PAID:
            case WebhookResult::DUPLICATE:
            case WebhookResult::ORDER_ALREADY_INVOICED:
                return [200, 'Processed'];

            // Kết quả nghiệp vụ cuối cùng: trả 200 để tránh retry vô hạn (retry policy payOS chưa xác minh).
            case WebhookResult::NEEDS_REVIEW:
            case WebhookResult::INVOICE_CONFLICT:
            case WebhookResult::TRANSACTION_AMOUNT_MISMATCH:
            case WebhookResult::ORDER_AMOUNT_MISMATCH:
            case WebhookResult::CURRENCY_MISMATCH:
            case WebhookResult::PAYMENT_LINK_MISMATCH:
            case WebhookResult::TRANSACTION_NOT_FOUND:
            case WebhookResult::TRANSACTION_STATE_NOT_ALLOWED:
            case WebhookResult::ORDER_NOT_FOUND:
            case WebhookResult::ORDER_ID_MISSING:
            case WebhookResult::ORDER_METHOD_MISMATCH:
            case WebhookResult::UNSUPPORTED_STATUS:
                return [200, 'Accepted for reconciliation'];

            case WebhookResult::INVALID_PAYLOAD:
                return [400, 'Invalid payload'];

            case WebhookResult::INVALID_SIGNATURE:
                return [400, 'Invalid signature'];

            case WebhookResult::PROCESSING_ERROR:
            default:
                // Lỗi nội bộ có khả năng tạm thời -> 5xx để payOS có thể retry (nếu có retry).
                return [500, 'Internal processing error'];
        }
    }

    private function error(Json $result, int $status, string $message): Json
    {
        return $result
            ->setHttpResponseCode($status)
            ->setData([
                'success' => false,
                'result' => 'error',
                'message' => $message,
            ]);
    }

    private function scalarFromPayload(array $payload, string $key): ?string
    {
        $data = $payload['data'] ?? null;
        if (!is_array($data) || !isset($data[$key]) || !is_scalar($data[$key])) {
            return null;
        }

        return (string)$data[$key];
    }
}
