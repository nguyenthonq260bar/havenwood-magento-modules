<?php
/**
 * Admin users available for assignment.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\User\Model\ResourceModel\User\CollectionFactory;

class AdminUsers implements OptionSourceInterface
{
    /**
     * @param CollectionFactory $userCollectionFactory
     */
    public function __construct(
        private readonly CollectionFactory $userCollectionFactory
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => (string)__('-- Unassigned --')]];
        $collection = $this->userCollectionFactory->create();
        $collection->addFieldToFilter('is_active', 1);

        foreach ($collection as $user) {
            $options[] = [
                'value' => (int)$user->getUserId(),
                'label' => (string)$user->getUserName() . ' (' . (string)$user->getEmail() . ')',
            ];
        }

        return $options;
    }
}
