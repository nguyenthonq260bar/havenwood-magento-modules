<?php
declare(strict_types=1);

namespace Company\PayOS\Model\ResourceModel\Transaction;

use Company\PayOS\Model\ResourceModel\Transaction as TransactionResource;
use Company\PayOS\Model\Transaction as TransactionModel;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(TransactionModel::class, TransactionResource::class);
    }
}
