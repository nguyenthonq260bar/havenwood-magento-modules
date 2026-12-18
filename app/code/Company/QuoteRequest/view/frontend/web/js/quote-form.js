define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var $root = $(element),
            $form = $root.find('[data-role=qr-form]'),
            $items = $root.find('[data-role=qr-items]'),
            template = $('#qr-item-template').html() || '',
            counter = 0;

        function addRow() {
            $items.append(template);

            if (config.preselect) {
                var $row = $items.children('[data-role=qr-item]').last();
                $row.find('[data-field=product_id]').val(String(config.preselect));
            }

            counter++;
        }

        $root.on('click', '[data-role=qr-add]', function (event) {
            event.preventDefault();
            addRow();
        });

        $root.on('click', '[data-role=qr-remove]', function (event) {
            event.preventDefault();
            if ($items.children('[data-role=qr-item]').length > 1) {
                $(this).closest('[data-role=qr-item]').remove();
            }
        });

        $form.on('submit', function () {
            var rows = [];

            $items.children('[data-role=qr-item]').each(function () {
                var $row = $(this),
                    field = function (name) {
                        return $.trim(String($row.find('[data-field=' + name + ']').val() || ''));
                    },
                    $select = $row.find('[data-field=product_id]'),
                    $option = $select.find('option:selected');

                rows.push({
                    product_id: field('product_id'),
                    product_name: $option.data('name') || '',
                    custom_name: field('custom_name'),
                    description: field('description'),
                    width: field('width'),
                    depth: field('depth'),
                    height: field('height'),
                    dimension_unit: field('dimension_unit') || 'cm',
                    material: field('material'),
                    color: field('color'),
                    qty: field('qty') || '1'
                });
            });

            $form.find('input[name=items_json]').val(JSON.stringify(rows));
        });

        addRow();
    };
});
