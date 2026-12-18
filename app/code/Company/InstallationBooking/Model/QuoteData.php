<?php
/**
 * Temporary installation data attached to a quote.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Model\ResourceModel\QuoteData as QuoteDataResource;
use Magento\Framework\Model\AbstractModel;

class QuoteData extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteDataResource::class);
    }
}
