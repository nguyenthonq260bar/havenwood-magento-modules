<?php
/**
 * Trang return hiển thị trạng thái động theo transaction trong DB; không được
 * để FPC cache (nếu cache, khách sẽ thấy "chưa thanh toán" mãi sau khi webhook PAID).
 *
 * Plugin chạy SAU Magento\PageCache\Model\Layout\LayoutPlugin::afterGenerateElements
 * để ghi đè Cache-Control public bằng no-store cho riêng layout payos_checkout_return.
 */
declare(strict_types=1);

namespace Company\PayOS\Plugin\PageCache;

use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Layout;
use Magento\PageCache\Model\Layout\LayoutPlugin;

class DisableCachePlugin
{
    private ResponseInterface $response;

    public function __construct(ResponseInterface $response)
    {
        $this->response = $response;
    }

    /**
     * @param null $result
     * @return null
     */
    public function afterAfterGenerateElements(LayoutPlugin $subject, $result, Layout $layout)
    {
        $handles = $layout->getUpdate()->getHandles();
        if (in_array('payos_checkout_return', $handles, true)) {
            $this->response->setHeader(
                'Cache-Control',
                'no-store, no-cache, must-revalidate, max-age=0',
                true
            );
        }

        return $result;
    }
}
