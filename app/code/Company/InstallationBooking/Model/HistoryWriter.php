<?php
/**
 * Writes installation booking history entries.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Model\ResourceModel\History as HistoryResource;

class HistoryWriter
{
    /**
     * @param HistoryFactory $historyFactory
     * @param HistoryResource $resource
     */
    public function __construct(
        private readonly HistoryFactory $historyFactory,
        private readonly HistoryResource $resource
    ) {
    }

    /**
     * @param int $bookingId
     * @param string $action
     * @param string|null $oldValue
     * @param string|null $newValue
     * @param string|null $reason
     * @param int|null $adminUserId
     * @return void
     */
    public function log(
        int $bookingId,
        string $action,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $reason = null,
        ?int $adminUserId = null
    ): void {
        $history = $this->historyFactory->create();
        $history->setData([
            'booking_id' => $bookingId,
            'action' => $action,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'reason' => $reason,
            'admin_user_id' => $adminUserId,
        ]);
        $this->resource->save($history);
    }
}
