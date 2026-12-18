define([
    'uiComponent',
    'ko',
    'jquery',
    'mage/url',
    'mage/cookies',
    'mage/translate'
], function (Component, ko, $, urlBuilder) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Company_InstallationBooking/installation-booking'
        },

        /**
         * @returns {Object}
         */
        initialize: function () {
            this._super();

            this.enabled = ko.observable(false);
            this.hasInstallItem = ko.observable(false);
            this.date = ko.observable('');
            this.slot = ko.observable('');
            this.phone = ko.observable('');
            this.note = ko.observable('');
            this.slots = ko.observableArray([]);
            this.minDate = ko.observable('');
            this.errorMessage = ko.observable('');
            this.successMessage = ko.observable('');
            this.isSaving = ko.observable(false);

            this.isVisible = ko.pureComputed(function () {
                return this.enabled() && this.hasInstallItem();
            }, this);

            this.loadConfig();

            return this;
        },

        /**
         * Load saved selection + allowed slots from the server.
         */
        loadConfig: function () {
            var self = this;

            $.ajax({
                url: urlBuilder.build('installationbooking/quote/config'),
                type: 'GET',
                dataType: 'json',
                cache: false
            }).done(function (data) {
                self.enabled(!!data.enabled);
                self.hasInstallItem(!!data.hasInstallItem);
                self.slots(data.slots || []);
                self.minDate(data.minDate || '');
                self.date(data.date || '');
                self.slot(data.slot || '');
                self.phone(data.phone || '');
                self.note(data.note || '');
            });
        },

        /**
         * Persist the current selection into the quote.
         */
        save: function () {
            var self = this;

            if (!self.isVisible()) {
                return;
            }

            self.errorMessage('');
            self.successMessage('');

            if (self.date() === '' && self.slot() === '') {
                return;
            }

            self.isSaving(true);

            $.ajax({
                url: urlBuilder.build('installationbooking/quote/save'),
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: $.mage.cookies.get('form_key'),
                    installation_date: self.date(),
                    time_slot: self.slot(),
                    contact_phone: self.phone(),
                    note: self.note()
                }
            }).done(function (response) {
                if (response && response.success) {
                    self.successMessage(response.message || '');
                } else {
                    self.errorMessage(
                        response && response.message ? response.message : $.mage.__('Something went wrong.')
                    );
                }
            }).fail(function () {
                self.errorMessage($.mage.__('Something went wrong. Please try again.'));
            }).always(function () {
                self.isSaving(false);
            });
        },

        /**
         * @returns {Boolean}
         */
        validate: function () {
            if (!this.isVisible()) {
                return true;
            }

            return this.date() !== '' && this.slot() !== '' && this.phone() !== '';
        }
    });
});
