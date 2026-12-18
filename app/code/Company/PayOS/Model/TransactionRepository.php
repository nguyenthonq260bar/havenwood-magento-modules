<?php
declare(strict_types=1);

namespace Company\PayOS\Model;

use Company\PayOS\Model\ResourceModel\Transaction as TransactionResource;
use Company\PayOS\Model\ResourceModel\Transaction\CollectionFactory;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\CouldNotSaveException;

class TransactionRepository
{
    private TransactionResource $resource;

    private CollectionFactory $collectionFactory;

    private TransactionFactory $transactionFactory;

    public function __construct(
        TransactionResource $resource,
        CollectionFactory $collectionFactory,
        TransactionFactory $transactionFactory
    ) {
        $this->resource = $resource;
        $this->collectionFactory = $collectionFactory;
        $this->transactionFactory = $transactionFactory;
    }

    /**
     * @throws CouldNotSaveException
     */
    public function save(Transaction $transaction): Transaction
    {
        try {
            $this->resource->save($transaction);
        } catch (\Throwable $e) {
            throw new CouldNotSaveException(
                new \Magento\Framework\Phrase('Could not save payOS transaction: %1', [$e->getMessage()]),
                $e
            );
        }

        return $transaction;
    }

    public function getById(int $transactionId): ?Transaction
    {
        if ($transactionId < 1) {
            return null;
        }

        $transaction = $this->transactionFactory->create();
        $this->resource->load($transaction, $transactionId);

        return $transaction->getId() ? $transaction : null;
    }

    public function getByOrderCode(int $orderCode): ?Transaction
    {
        return $this->getFirstBy('order_code', $orderCode);
    }

    /**
     * Lookup + row lock (SELECT ... FOR UPDATE) — phải gọi trong DB transaction.
     */
    public function getByOrderCodeForUpdate(int $orderCode): ?Transaction
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getMainTable())
            ->where('order_code = ?', $orderCode)
            ->limit(1)
            ->forUpdate(true);

        $row = $connection->fetchRow($select);
        if (!$row) {
            return null;
        }

        return $this->transactionFactory->create()->setData($row);
    }

    public function getByPaymentLinkId(string $paymentLinkId): ?Transaction
    {
        if ($paymentLinkId === '') {
            return null;
        }

        return $this->getFirstBy('payment_link_id', $paymentLinkId);
    }

    public function getLatestByOrderId(int $orderId): ?Transaction
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('order_id', $orderId)
            ->setOrder('transaction_id', 'DESC')
            ->setPageSize(1);

        $item = $collection->getFirstItem();

        return $item && $item->getId() ? $item : null;
    }

    /**
     * Cập nhật CHỈ các trường reconciliation, có guard trạng thái để không
     * ghi đè kết quả webhook (PAID/CANCELLED) đã lưu bởi process khác.
     *
     * @param int $transactionId
     * @param string|null $lastResult null = giữ nguyên last_result
     * @param bool $incrementAttempts
     * @return int số dòng cập nhật (0 nếu transaction đã PAID/CANCELLED)
     */
    public function updateReconciliationFields(
        int $transactionId,
        ?string $lastResult,
        bool $incrementAttempts
    ): int {
        $connection = $this->resource->getConnection();

        $data = ['last_result_at' => gmdate('Y-m-d H:i:s')];
        if ($lastResult !== null) {
            $data['last_result'] = $lastResult;
        }
        if ($incrementAttempts) {
            $data['reconcile_attempts'] = new Expression('reconcile_attempts + 1');
        }

        $where = implode(' AND ', [
            $connection->quoteInto('transaction_id = ?', $transactionId),
            'status IN (\'PENDING\', \'PROCESSING\')',
        ]);

        return (int)$connection->update($this->resource->getMainTable(), $data, $where);
    }

    /**
     * Transactions còn PENDING/PROCESSING đủ điều kiện đối soát qua API.
     *
     * @param int $limit
     * @param int $minAgeMinutes
     * @return Transaction[]
     */
    public function getPendingForReconciliation(int $limit, int $minAgeMinutes): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('status', ['in' => [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING]])
            ->addFieldToFilter('payment_link_id', ['notnull' => true])
            ->addFieldToFilter('created_at', ['lteq' => gmdate('Y-m-d H:i:s', time() - max(0, $minAgeMinutes) * 60)])
            ->setOrder('transaction_id', 'ASC')
            ->setPageSize($limit);

        return array_values($collection->getItems());
    }

    public function getMaxAttemptForOrder(int $orderId): int
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('order_id', $orderId)
            ->setOrder('attempt', 'DESC')
            ->setPageSize(1);

        $item = $collection->getFirstItem();

        return $item && $item->getId() ? (int)$item->getAttempt() : 0;
    }

    private function getFirstBy(string $field, mixed $value): ?Transaction
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter($field, $value)->setPageSize(1);

        $item = $collection->getFirstItem();

        return $item && $item->getId() ? $item : null;
    }
}
