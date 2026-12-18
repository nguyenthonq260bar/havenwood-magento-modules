<?php
/**
 * Apply dimension (max width/depth/height) conditions to the product collection
 * and hide the native decimal layered filters (their labels are formatted with
 * the price currency, which is wrong for centimeters).
 */
declare(strict_types=1);

namespace Company\DimensionFilter\Plugin;

use Magento\Catalog\Model\Layer;
use Magento\Framework\App\RequestInterface;
use Psr\Log\LoggerInterface;

class LayerPlugin
{
    /** attribute_code => request param */
    public const PARAM_MAP = [
        'width_cm' => 'max_width',
        'depth_cm' => 'max_depth',
        'height_cm' => 'max_height',
    ];

    /** @var array<int, bool> */
    private array $applied = [];

    public function __construct(
        private readonly RequestInterface $request,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Add "<= max" conditions before the collection is loaded.
     */
    public function afterGetProductCollection(Layer $subject, $collection)
    {
        $key = spl_object_id($collection);
        if (isset($this->applied[$key])) {
            return $collection;
        }

        foreach (self::PARAM_MAP as $attributeCode => $param) {
            $value = $this->getPositiveNumber($param);
            if ($value === null) {
                continue;
            }
            try {
                // Fulltext (OpenSearch) collection: từ khóa 'from'/'to' được map sang
                // range filter native (width_cm_filter...). DB collection cũng hiểu.
                $collection->addFieldToFilter($attributeCode, ['from' => 0, 'to' => $value]);
            } catch (\Throwable $e) {
                $this->logger->error(
                    'DimensionFilter: cannot apply ' . $attributeCode . ': ' . $e->getMessage()
                );
            }
        }

        $this->applied[$key] = true;

        return $collection;
    }

    private function getPositiveNumber(string $param): ?float
    {
        $raw = $this->request->getParam($param);
        if ($raw === null || $raw === '' || !is_scalar($raw)) {
            return null;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        $value = (float)$raw;

        return $value > 0 ? $value : null;
    }
}
