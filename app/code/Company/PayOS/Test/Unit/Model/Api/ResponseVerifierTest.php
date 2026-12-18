<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Api;

use Company\PayOS\Model\Api\ResponseVerifier;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ResponseVerifierTest extends TestCase
{
    private const KEY = 'checksum-key';

    private function verifier(bool $hasKey = true, string $dataString = 'data-string'): ResponseVerifier
    {
        $signature = $this->createMock(Signature::class);
        $signature->method('hasChecksumKey')->willReturn($hasKey);
        $signature->method('buildWebhookDataString')->willReturn($dataString);

        $config = $this->createMock(Config::class);
        $config->method('getChecksumKey')->willReturn(self::KEY);

        return new ResponseVerifier($signature, $config);
    }

    public function testValidSignatureIsAccepted(): void
    {
        $signature = hash_hmac('sha256', 'data-string', self::KEY);

        $this->assertTrue($this->verifier()->verify([
            'data' => ['orderCode' => 1],
            'signature' => $signature,
        ]));
    }

    public function testMissingChecksumKeyIsRejected(): void
    {
        $signature = hash_hmac('sha256', 'data-string', self::KEY);

        $this->assertFalse($this->verifier(false)->verify([
            'data' => ['orderCode' => 1],
            'signature' => $signature,
        ]));
    }

    public function testInvalidSignatureIsRejected(): void
    {
        $this->assertFalse($this->verifier()->verify([
            'data' => ['orderCode' => 1],
            'signature' => str_repeat('0', 64),
        ]));
    }

    public function testMissingDataIsRejected(): void
    {
        $this->assertFalse($this->verifier()->verify(['signature' => 'x']));
    }

    public function testMissingSignatureIsRejected(): void
    {
        $this->assertFalse($this->verifier()->verify(['data' => ['orderCode' => 1]]));
    }
}
