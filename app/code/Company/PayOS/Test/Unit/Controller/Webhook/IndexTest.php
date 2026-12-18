<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Controller\Webhook;

use Company\PayOS\Controller\Webhook\Index as WebhookController;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class IndexTest extends TestCase
{
    private const VALID_PAYLOAD = [
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'signature' => 'sig',
        'data' => [
            'orderCode' => 1901,
            'amount' => 4630000,
            'currency' => 'VND',
            'paymentLinkId' => 'link-1',
            'reference' => 'TF-1',
            'code' => '00',
            'desc' => 'Success',
        ],
    ];

    private HttpRequest $request;

    private WebhookProcessor $processor;

    private LoggerInterface $logger;

    private JsonFactory $jsonFactory;

    private array $response = ['status' => null, 'data' => null];

    protected function setUp(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(true);
        $this->request->method('getHeader')->with('Content-Type')->willReturn('application/json');
        $this->request->method('getContent')->willReturn(json_encode(self::VALID_PAYLOAD));

        $this->processor = $this->createMock(WebhookProcessor::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $json = $this->createMock(Json::class);
        $this->response = ['status' => null, 'data' => null];
        $json->method('setHttpResponseCode')->willReturnCallback(function (int $status) use ($json): Json {
            $this->response['status'] = $status;
            return $json;
        });
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->response['data'] = $data;
            return $json;
        });

        $this->jsonFactory = $this->createMock(JsonFactory::class);
        $this->jsonFactory->method('create')->willReturn($json);
    }

    private function controller(): WebhookController
    {
        return new WebhookController(
            $this->request,
            $this->jsonFactory,
            new JsonSerializer(),
            $this->processor,
            $this->logger
        );
    }

    public function testValidPostJsonIsPassedToProcessor(): void
    {
        $result = new WebhookResult(WebhookResult::PAID, 'ok', 1901, 22);
        $this->processor->expects($this->once())
            ->method('process')
            ->with(self::VALID_PAYLOAD)
            ->willReturn($result);

        $this->controller()->execute();

        $this->assertSame(200, $this->response['status']);
        $this->assertTrue($this->response['data']['success']);
        $this->assertSame(WebhookResult::PAID, $this->response['data']['result']);
    }

    public function testInvalidJsonReturns400(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(true);
        $this->request->method('getHeader')->willReturn('application/json');
        $this->request->method('getContent')->willReturn('{not-json');

        $this->processor->expects($this->never())->method('process');

        $this->controller()->execute();

        $this->assertSame(400, $this->response['status']);
        $this->assertFalse($this->response['data']['success']);
    }

    public function testEmptyBodyReturns400(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(true);
        $this->request->method('getHeader')->willReturn('application/json');
        $this->request->method('getContent')->willReturn("  \n ");

        $this->processor->expects($this->never())->method('process');

        $this->controller()->execute();

        $this->assertSame(400, $this->response['status']);
    }

    #[DataProvider('nonObjectPayloadProvider')]
    public function testPayloadMustBeJsonObject(string $body): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(true);
        $this->request->method('getHeader')->willReturn('application/json');
        $this->request->method('getContent')->willReturn($body);

        $this->processor->expects($this->never())->method('process');

        $this->controller()->execute();

        $this->assertSame(400, $this->response['status']);
    }

    public static function nonObjectPayloadProvider(): array
    {
        return [
            'json array' => ['[1,2,3]'],
            'json string' => ['"just a string"'],
            'json null' => ['null'],
            'json number' => ['123'],
        ];
    }

    public function testNonPostRequestReturns405(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(false);

        $this->processor->expects($this->never())->method('process');

        $this->controller()->execute();

        $this->assertSame(405, $this->response['status']);
    }

    public function testUnsupportedContentTypeReturns415(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('isPost')->willReturn(true);
        $this->request->method('getHeader')->with('Content-Type')->willReturn('text/plain');
        $this->request->method('getContent')->willReturn(json_encode(self::VALID_PAYLOAD));

        $this->processor->expects($this->never())->method('process');

        $this->controller()->execute();

        $this->assertSame(415, $this->response['status']);
    }

    #[DataProvider('resultMappingProvider')]
    public function testWebhookResultIsMappedToHttpStatus(string $resultCode, int $expectedStatus, bool $expectedSuccess): void
    {
        $this->processor->method('process')
            ->willReturn(new WebhookResult($resultCode, 'message', 1901));

        $this->controller()->execute();

        $this->assertSame($expectedStatus, $this->response['status']);
        $this->assertSame($expectedSuccess, $this->response['data']['success']);
        $this->assertSame($resultCode, $this->response['data']['result']);
    }

    public static function resultMappingProvider(): array
    {
        return [
            'paid' => [WebhookResult::PAID, 200, true],
            'duplicate' => [WebhookResult::DUPLICATE, 200, true],
            'already invoiced' => [WebhookResult::ORDER_ALREADY_INVOICED, 200, true],
            'needs review' => [WebhookResult::NEEDS_REVIEW, 200, false],
            'invoice conflict' => [WebhookResult::INVOICE_CONFLICT, 200, false],
            'amount mismatch' => [WebhookResult::ORDER_AMOUNT_MISMATCH, 200, false],
            'unsupported status' => [WebhookResult::UNSUPPORTED_STATUS, 200, false],
            'transaction not found' => [WebhookResult::TRANSACTION_NOT_FOUND, 200, false],
            'invalid payload' => [WebhookResult::INVALID_PAYLOAD, 400, false],
            'invalid signature' => [WebhookResult::INVALID_SIGNATURE, 400, false],
            'processing error' => [WebhookResult::PROCESSING_ERROR, 500, false],
        ];
    }

    public function testProcessorExceptionReturns500WithoutLeakingDetails(): void
    {
        $this->processor->method('process')
            ->willThrowException(new \RuntimeException('SQLSTATE secret internal detail'));

        $this->logger->expects($this->once())->method('error');

        $this->controller()->execute();

        $this->assertSame(500, $this->response['status']);
        $this->assertFalse($this->response['data']['success']);

        $encoded = (string)json_encode($this->response['data']);
        $this->assertStringNotContainsString('SQLSTATE', $encoded);
        $this->assertStringNotContainsString('secret internal detail', $encoded);
        $this->assertStringNotContainsString('api_key', $encoded);
        $this->assertStringNotContainsString('checksum', $encoded);
    }

    public function testCsrfBypassAndNoAuthDependency(): void
    {
        $controller = $this->controller();

        $this->assertInstanceOf(CsrfAwareActionInterface::class, $controller);
        $this->assertTrue($controller->validateForCsrf($this->request));
        $this->assertNull($controller->createCsrfValidationException($this->request));

        $constructor = (new \ReflectionClass(WebhookController::class))->getConstructor();
        foreach ($constructor->getParameters() as $parameter) {
            $type = (string)$parameter->getType();
            $this->assertStringNotContainsString('Customer', $type);
            $this->assertStringNotContainsString('Session', $type);
            $this->assertStringNotContainsString('Authorization', $type);
        }
    }

    public function testCsrfBypassIsOnlyDeclaredByWebhookController(): void
    {
        $controllerDir = dirname(__DIR__, 4) . '/Controller';
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($controllerDir));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = (string)file_get_contents($file->getPathname());
                if (str_contains($content, 'CsrfAwareActionInterface')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        $this->assertCount(1, $files, 'Only the webhook controller should implement CsrfAwareActionInterface');
        $this->assertStringEndsWith('Controller/Webhook/Index.php', $files[0]);
    }

    public function testSuccessResponseDoesNotEchoRequestPayload(): void
    {
        $this->processor->method('process')->willReturn(new WebhookResult(WebhookResult::PAID, 'ok', 1901));

        $this->controller()->execute();

        $encoded = (string)json_encode($this->response['data']);
        $this->assertStringNotContainsString('signature', $encoded);
        $this->assertStringNotContainsString('accountNumber', $encoded);
    }
}
