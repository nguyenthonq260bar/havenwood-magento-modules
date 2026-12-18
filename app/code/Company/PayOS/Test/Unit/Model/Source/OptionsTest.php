<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Source;

use Company\PayOS\Model\Source\LastResult;
use Company\PayOS\Model\Source\Status;
use Company\PayOS\Model\Webhook\WebhookResult;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class OptionsTest extends TestCase
{
    public function testStatusOptions(): void
    {
        $values = array_column((new Status())->toOptionArray(), 'value');

        $this->assertSame(['PENDING', 'PROCESSING', 'PAID', 'CANCELLED', 'FAILED'], $values);
    }

    public function testLastResultOptionsCoverReconciliationCodes(): void
    {
        $values = array_column((new LastResult())->toOptionArray(), 'value');

        foreach ([
            WebhookResult::PAID,
            WebhookResult::DUPLICATE,
            WebhookResult::NEEDS_REVIEW,
            WebhookResult::INVOICE_CONFLICT,
            WebhookResult::ORDER_AMOUNT_MISMATCH,
            WebhookResult::PROCESSING_ERROR,
            \Company\PayOS\Model\Checkout\PaymentLinkManager::LAST_LINK_CREATED,
            \Company\PayOS\Model\Checkout\PaymentLinkManager::LAST_TIMEOUT,
        ] as $code) {
            $this->assertContains($code, $values);
        }
    }
}
