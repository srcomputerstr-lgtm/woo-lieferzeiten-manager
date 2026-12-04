(function () {
    'use strict';
    if (typeof window.wlmDiagnose === 'function') return;

    const formSelector = 'form.variations_form, form.cart';
    const fail = message => {
        const error = new Error(message);
        error.wlmDiagnosticSafe = true;
        throw error;
    };
    const visible = element => {
        const style = window.getComputedStyle(element);
        return element.getClientRects().length > 0 && style.display !== 'none' &&
            style.visibility !== 'hidden' && style.visibility !== 'collapse';
    };
    const integer = (value, name, minimum) => {
        const text = typeof value === 'number' || typeof value === 'string' ? String(value).trim() : '';
        if (!/^\d+$/.test(text) || !Number.isSafeInteger(Number(text)) || Number(text) < minimum) {
            fail(name + ' muss eine ' + (minimum ? 'positive' : 'nicht negative') + ' ganze Zahl sein.');
        }
        return Number(text);
    };
    const chooseForm = options => {
        if (options.form !== undefined) {
            let forms;
            try {
                forms = typeof options.form === 'string' ? Array.from(document.querySelectorAll(options.form)) : [options.form];
            } catch (error) {
                fail('Der Formular-Selektor ist ungültig. Bitte options.form prüfen.');
            }
            if (forms.length !== 1 || !forms[0] || forms[0].nodeType !== 1 || !forms[0].matches(formSelector)) {
                fail('options.form muss genau ein Warenkorb- oder Variantenformular bezeichnen.');
            }
            return forms[0];
        }
        const forms = Array.from(document.querySelectorAll(formSelector)).filter(visible);
        if (forms.length > 1) fail('Mehrere sichtbare Produktformulare: Bitte das gewünschte Formular mit options.form angeben.');
        if (!forms.length && options.product_id === undefined) {
            fail('Kein sichtbares Produktformular gefunden. Bitte options.form oder explizite Produktdaten angeben.');
        }
        return forms[0] || null;
    };
    const panelProduct = form => {
        // Nur ein eindeutig dem Formular zugeordnetes Panel darf die Eltern-ID ersetzen.
        const scope = form.closest('.product') || form;
        const ids = Array.from(scope.querySelectorAll('.wlm-pdp-panel[data-product-id]'))
            .filter(panel => visible(panel) && (scope === form || panel.closest('.product') === scope))
            .map(panel => panel.getAttribute('data-product-id'));
        const unique = Array.from(new Set(ids));
        return unique.length === 1 ? unique[0] : '';
    };
    const readForm = form => {
        if (!form) return null;
        const value = selector => {
            const field = form.querySelector(selector);
            return field ? field.value : undefined;
        };
        const quantity = value('[name="quantity"]');
        return {
            connected: form.isConnected,
            visible: visible(form),
            product_id: form.getAttribute('data-product_id') || value('input[name="product_id"]') ||
                value('[name="add-to-cart"]') || panelProduct(form),
            variation_id: value('[name="variation_id"]') || 0,
            quantity: quantity === undefined ? 1 : quantity,
            variable: form.matches('form.variations_form') || Boolean(form.querySelector('[name="variation_id"]')),
            attributes: Array.from(form.querySelectorAll('select[name^="attribute_"], input[name^="attribute_"]'))
                .filter(field => field.type !== 'radio' || field.checked)
                .map(field => ({
                    name: field.name,
                    value: field.multiple ? Array.from(field.selectedOptions).map(option => option.value) : field.value
                }))
        };
    };

    window.wlmDiagnose = async function (options = {}) {
        try {
            const params = window.wlm_diagnostic_params;
            if (!params || typeof params.ajax_url !== 'string' || !params.ajax_url.trim() ||
                typeof params.nonce !== 'string' || !params.nonce.trim() || !params.version) {
                fail('Diagnose-Parameter fehlen. Bitte WLM v1.44.1 vollständig installieren, als Administrator die Produktseite öffnen und neu laden.');
            }
            if (!options || typeof options !== 'object' || Array.isArray(options)) fail('Bitte ein Optionsobjekt übergeben.');
            const form = chooseForm(options);
            const before = readForm(form);
            const selected = (key, fallback) => options[key] === undefined ? fallback : options[key];
            const selection = {
                product_id: integer(selected('product_id', before && before.product_id), 'Die Elternprodukt-ID', 1),
                variation_id: integer(selected('variation_id', before ? before.variation_id : 0), 'Die Varianten-ID', 0),
                quantity: integer(selected('quantity', before ? before.quantity : 1), 'Die Menge', 1)
            };
            if (before && before.variable && !selection.variation_id) {
                fail('Bitte zuerst eine gültige Variante auswählen oder eine echte variation_id größer als 0 angeben.');
            }
            const panels = Array.from(document.querySelectorAll('.wlm-pdp-panel[data-product-id="' + selection.product_id + '"]'))
                .filter(visible).map(panel => ({
                    product_id: panel.getAttribute('data-product-id'),
                    text: (typeof panel.innerText === 'string' ? panel.innerText : panel.textContent || '').trim()
                }));
            const response = await window.fetch(params.ajax_url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                body: new URLSearchParams(Object.assign({
                    action: 'wlm_diagnose_product_window',
                    nonce: params.nonce
                }, selection))
            });
            if (!response.ok) {
                if (response.status === 401) fail('HTTP 401: Nicht angemeldet. Bitte als Administrator anmelden und die Produktseite neu laden.');
                if (response.status === 403) fail('HTTP 403: Zugriff verweigert oder Sicherheitsprüfung abgelaufen. Bitte Administratorrechte prüfen und die Produktseite neu laden.');
                fail('Die Diagnose-Anfrage ist mit HTTP ' + response.status + ' fehlgeschlagen. Bitte Server und Installation prüfen.');
            }
            let payload;
            try {
                payload = await response.json();
            } catch (error) {
                fail('Der Server hat kein gültiges JSON geliefert. Bitte Installation, Anmeldung und Serverprotokoll prüfen.');
            }
            if (!payload || payload.success !== true) {
                fail('Der Server hat die Diagnose abgelehnt. Bitte Administratorrechte und Installation prüfen und die Produktseite neu laden.');
            }
            if (!payload.data || typeof payload.data !== 'object') fail('Die JSON-Antwort enthält keine gültigen Diagnose-Daten.');
            const after = readForm(form);
            const changed = JSON.stringify(before) !== JSON.stringify(after);
            const warning = 'Die Browserauswahl wurde während der Anfrage geändert. Der Serverbericht gehört zur Auswahl vor der Anfrage.';
            const report = {
                version: params.version,
                request: selection,
                browser_before_request: before,
                visible_panels_before_request: panels,
                server: payload,
                browser_after_request: after,
                selection_changed: changed,
                warnings: changed ? [warning] : []
            };
            if (changed) console.warn('WLM-Diagnose: ' + warning);
            console.log('WLM-Diagnose:\n' + JSON.stringify(report, null, 2));
            return report;
        } catch (error) {
            // Niemals rohe Netzwerkfehler, URLs, Nonces oder andere Tokens ausgeben.
            console.error('WLM-Diagnose fehlgeschlagen: ' + (error && error.wlmDiagnosticSafe ? error.message :
                'Die Anfrage oder das Lesen der Produktdaten ist fehlgeschlagen. Bitte Netzwerk, Installation und Produktseite prüfen und neu laden.'));
            return null;
        }
    };
    console.info('WLM-Diagnose bereit: await wlmDiagnose()');
}());
