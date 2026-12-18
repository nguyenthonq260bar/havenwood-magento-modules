<?php
/**
 * Grid collection cho UI component (admin reconciliation).
 *
 * Item là Document để UI DataProvider đọc được getCustomAttributes().
 * setItems() PHẢI delegate về parent: Magento load() đổ dữ liệu qua setItems().
 */
declare(strict_types=1);

namespace Company\PayOS\Model\ResourceModel\Transaction\Grid;

use Company\PayOS\Model\ResourceModel\Transaction as TransactionResource;
use Company\PayOS\Model\ResourceModel\Transaction\Collection as TransactionCollection;
use Magento\Framework\Api\Search\AggregationInterface;
use Magento\Framework\Api\Search\SearchResultInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\View\Element\UiComponent\DataProvider\Document;
use Psr\Log\LoggerInterface;

class Collection extends TransactionCollection implements SearchResultInterface
{
    private ?AggregationInterface $aggregations = null;

    private ?SearchCriteriaInterface $searchCriteria = null;

    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        EventManagerInterface $eventManager,
        string $mainTable = 'company_payos_transaction',
        string $eventPrefix = 'company_payos_transaction_grid_collection',
        string $eventObject = 'company_payos_transaction_grid_collection',
        string $resourceModel = TransactionResource::class,
        string $model = Document::class,
        $connection = null,
        ?AbstractDb $resource = null
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $connection, $resource);

        $this->_eventPrefix = $eventPrefix;
        $this->_eventObject = $eventObject;
        $this->_init($model, $resourceModel);
        $this->setMainTable($mainTable);
    }

    /**
     * @return AggregationInterface|null
     */
    public function getAggregations()
    {
        return $this->aggregations;
    }

    /**
     * @param AggregationInterface $aggregations
     * @return $this
     */
    public function setAggregations($aggregations)
    {
        $this->aggregations = $aggregations;

        return $this;
    }

    /**
     * @return SearchCriteriaInterface|null
     */
    public function getSearchCriteria()
    {
        return $this->searchCriteria;
    }

    /**
     * @param SearchCriteriaInterface|null $searchCriteria
     * @return $this
     */
    public function setSearchCriteria(?SearchCriteriaInterface $searchCriteria = null)
    {
        $this->searchCriteria = $searchCriteria;

        return $this;
    }

    /**
     * @return int
     */
    public function getTotalCount()
    {
        return (int)$this->getSize();
    }

    /**
     * @param int $totalCount
     * @return $this
     */
    public function setTotalCount($totalCount)
    {
        return $this;
    }

    /**
     * @param array<int, mixed>|null $items
     * @return $this
     */
    public function setItems(?array $items = null)
    {
        parent::setItems($items ?? []);

        return $this;
    }
}
