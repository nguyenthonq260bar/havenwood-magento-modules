<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model;

use Company\PayOS\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;


#[AllowMockObjectsWithoutExpectations]
class ConfigTest extends TestCase
{
    private function createConfig(array $values, ?EncryptorInterface $encryptor = null): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path): mixed => $values[$path] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn(string $path): bool => (bool)($values[$path] ?? false)
        );

        return new Config($scopeConfig, $encryptor ?? $this->createMock(EncryptorInterface::class));
    }

    public function testEncryptedValueIsDecrypted(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->once())
            ->method('decrypt')
            ->with('0:3:encrypted')
            ->willReturn('plain-secret');

        $config = $this->createConfig([Config::XML_PATH_API_KEY => '0:3:encrypted'], $encryptor);

        $this->assertSame('plain-secret', $config->getApiKey());
    }

    public function testPlainValueIsReturnedAsIs(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('decrypt');

        $config = $this->createConfig([Config::XML_PATH_CHECKSUM_KEY => 'plain-key'], $encryptor);

        $this->assertSame('plain-key', $config->getChecksumKey());
    }

    public function testEmptyValueIsReturnedAsEmpty(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('decrypt');

        $this->assertSame('', $this->createConfig([], $encryptor)->getClientId());
    }

    public function testDefaultsForApiBaseUrlAndTimeouts(): void
    {
        $config = $this->createConfig([]);

        $this->assertSame('https://api-merchant.payos.vn', $config->getApiBaseUrl());
        $this->assertSame(15, $config->getTimeout());
        $this->assertSame(5, $config->getConnectTimeout());
    }

    public function testConfiguredApiUrlIsTrimmed(): void
    {
        $config = $this->createConfig([Config::XML_PATH_API_URL => 'https://proxy.test/payos/']);

        $this->assertSame('https://proxy.test/payos', $config->getApiBaseUrl());
    }

    public function testIsConfiguredRequiresAllThreeCredentials(): void
    {
        $all = [
            Config::XML_PATH_CLIENT_ID => 'client',
            Config::XML_PATH_API_KEY => '0:3:encrypted-api-key',
            Config::XML_PATH_CHECKSUM_KEY => 'checksum',
        ];

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturn('api-key');

        $this->assertTrue($this->createConfig($all, $encryptor)->isConfigured());

        foreach ([Config::XML_PATH_CLIENT_ID, Config::XML_PATH_API_KEY, Config::XML_PATH_CHECKSUM_KEY] as $missing) {
            $values = $all;
            $values[$missing] = '';
            $this->assertFalse(
                $this->createConfig($values, $encryptor)->isConfigured(),
                'Missing ' . $missing . ' must be treated as not configured'
            );
        }

        $this->assertFalse($this->createConfig([], $encryptor)->isConfigured());
    }

    public function testIsActive(): void
    {
        $this->assertTrue($this->createConfig([Config::XML_PATH_ACTIVE => '1'])->isActive());
        $this->assertFalse($this->createConfig([Config::XML_PATH_ACTIVE => '0'])->isActive());
    }
}
