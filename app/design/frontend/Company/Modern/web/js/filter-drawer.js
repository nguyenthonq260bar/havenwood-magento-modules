define(['jquery'], function ($) {
    'use strict';

    /**
     * Filter drawer cho mobile.
     * - Nút "Filter" mở panel full-screen (.hw-filter-open trên <html>)
     * - Đóng bằng nút × hoặc overlay; mở lại nhiều lần vẫn được (chỉ toggle class)
     */
    return function (config, element) {
        var $block = $(element);

        if ($block.data('hwFilterReady')) {
            return;
        }
        $block.data('hwFilterReady', true);

        var $content = $block.find('.filter-content');
        if (!$content.length) {
            return;
        }

        // Dọn trạng thái off-canvas cũ của Luma (nếu có)
        $('html').removeClass('filter-active nav-open');
        $content.removeAttr('style');

        // Nút mở (mobile)
        var $btn = $('<button type="button" class="hw-filter-btn"><span>Filter</span></button>');
        $block.before($btn);

        // Overlay + header đóng (mobile)
        var $overlay = $('<div class="hw-filter-overlay" aria-hidden="true"></div>');
        var $head = $(
            '<div class="hw-filter-head">' +
                '<strong>Filter</strong>' +
                '<button type="button" class="hw-filter-close" aria-label="Close filters">&times;</button>' +
            '</div>'
        );
        $block.prepend($head);
        $('body').append($overlay);

        // Giữ 1 anchor để trả block về đúng chỗ (drawer phải nằm ở body để không bị
        // stacking context của .page-wrapper/header đè lên)
        var $anchor = $('<span class="hw-filter-anchor" hidden></span>');
        $block.before($anchor);

        function open() {
            $('body').append($block);
            $('html').addClass('hw-filter-open');
        }

        function close() {
            $block.insertAfter($anchor);
            $('html').removeClass('hw-filter-open');
        }

        $btn.on('click', function (e) {
            e.preventDefault();
            open();
        });

        $head.find('.hw-filter-close').on('click', function (e) {
            e.preventDefault();
            close();
        });

        $overlay.on('click', close);

        $(document).on('keyup.hwFilter', function (e) {
            if (e.key === 'Escape') {
                close();
            }
        });
    };
});
