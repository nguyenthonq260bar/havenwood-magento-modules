<?php
/**
 * Presentation-only block: cung cấp URL/giá trị cho form.
 * Toàn bộ logic lọc nằm ở Company\DimensionFilter\Plugin\LayerPlugin.
 */
declare(strict_types=1);

namespace Company\DimensionFilter\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Template;

class DimensionFilter extends Template
{
    public const PARAMS = ['max_width', 'max_depth', 'max_height'];

    /**
     * URL của category hiện tại, bỏ query string (tránh giữ lại max_* cũ).
     */
    /**
     * Block phụ thuộc request param -> không cache HTML.
     */
    public function getCacheLifetime(): ?int
    {
        return null;
    }

    public function getFormAction(): string
    {
        $url = (string)$this->getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true]);

        return explode('?', $url, 2)[0];
    }

    /**
     * Query params khác cần giữ lại (layered navigation native, sort, ...).
     * Bỏ 3 param của module và param phân trang.
     *
     * @return array<string, mixed>
     */
    public function getPreservedParams(): array
    {
        $request = $this->getRequest();
        // getQuery() chỉ lấy query string thật (không kèm route param như id/cat)
        $params = $request instanceof \Magento\Framework\App\Request\Http
            ? $request->getQuery()->toArray()
            : ($request->getParams() ?: []);
        foreach (self::PARAMS as $param) {
            unset($params[$param]);
        }
        unset($params['p']);

        return $params;
    }

    public function getValue(string $param): string
    {
        $value = $this->getRequest()->getParam($param);

        return is_scalar($value) ? (string)$value : '';
    }

    public function isActive(): bool
    {
        foreach (self::PARAMS as $param) {
            if ($this->getValue($param) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * URL xoá toàn bộ điều kiện kích thước, giữ filter native.
     */
    public function getClearUrl(): string
    {
        $params = $this->getPreservedParams();
        $url = $this->getFormAction();

        return $params ? $url . '?' . http_build_query($params) : $url;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRequestParams(): array
    {
        return $this->getRequest()->getParams() ?: [];
    }
}
