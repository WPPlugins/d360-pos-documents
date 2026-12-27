(() => {
    'use strict';

    const t = (s, ...a) => { const m = window.D360DocsI18n; let o = (m && m[s]) || s; a.forEach((v, i) => { o = o.split('%' + (i + 1) + '$s').join(String(v)); }); return o; };

    const INSTALLATION_KEY = Symbol.for(
        'digitalizat360.vitepos.documentActions'
    );

    if (window[INSTALLATION_KEY]?.installed) {
        return;
    }

    const ROOT_SELECTOR = '#app[data-v-app], #app';
    const PANEL_SELECTOR =
        '.checkout-body-content > .vt-pos-alert-box > .alert-panel';
    const ACTIONS_SELECTOR = '.alert-confirm-btn';
    const PRINT_GROUP_SELECTOR =
        '.alert-confirm-btn > .btn-group';
    const PRINT_BUTTON_SELECTOR =
        '.alert-confirm-btn > .btn-group > button.btn.btn-sm.vt-pos-theme-btn:not(.dropdown-toggle)';
    const DROPDOWN_SELECTOR =
        '.alert-confirm-btn > .btn-group > .dropdown-menu.p-0';

    const state = {
        installed: true,
        observer: null,
        scanScheduled: false,
    };

    Object.defineProperty(window, INSTALLATION_KEY, {
        value: state,
        configurable: false,
        enumerable: false,
        writable: false,
    });

    function normalizeOrderId(value) {
        const orderId = Number.parseInt(String(value ?? ''), 10);
        return Number.isSafeInteger(orderId) && orderId > 0
            ? orderId
            : null;
    }

    function getOrderId(panel) {
        const invoice = panel.querySelector(
            '#printingPreview [id^="invoice_POS"]'
        );

        if (!invoice) {
            return null;
        }

        const match = invoice.id.match(/^invoice_POS(\d+)/);
        return match ? normalizeOrderId(match[1]) : null;
    }

    function getInvoiceEndpoint(orderId) {
        const vitePosBase = String(window.vitePosBase || '');

        if (!vitePosBase) {
            throw new Error(t('No se encontró vitePosBase.'));
        }

        return new URL(
            `../../digitalizat360/v1/invoice-url/${orderId}`,
            vitePosBase
        ).toString();
    }

    function getVerifactuEndpoint(orderId) {
        const vitePosBase = String(window.vitePosBase || '');

        if (!vitePosBase) {
            throw new Error(t('No se encontró vitePosBase.'));
        }

        return new URL(
            `../../digitalizat360/v1/verifactu/order/${orderId}`,
            vitePosBase
        ).toString();
    }

    async function requestVerifactuData(orderId) {
        const response = await fetch(getVerifactuEndpoint(orderId), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-WP-Nonce': window.vitePos?.wcnonce || '',
            },
        });

        if (response.status === 404) {
            return null;
        }

        let payload = null;

        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        return response.ok ? payload : null;
    }

    function createFiscalReceiptFooter(payload) {
        const footer = document.createElement('section');
        footer.className = 'd360-verifactu-receipt';
        footer.dataset.d360VerifactuReceipt = '1';

        const label = document.createElement('div');
        label.className = 'd360-verifactu-receipt__label';
        label.textContent = 'QR tributario:';

        const image = document.createElement('img');
        image.className = 'd360-verifactu-receipt__qr';
        image.src = String(payload.qr_data_uri || '');
        image.alt = 'QR tributario VERI*FACTU';

        const number = document.createElement('div');
        number.className = 'd360-verifactu-receipt__number';
        number.textContent = `Factura simplificada: ${payload.invoice_number}`;

        const text = document.createElement('div');
        text.className = 'd360-verifactu-receipt__text';
        text.textContent =
            'VERI*FACTU · Factura verificable en la sede electrónica de la AEAT';

        footer.append(label, image, number, text);

        if (payload.environment === 'test') {
            const test = document.createElement('div');
            test.className = 'd360-verifactu-receipt__test';
            test.textContent = 'ENTORNO DE PRUEBAS AEAT';
            footer.appendChild(test);
        }

        return footer;
    }

    async function mountVerifactuReceipt(panel, orderId) {
        const preview = panel.querySelector(
            '#printingPreview [id^="invoice_POS"]'
        );

        if (
            !preview ||
            preview.dataset.d360VerifactuLoading === '1' ||
            preview.querySelector('[data-d360-verifactu-receipt="1"]')
        ) {
            return;
        }

        preview.dataset.d360VerifactuLoading = '1';

        try {
            const payload = await requestVerifactuData(orderId);

            if (
                payload?.invoice_type === 'F2' &&
                payload?.qr_data_uri &&
                !preview.querySelector('[data-d360-verifactu-receipt="1"]')
            ) {
                preview.appendChild(createFiscalReceiptFooter(payload));
            }
        } catch (error) {
            // Fiscal rendering is progressive: never disturb the POS UI.
        } finally {
            preview.dataset.d360VerifactuLoading = '0';
        }
    }

    async function requestInvoiceUrl(orderId) {
        const response = await fetch(getInvoiceEndpoint(orderId), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-WP-Nonce': window.vitePos?.wcnonce || '',
            },
        });

        let payload = null;

        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        if (!response.ok || !payload?.url) {
            throw new Error(
                payload?.message ||
                t('No se ha podido obtener la factura PDF.')
            );
        }

        return payload.url;
    }

    function setLoading(action, loading) {
        action.dataset.d360Loading = loading ? '1' : '0';
        action.setAttribute('aria-busy', loading ? 'true' : 'false');

        if ('disabled' in action) {
            action.disabled = loading;
        }
    }

    async function openInvoice(action) {
        if (action.dataset.d360Loading === '1') {
            return;
        }

        const orderId = normalizeOrderId(
            action.dataset.d360OrderId
        );

        if (!orderId) {
            window.alert(
                t('No se ha podido identificar el pedido de VitePOS.')
            );
            return;
        }

        const popup = window.open('about:blank', '_blank');

        if (popup) {
            popup.opener = null;
            popup.document.title = t('Generando factura PDF…');
            popup.document.body.textContent =
                t('Generando factura PDF…');
        }

        setLoading(action, true);

        try {
            const url = await requestInvoiceUrl(orderId);

            if (popup && !popup.closed) {
                popup.location.replace(url);
            } else {
                window.location.assign(url);
            }
        } catch (error) {
            if (popup && !popup.closed) {
                popup.close();
            }

            window.alert(
                error instanceof Error
                    ? error.message
                    : t('No se ha podido abrir la factura PDF.')
            );
        } finally {
            setLoading(action, false);
        }
    }

    function openDocumentCenter(action) {
        const orderId = normalizeOrderId(
            action.dataset.d360OrderId
        );

        if (!orderId) {
            window.alert(
                t('No se ha podido identificar el pedido de VitePOS.')
            );
            return;
        }

        if (
            !window.D360DocumentCenter ||
            typeof window.D360DocumentCenter.open !== 'function'
        ) {
            window.alert(
                t('El Centro documental no está disponible.')
            );
            return;
        }

        void window.D360DocumentCenter.open({
            contextType: 'woocommerce_order',
            contextId: orderId,
            documentType: 'invoice',
            trigger: action,
        });
    }

    function bindAction(action, handler) {
        if (action.dataset.d360Bound === '1') {
            return;
        }

        action.dataset.d360Bound = '1';

        const activate = event => {
            event.preventDefault();
            handler(action);
        };

        action.addEventListener('click', activate);
        action.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                activate(event);
            }
        });
    }

    function createDropdownAction({
        orderId,
        actionName,
        icon,
        label,
        handler,
    }) {
        const item = document.createElement('li');

        item.className =
            'btn w-100 d-flex align-items-center btn-sm vt-pos-theme-btn d360-vitepos-document-menu__action';
        item.setAttribute('role', 'button');
        item.setAttribute('tabindex', '0');
        item.dataset.d360Action = actionName;
        item.dataset.d360OrderId = String(orderId);

        const iconElement = document.createElement('span');
        iconElement.className = 'me-1';
        iconElement.setAttribute('aria-hidden', 'true');
        iconElement.textContent = icon;

        const labelElement = document.createElement('span');
        labelElement.textContent = label;

        item.append(iconElement, labelElement);
        bindAction(item, handler);
        return item;
    }

    function createStandaloneAction({
        orderId,
        actionName,
        icon,
        label,
        handler,
    }) {
        const button = document.createElement('button');

        button.type = 'button';
        button.className =
            'btn btn-sm vt-pos-theme-btn d360-vitepos-document-action';
        button.dataset.d360Action = actionName;
        button.dataset.d360OrderId = String(orderId);

        const iconElement = document.createElement('span');
        iconElement.className = 'me-1';
        iconElement.setAttribute('aria-hidden', 'true');
        iconElement.textContent = icon;

        const labelElement = document.createElement('span');
        labelElement.textContent = label;

        button.append(iconElement, labelElement);
        bindAction(button, handler);
        return button;
    }

    function ensureExistingAction(
        panel,
        actionName,
        orderId,
        handler
    ) {
        const existing = panel.querySelector(
            `[data-d360-action="${actionName}"]`
        );

        if (!existing) {
            return null;
        }

        existing.dataset.d360OrderId = String(orderId);
        bindAction(existing, handler);
        return existing;
    }

    function mountDocumentActions(panel) {
        const actions = panel.querySelector(ACTIONS_SELECTOR);
        const printGroup = panel.querySelector(
            PRINT_GROUP_SELECTOR
        );
        const printButton = panel.querySelector(
            PRINT_BUTTON_SELECTOR
        );

        if (!actions || !printGroup || !printButton) {
            return;
        }

        const orderId = getOrderId(panel);

        if (!orderId) {
            return;
        }

        void mountVerifactuReceipt(panel, orderId);

        let invoiceAction = ensureExistingAction(
            panel,
            'invoice',
            orderId,
            action => void openInvoice(action)
        );
        let centerAction = ensureExistingAction(
            panel,
            'document-center',
            orderId,
            openDocumentCenter
        );

        const dropdown = panel.querySelector(DROPDOWN_SELECTOR);

        if (dropdown) {
            dropdown.classList.add('d360-vitepos-document-menu');
            dropdown.setAttribute(
                'aria-label',
                t('Acciones de impresión y documentos')
            );
            Array.from(dropdown.children).forEach(item => {
                item.classList.add(
                    'd360-vitepos-document-menu__action'
                );
            });
            if (!invoiceAction) {
                invoiceAction = createDropdownAction({
                    orderId,
                    actionName: 'invoice',
                    icon: '📄',
                    label: t('Abrir factura'),
                    handler: action => void openInvoice(action),
                });
                dropdown.appendChild(invoiceAction);
            }

            if (!centerAction) {
                centerAction = createDropdownAction({
                    orderId,
                    actionName: 'document-center',
                    icon: '🗂️',
                    label: t('Centro documental'),
                    handler: openDocumentCenter,
                });
                dropdown.appendChild(centerAction);
            }

            return;
        }

        if (!invoiceAction) {
            invoiceAction = createStandaloneAction({
                orderId,
                actionName: 'invoice',
                icon: '📄',
                label: t('Abrir factura'),
                handler: action => void openInvoice(action),
            });
            printGroup.insertAdjacentElement(
                'afterend',
                invoiceAction
            );
        }

        if (!centerAction) {
            centerAction = createStandaloneAction({
                orderId,
                actionName: 'document-center',
                icon: '🗂️',
                label: t('Centro documental'),
                handler: openDocumentCenter,
            });
            invoiceAction.insertAdjacentElement(
                'afterend',
                centerAction
            );
        }
    }

    function scan() {
        document
            .querySelectorAll(PANEL_SELECTOR)
            .forEach(mountDocumentActions);
    }

    function scheduleScan() {
        if (state.scanScheduled) {
            return;
        }

        state.scanScheduled = true;

        window.requestAnimationFrame(() => {
            state.scanScheduled = false;
            scan();
        });
    }

    function start() {
        const root = document.querySelector(ROOT_SELECTOR);

        if (!root) {
            window.setTimeout(start, 100);
            return;
        }

        scheduleScan();

        state.observer = new MutationObserver(scheduleScan);
        state.observer.observe(root, {
            childList: true,
            subtree: true,
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {
            once: true,
        });
    } else {
        start();
    }
})();
