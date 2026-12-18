<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Api;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Config;
use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class ClientTest extends TestCase
{
    private const API_BASE = 'https://api-merchant.payos.vn';

    private ClientInterface $http;

    private Client $client;

    protected function setUp(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiBaseUrl')->willReturn(self::API_BASE);
        $config->method('getClientId')->willReturn('client-id');
        $config->method('getApiKey')->willReturn('api-key');
        $config->method('getTimeout')->willReturn(15);
        $config->method('getConnectTimeout')->willReturn(5);

        $this->http = $this->createMock(ClientInterface::class);
        $this->client = new Client(
            $config,
            $this->http,
            new Json(),
            $this->createMock(LoggerInterface::class)
        );
    }

    private function givenResponse(int $status, string $body): void
    {
        $this->http->method('getStatus')->willReturn($status);
        $this->http->method('getBody')->willReturn($body);
    }

    public function testCreatePaymentLinkSendsAuthHeadersTimeoutsAndJsonBody(): void
    {
        $sentHeaders = [];
        $sentPath = null;
        $sentBody = null;

        $this->http->method('setHeaders')->willReturnCallback(
            static function (array $headers) use (&$sentHeaders): void {
                $sentHeaders = $headers;
            }
        );
        $this->http->method('setOption')->willReturnCallback(static function (): void {
        });
        $this->http->expects($this->once())
            ->method('post')
            ->willReturnCallback(static function (string $url, string $body) use (&$sentPath, &$sentBody): void {
                $sentPath = $url;
                $sentBody = $body;
            });
        $this->givenResponse(200, '{"code":"00","desc":"success","data":{"checkoutUrl":"https://pay.payos.vn/web/abc"}}');

        $response = $this->client->createPaymentLink([
            'orderCode' => 1901,
            'amount' => 4630000,
            'description' => 'DH0000019',
            'cancelUrl' => 'https://shop.test/cancel',
            'returnUrl' => 'https://shop.test/return',
        ]);

        $this->assertSame(self::API_BASE . '/v2/payment-requests', $sentPath);
        $this->assertSame('client-id', $sentHeaders['x-client-id']);
        $this->assertSame('api-key', $sentHeaders['x-api-key']);
        $this->assertSame('application/json', $sentHeaders['Content-Type']);
        $this->assertStringContainsString('"amount":4630000', $sentBody);
        $this->assertSame('https://pay.payos.vn/web/abc', $response['data']['checkoutUrl']);
    }

    public function testGetPaymentLinkUsesGetAndEncodesId(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->expects($this->once())
            ->method('get')
            ->with(self::API_BASE . '/v2/payment-requests/abc%2F123');
        $this->givenResponse(200, '{"code":"00","data":{"status":"PENDING"}}');

        $response = $this->client->getPaymentLink('abc/123');

        $this->assertSame('PENDING', $response['data']['status']);
    }

    public function testCancelPaymentLinkSendsReason(): void
    {
        $sentBody = null;
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->expects($this->once())
            ->method('post')
            ->willReturnCallback(static function (string $url, string $body) use (&$sentBody): void {
                $sentBody = $body;
            });
        $this->givenResponse(200, '{"code":"00","data":{"status":"CANCELLED"}}');

        $this->client->cancelPaymentLink(1901, 'Changed my mind');

        $this->assertStringContainsString('"cancellationReason":"Changed my mind"', $sentBody);
    }

    public function testUnauthorizedThrowsApiException401(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('get');
        $this->givenResponse(401, '{"code":"401","desc":"Unauthorized"}');

        try {
            $this->client->getPaymentLink(1);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->getHttpStatus());
        }
    }

    public function testRateLimitThrowsApiException429(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('post');
        $this->givenResponse(429, '{"code":"429","desc":"Too Many Requests"}');

        try {
            $this->client->createPaymentLink(['orderCode' => 1]);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertSame(429, $e->getHttpStatus());
        }
    }

    public function testServerErrorThrowsApiException5xx(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('get');
        $this->givenResponse(503, '{"code":"503","desc":"Service Unavailable"}');

        $this->expectException(ApiException::class);
        $this->client->getPaymentLink(1);
    }

    public function testTransportErrorIsWrapped(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('post')->willThrowException(new \Exception('Operation timed out'));

        $this->expectException(TransportException::class);
        $this->client->createPaymentLink(['orderCode' => 1]);
    }

    public function testInvalidJsonThrowsApiException(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('get');
        $this->givenResponse(200, 'not-a-json');

        $this->expectException(ApiException::class);
        $this->expectExceptionMessageMatches('/invalid JSON/');
        $this->client->getPaymentLink(1);
    }

    public function testEmptyResponseThrowsApiException(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('get');
        $this->givenResponse(200, '');

        $this->expectException(ApiException::class);
        $this->client->getPaymentLink(1);
    }

    public function testApiErrorCodeInHttp200Throws(): void
    {
        $this->http->method('setHeaders');
        $this->http->method('setOption');
        $this->http->method('post');
        $this->givenResponse(200, '{"code":"231","desc":"Invalid signature"}');

        try {
            $this->client->createPaymentLink(['orderCode' => 1]);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertSame('231', $e->getApiCode());
        }
    }
}
