define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var $root = $(element),
            $form = $root.find('#qr-quotation-form'),
            $body = $root.find('#qr-quotation-items tbody'),
            template = $('#qr-quotation-item-template').html() || '';

        function addRow(data) {
            var $row = $(template);

            if (data) {
                $row.find('[data-field=name]').val(data.name || '');
                $row.find('[data-field=sku]').val(data.sku || '');
                $row.find('[data-field=qty]').val(data.qty || 1);
                $row.find('[data-field=unit_price]').val(data.unit_price || 0);
                $row.find('[data-field=discount_amount]').val(data.discount_amount || 0);
                $row.find('[data-field=tax_rate]').val(data.tax_rate || 0);
                $row.find('[data-field=request_item_id]').val(data.request_item_id || '');
                $row.find('[data-field=description]').val(data.description || '');
            }

            $body.append($row);
        }

        $root.on('click', '[data-role=qr-add-item]', function (event) {
            event.preventDefault();
            addRow(null);
        });

        $root.on('click', '[data-role=qr-remove-item]', function (event) {
            event.preventDefault();
            $(this).closest('[data-role=qr-quotation-item]').remove();
        });

        $form.on('submit', function () {
            var items = [];

            $body.children('[data-role=qr-quotation-item]').each(function () {
                var $row = $(this),
                    val = function (name) {
                        return $.trim(String($row.find('[data-field=' + name + ']').val() || ''));
                    };

                items.push({
                    request_item_id: val('request_item_id'),
                    name: val('name'),
                    sku: val('sku'),
                    description: val('description'),
                    qty: val('qty') || '1',
                    unit_price: val('unit_price') || '0',
                    discount_amount: val('discount_amount') || '0',
                    tax_rate: val('tax_rate') || '0'
                });
            });

            $form.find('input[name=items_json]').val(JSON.stringify(items));
        });

        var initial = config.items || [];
        if (initial.length === 0) {
            addRow(null);
        } else {
            initial.forEach(addRow);
        }
    };
});
