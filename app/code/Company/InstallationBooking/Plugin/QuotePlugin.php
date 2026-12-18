<?php
/**
 * Drops stale installation data when the installation item leaves the cart.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Plugin;

use Company\InstallationBooking\Model\InstallOptionDetector;
use Company\InstallationBooking\Model\QuoteDataRepository;
use Magento\Quote\Model\Quote;

class QuotePlugin
{
    /**
     * @param InstallOptionDetector $detector
     * @param QuoteDataRepository $quoteDataRepository
     */
    public function __construct(
        private readonly InstallOptionDetector $detector,
        private readonly QuoteDataRepository $quoteDataRepository
    ) {
    }

    /**
     * @param Quote $subject
     * @param Quote $result
     * @param int $itemId
     * @return Quote
     */
    public function afterRemoveItem(Quote $subject, Quote $result, $itemId): Quote
    {
        try {
            if ($result->getId() && !$this->detector->quoteHasInstallItem($result)) {
                $this->quoteDataRepository->deleteForQuote((int)$result->getId());
            }
        } catch (\Throwable $exception) {
            // Không để lỗi dọn dữ liệu ảnh hưởng việc xoá sản phẩm khỏi giỏ.
        }

        return $result;
    }
}
