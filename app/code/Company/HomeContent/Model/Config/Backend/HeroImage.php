<?php
declare(strict_types=1);

namespace Company\HomeContent\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Image;

/**
 * Hero image của Homepage: cho phép thêm WebP (backend mặc định chỉ jpg/jpeg/gif/png).
 */
class HeroImage extends Image
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['jpg', 'jpeg', 'gif', 'png', 'webp'];
    }
}
