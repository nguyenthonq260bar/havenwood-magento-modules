define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var $nav = $(element),
            $toggle = $nav.find('.hw-nav__toggle'),
            desktop = window.matchMedia('(min-width: 1025px)');

        function sync() {
            var open = !desktop.matches && $toggle.prop('checked');
            $('body').toggleClass('hw-nav-open', open);
            $toggle.attr('aria-expanded', open ? 'true' : 'false');
        }

        $toggle.on('change', sync);

        $(document).on('keyup.hwNavDrawer', function (event) {
            if (event.keyCode === 27 && $toggle.prop('checked')) {
                $toggle.prop('checked', false).trigger('change');
            }
        });

        desktop.addEventListener('change', function () {
            if (desktop.matches) {
                $toggle.prop('checked', false);
                sync();
            }
        });

        sync();
    };
});
