<?php
/**
 * Quote request admin grid collection.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\ResourceModel\QuoteRequest\Grid;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequest as RequestResource;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequest\Collection as RequestCollection;
use Magento\Framework\Api\Search\AggregationInterface;
use Magento\Framework\Api\Search\SearchResultInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\View\Element\UiComponent\DataProvider\Document;
use Psr\Log\LoggerInterface;

class Collection extends RequestCollection implements SearchResultInterface
{
    private ?AggregationInterface $aggregations = null;

    private ?SearchCriteriaInterface $searchCriteria = null;

    /**
     * @param EntityFactoryInterface $entityFactory
     * @param LoggerInterface $logger
     * @param FetchStrategyInterface $fetchStrategy
     * @param EventManagerInterface $eventManager
     * @param string $mainTable
     * @param string $eventPrefix
     * @param string $eventObject
     * @param string $resourceModel
     * @param string $model
     * @param mixed $connection
     * @param AbstractDb|null $resource
     */
    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        EventManagerInterface $eventManager,
        string $mainTable = 'company_quote_request',
        string $eventPrefix = 'company_quote_request_grid_collection',
        string $eventObject = 'quote_request_grid_collection',
        string $resourceModel = RequestResource::class,
        string $model = Document::class,
        $connection = null,
        ?AbstractDb $resource = null
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $connection, $resource);
        $this->_eventPrefix = $eventPrefix;
        $this->_eventObject = $eventObject;
        $this->_init($model, $resourceModel);
        $this->setMainTable($mainTable);

        $connection = $this->getConnection();
        $this->getSelect()->joinLeft(
            ['assign' => $connection->getTableName('company_quote_request_assignment')],
            'assign.request_id = main_table.request_id',
            ['assigned_admin_name' => 'assign.admin_user_name']
        );
        $this->getSelect()->joinLeft(
            ['quo' => $connection->getTableName('company_quote_request_quotation')],
            'quo.request_id = main_table.request_id AND quo.is_current = 1',
            ['current_quotation_version' => 'quo.version', 'current_quotation_number' => 'quo.quotation_number']
        );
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
        return $this->getSize();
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
     * @param array|null $items
     * @return $this
     */
    public function setItems(?array $items = null)
    {
        return $this;
    }
}
