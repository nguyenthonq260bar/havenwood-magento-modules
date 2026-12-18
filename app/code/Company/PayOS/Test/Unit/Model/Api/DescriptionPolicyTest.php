<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Api;

use Company\PayOS\Model\Api\DescriptionPolicy;
use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DescriptionPolicyTest extends TestCase
{
    #[DataProvider('incrementIdProvider')]
    public function testBuildKeepsTailOfIncrementIdWithinNineCharacters(string $incrementId, string $expected): void
    {
        $policy = new DescriptionPolicy();

        $description = $policy->build($incrementId);

        $this->assertSame($expected, $description);
        $this->assertLessThanOrEqual(DescriptionPolicy::MAX_LENGTH, strlen($description));
        $this->assertStringStartsWith('DH', $description);
    }

    public static function incrementIdProvider(): array
    {
        return [
            'short increment' => ['19', 'DH19'],
            'padded increment' => ['000000019', 'DH0000019'],
            'long increment keeps tail' => ['000123456789', 'DH3456789'],
            'non digit chars are stripped' => ['000000042-X', 'DH0000042'],
        ];
    }

    public function testBankLinkedFlagStillUsesConservativeLimit(): void
    {
        $policy = new DescriptionPolicy();

        // Chưa xác minh giới hạn khi đã liên kết ngân hàng -> vẫn phải là 9 ký tự.
        $description = $policy->build('000123456789', true);

        $this->assertSame('DH3456789', $description);
        $this->assertLessThanOrEqual(9, strlen($description));
        $this->assertSame(
            $policy->build('000123456789', false),
            $description
        );
    }

    public function testMaxLengthIsConfigurableWithoutChangingPolicyLogic(): void
    {
        $policy = new DescriptionPolicy(12);

        $description = $policy->build('000123456789', true);

        $this->assertSame('DH0123456789', $description);
        $this->assertSame(12, $policy->getMaxLength(true));
        $this->assertSame(12, $policy->getMaxLength(false));
    }

    public function testInvalidIncrementIdThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        (new DescriptionPolicy())->build('ABC');
    }

    public function testTooSmallMaxLengthThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        new DescriptionPolicy(2);
    }

    public function testGetMaxLengthDefaultsToConservativeLimit(): void
    {
        $policy = new DescriptionPolicy();

        $this->assertSame(9, $policy->getMaxLength(false));
        $this->assertSame(9, $policy->getMaxLength(true));
        $this->assertSame(DescriptionPolicy::MAX_LENGTH, $policy->getMaxLength());
    }
}
