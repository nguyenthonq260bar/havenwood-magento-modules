<?php
declare(strict_types=1);

namespace Company\PayOS\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Transaction extends AbstractDb
{
    public const TABLE_NAME = 'company_payos_transaction';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(self::TABLE_NAME, 'transaction_id');
    }
}
