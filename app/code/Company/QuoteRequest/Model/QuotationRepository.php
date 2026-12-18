<?php
/**
 * Quotation repository.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\ResourceModel\Quotation as QuotationResource;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

class QuotationRepository implements QuotationRepositoryInterface
{
    /**
     * @param QuotationFactory $quotationFactory
     * @param QuotationResource $resource
     */
    public function __construct(
        private readonly QuotationFactory $quotationFactory,
        private readonly QuotationResource $resource
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getById(int $quotationId): Quotation
    {
        $quotation = $this->quotationFactory->create();
        $this->resource->load($quotation, $quotationId);

        if (!$quotation->getId()) {
            throw new NoSuchEntityException(__('Quotation "%1" does not exist.', $quotationId));
        }

        return $quotation;
    }

    /**
     * @inheritdoc
     */
    public function save(Quotation $quotation): Quotation
    {
        try {
            $this->resource->save($quotation);
        } catch (\Throwable $exception) {
            throw new CouldNotSaveException(
                __('Could not save the quotation: %1', $exception->getMessage()),
                $exception
            );
        }

        return $quotation;
    }

    /**
     * @inheritdoc
     */
    public function getListByRequestId(int $requestId): array
    {
        $collection = $this->quotationFactory->create()->getCollection();
        $collection->addFieldToFilter('request_id', $requestId)
            ->setOrder('version', 'DESC');

        return array_values($collection->getItems());
    }

    /**
     * @inheritdoc
     */
    public function getCurrentForRequest(int $requestId): ?Quotation
    {
        $collection = $this->quotationFactory->create()->getCollection();
        $collection->addFieldToFilter('request_id', $requestId)
            ->addFieldToFilter('is_current', 1)
            ->setPageSize(1);

        $quotation = $collection->getFirstItem();

        return $quotation && $quotation->getId() ? $quotation : null;
    }

    /**
     * @inheritdoc
     */
    public function getNextVersion(int $requestId): int
    {
        $collection = $this->quotationFactory->create()->getCollection();
        $collection->addFieldToFilter('request_id', $requestId);
        $collection->getSelect()->reset(\Magento\Framework\DB\Select::COLUMNS)
            ->columns(['max_version' => new \Magento\Framework\DB\Expr('MAX(version)')]);

        $max = (int)$collection->getConnection()->fetchOne($collection->getSelect());

        return $max + 1;
    }
}
