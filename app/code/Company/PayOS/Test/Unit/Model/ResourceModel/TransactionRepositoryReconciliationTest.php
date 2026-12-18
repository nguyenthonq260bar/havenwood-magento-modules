<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\ResourceModel;

use Company\PayOS\Model\ResourceModel\Transaction as TransactionResource;
use Company\PayOS\Model\ResourceModel\Transaction\CollectionFactory;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class TransactionRepositoryReconciliationTest extends TestCase
{
    private function repository(AdapterInterface &$connection): TransactionRepository
    {
        $resource = $this->createMock(TransactionResource::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getMainTable')->willReturn('company_payos_transaction');

        return new TransactionRepository(
            $resource,
            $this->createMock(CollectionFactory::class),
            $this->createMock(TransactionFactory::class)
        );
    }

    public function testUpdateIsGuardedByPendingOrProcessingStatus(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('quoteInto')->willReturn('transaction_id = 7');
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'company_payos_transaction',
                $this->callback(static function (array $data): bool {
                    return ($data['last_result'] ?? null) === 'reconcile_timeout'
                        && ($data['reconcile_attempts'] ?? null) instanceof Expression
                        && isset($data['last_result_at']);
                }),
                $this->stringContains("status IN ('PENDING', 'PROCESSING')")
            )
            ->willReturn(1);

        $updated = $this->repository($connection)
            ->updateReconciliationFields(7, 'reconcile_timeout', true);

        $this->assertSame(1, $updated);
    }

    public function testNullResultKeepsLastResultUntouched(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('quoteInto')->willReturn('transaction_id = 7');
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'company_payos_transaction',
                $this->callback(static fn(array $data): bool => !array_key_exists('last_result', $data)),
                $this->anything()
            )
            ->willReturn(0);

        $this->assertSame(0, $this->repository($connection)->updateReconciliationFields(7, null, false));
    }
}
