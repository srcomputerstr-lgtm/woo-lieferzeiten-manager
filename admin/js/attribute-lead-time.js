/** Attribute lead-time UI. Dedicated payload; no dependency on WLM_Admin.init(). */
(function ($) {
    'use strict';

    $(function () {
        var $box = $('#wlm-attribute-lead-time');
        if (!$box.length) return;

        var $enabled = $('#wlm-attribute-lead-time-enabled');
        var $attribute = $('#wlm-attribute-lead-time-attribute');
        var $body = $('#wlm-attribute-lead-time-values tbody');
        var $status = $('#wlm-attribute-lead-time-status');
        var $warning = $('#wlm-attribute-lead-time-warning');
        var $retry = $('#wlm-attribute-lead-time-retry');
        var config;
        try {
            config = JSON.parse($box.attr('data-config'));
            if (!config || typeof config.attribute !== 'string' || !config.values || typeof config.values !== 'object') throw new Error('config');
        } catch (error) {
            $status.text('Ungültige Attribut-Konfiguration. Bitte die Seite neu laden.');
            // Invalid initialization must not accidentally save the rest of the form.
            $(document).on('wlm:beforeSaveSettings.wlmAttributeLeadTime', function (event, data, section) {
                if (section === 'times') event.preventDefault();
            });
            return;
        }

        var drafts = Object.create(null);
        drafts[config.attribute] = $.extend({}, config.values);
        var selected = config.attribute;
        var loading = false;
        var failed = false;
        var request = null;
        var sequence = 0;
        var lockedButtons = [];
        var $scope = $box.closest('form');
        if (!$scope.length) $scope = $box.closest('.wlm-settings-wrap');
        var $saveButtons = $scope.find('#wlm-save-settings, .submit input[name="save"], .submit button[name="save"], .submit #submit');

        function lockSave(lock) {
            if (lock) {
                $saveButtons.each(function () {
                    if (!this.disabled) {
                        this.disabled = true;
                        if (lockedButtons.indexOf(this) === -1) lockedButtons.push(this);
                    }
                });
            } else {
                lockedButtons.forEach(function (button) { button.disabled = false; });
                lockedButtons = [];
            }
        }

        function toggleFields() {
            $attribute.prop('disabled', loading || !$enabled.is(':checked'));
            $body.find('input').prop('disabled', loading || !$enabled.is(':checked'));
            $box.attr('aria-busy', loading ? 'true' : 'false');
        }

        function snapshot() {
            var values = $.extend({}, drafts[selected] || {});
            $body.find('input[data-value-key]').each(function () {
                values[$(this).attr('data-value-key')] = $(this).val();
            });
            drafts[selected] = values;
            return values;
        }

        function validDays() {
            var valid = true;
            $body.find('input[data-value-key]').each(function () {
                var value = $(this).val();
                // Check explicitly, including disabled inputs: disabling never loses data.
                var invalid = (this.validity && this.validity.badInput) ||
                    (value !== '' && (!/^\d+$/.test(value) || Number(value) > 365));
                $(this).attr('aria-invalid', invalid ? 'true' : 'false');
                if (invalid) valid = false;
            });
            return valid;
        }

        function canSave() {
            if (loading || failed) {
                $status.text(loading ? 'Bitte warten, bis der Attributkatalog geladen ist.' : 'Der Attributkatalog konnte nicht geladen werden. Bitte erneut laden; es wurde nichts gespeichert.');
                return false;
            }
            if ($enabled.is(':checked') && !selected) {
                $status.text('Bitte ein Produktattribut auswählen oder die Funktion deaktivieren.');
                return false;
            }
            if (!validDays()) {
                $status.text('Bitte ausschließlich ganze Werktage von 0 bis 365 eingeben oder das Feld leer lassen. Es wurde nichts gespeichert.');
                return false;
            }
            $status.text('Attributkatalog geladen. Nur das aktuell ausgewählte Attribut wird gespeichert.');
            return true;
        }

        function renderCatalog(catalog) {
            if (!catalog || !Array.isArray(catalog.attributes) || !Array.isArray(catalog.rows) || catalog.selected_attribute !== selected) throw new Error('catalog');
            $attribute.empty().append($('<option>').val('').text('Attribut auswählen'));
            catalog.attributes.forEach(function (attribute) {
                if (typeof attribute.slug !== 'string' || typeof attribute.label !== 'string' || !Array.isArray(attribute.origins)) throw new Error('attribute');
                var origins = attribute.origins.map(function (origin) {
                    return origin === 'global' ? 'global' : (origin === 'local' ? 'lokal' : 'gespeichert, derzeit unbekannt');
                });
                $attribute.append($('<option>').val(attribute.slug).text(attribute.label + ' (' + origins.join(' / ') + ')'));
            });
            if (selected && !$attribute.find('option').filter(function () { return this.value === selected; }).length) {
                $attribute.append($('<option>').val(selected).text(selected + ' (derzeit unbekannt)'));
            }
            $attribute.val(selected);
            var values = $.extend({}, drafts[selected] || {});
            var present = Object.create(null);
            $body.empty();

            function addRow(row) {
                if (!/^v_[a-f0-9]{40}$/.test(row.key) || typeof row.label !== 'string' || !Number.isInteger(row.count) || row.count < 0) throw new Error('row');
                present[row.key] = true;
                var days = Object.prototype.hasOwnProperty.call(values, row.key) ? values[row.key] : row.days;
                if (days !== '' && (!/^\d+$/.test(String(days)) || Number(days) > 365)) throw new Error('days');
                values[row.key] = days;
                var $row = $('<tr>');
                $row.append($('<td>').text(row.label));
                $row.append($('<td>').text(row.count));
                var $input = $('<input>', {
                    type: 'number', min: '0', max: '365', step: '1', 'class': 'small-text',
                    'data-value-key': row.key, 'aria-label': 'Standard-Lieferzeit (Werktage): ' + row.label,
                    placeholder: 'Global'
                }).val(days);
                // No name: only our event callback serializes this dedicated option.
                $row.append($('<td>').append($input));
                $body.append($row);
            }
            catalog.rows.forEach(addRow);
            Object.keys(values).forEach(function (key) {
                if (!present[key]) addRow({ key: key, label: 'Gespeicherter/ungespeicherter Wert (nicht mehr im Katalog): ' + key, count: 0, days: values[key] });
            });
            if (!$body.children().length) {
                $body.append($('<tr>').append($('<td>', { colspan: 3 }).text(selected ? 'Keine Attributwerte gefunden.' : 'Bitte ein Attribut auswählen.')));
            }
            drafts[selected] = values;
            if (!Number.isInteger(catalog.total_count) || !Number.isInteger(catalog.missing_count) || catalog.missing_count < 0 || catalog.missing_count > catalog.total_count) throw new Error('counts');
            $('#wlm-attribute-lead-time-counts').text('Veröffentlichte Hauptprodukte: ' + catalog.total_count + '. Ohne Attribut/Attributwert: ' + catalog.missing_count + '.');
            $warning.text(catalog.warning || '').prop('hidden', !catalog.warning);
            $status.text('Attributkatalog geladen. Nur das aktuell ausgewählte Attribut wird gespeichert.');
        }

        function loadCatalog() {
            var token = ++sequence;
            if (request) request.abort();
            loading = true;
            failed = false;
            $retry.prop('hidden', true);
            $status.text('Attributkatalog wird geladen …');
            lockSave(true);
            toggleFields();
            request = $.ajax({
                url: wlmAttributeLeadTimeAdmin.ajaxUrl,
                type: 'POST', dataType: 'json', timeout: 30000,
                data: { action: 'wlm_attribute_lead_time_catalog', nonce: wlmAttributeLeadTimeAdmin.nonce, attribute: selected }
            }).done(function (response) {
                if (token !== sequence) return;
                try {
                    if (!response || !response.success) throw new Error('response');
                    renderCatalog(response.data);
                } catch (error) {
                    failed = true;
                    $status.text('Der Attributkatalog konnte nicht geladen werden. Bisherige Einstellungen bleiben erhalten. Bitte erneut laden.');
                }
            }).fail(function (xhr, status) {
                if (token !== sequence || status === 'abort') return;
                failed = true;
                $status.text('Der Attributkatalog konnte nicht geladen werden (Netzwerk/Berechtigung). Bisherige Einstellungen bleiben erhalten. Bitte erneut laden.');
            }).always(function () {
                if (token !== sequence) return;
                loading = false;
                request = null;
                $retry.prop('hidden', !failed);
                lockSave(failed);
                toggleFields();
            });
        }

        $enabled.on('change.wlmAttributeLeadTime', toggleFields);
        $attribute.on('change.wlmAttributeLeadTime', function () {
            snapshot();
            selected = String($attribute.val() || '');
            // Do not copy the previous attribute's values to a new logical attribute.
            $body.empty();
            loadCatalog();
        });
        $retry.on('click.wlmAttributeLeadTime', function () { snapshot(); loadCatalog(); });
        $body.on('input.wlmAttributeLeadTime', 'input[data-value-key]', function () { snapshot(); });

        $(document).on('wlm:beforeSaveSettings.wlmAttributeLeadTime', function (event, formData, activeSection) {
            if (activeSection !== 'times') return;
            if (!canSave()) {
                event.preventDefault();
                return;
            }
            formData.wlm_attribute_lead_time = {
                enabled: $enabled.is(':checked'), attribute: selected, values: snapshot()
            };
        });

        // Guard Enter/native submits and capture-clicks while loading or invalid.
        // This never adds another save transport and is scoped to the times form.
        document.addEventListener('click', function (event) {
            var button = $(event.target).closest('#wlm-save-settings, .submit input[name="save"], .submit button[name="save"], .submit #submit')[0];
            if (button && $scope[0].contains(button) && !canSave()) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
        if ($scope.is('form')) {
            $scope[0].addEventListener('submit', function (event) {
                // Enter/native submit must use the same shared save transport.
                // Prevent native option saves (which know nothing about this map).
                event.preventDefault();
                event.stopImmediatePropagation();
                if (canSave() && $saveButtons.length) {
                    var click = $.Event('click');
                    click.preventDefault();
                    $saveButtons.first().trigger(click);
                }
            }, true);
        }
        loadCatalog();
    });
})(jQuery);
