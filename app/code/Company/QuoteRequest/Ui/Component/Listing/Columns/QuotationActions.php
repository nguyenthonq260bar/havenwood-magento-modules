<?php
/**
 * Quotation grid row actions.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Ui\Component\Listing\Columns;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

class QuotationActions extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param array<string, mixed> $components
     * @param array<string, mixed> $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @param array<string, mixed> $dataSource
     * @return array<string, mixed>
     */
    public function prepareDataSource(array $dataSource)
    {
        if (isset($dataSource['data']['items'])) {
            $name = $this->getData('name');
            foreach ($dataSource['data']['items'] as &$item) {
                if (!isset($item['quotation_id'])) {
                    continue;
                }

                $item[$name]['view'] = [
                    'href' => $this->urlBuilder->getUrl(
                        'quoterequest/quotation/view',
                        ['quotation_id' => (int)$item['quotation_id']]
                    ),
                    'label' => __('View'),
                ];
                $item[$name]['print'] = [
                    'href' => $this->urlBuilder->getUrl(
                        'quoterequest/quotation/print',
                        ['quotation_id' => (int)$item['quotation_id']]
                    ),
                    'label' => __('Print'),
                    'target' => '_blank',
                ];
            }
            unset($item);
        }

        return $dataSource;
    }
}
