(() => {
    'use strict';

    const t = (s, ...a) => { const m = window.D360DocsI18n; let o = (m && m[s]) || s; a.forEach((v, i) => { o = o.split('%' + (i + 1) + '$s').join(String(v)); }); return o; };

    const config = window.D360DocumentCenterAdminConfig || {};
    const apiFetch = window.wp && window.wp.apiFetch;

    const state = {
        page: 1,
        perPage: Number.parseInt(String(config.perPage || 20), 10) || 20,
        totalPages: 1,
        currentEmailOrder: null,
        loading: false,
    };

    const elements = {};

    function byId(id) {
        return document.getElementById(id);
    }

    function createElement(tag, className = '', text = '') {
        const element = document.createElement(tag);
        if (className) {
            element.className = className;
        }
        if (text) {
            element.textContent = text;
        }
        return element;
    }

    function setHidden(element, hidden) {
        if (element) {
            element.hidden = hidden;
        }
    }

    function notify(message, type = 'success') {
        if (!elements.notification) {
            return;
        }

        elements.notification.textContent = message;
        elements.notification.className =
            `d360-notification d360-notification--${type}`;
        elements.notification.hidden = false;

        window.clearTimeout(notify.timeoutId);
        notify.timeoutId = window.setTimeout(() => {
            elements.notification.hidden = true;
        }, 6000);
    }

    function getErrorMessage(error, fallback) {
        if (error && typeof error.message === 'string' && error.message) {
            return error.message;
        }
        return fallback;
    }

    function initializeApi() {
        if (!apiFetch || !config.nonce || !apiFetch.createNonceMiddleware) {
            return;
        }

        apiFetch.use(apiFetch.createNonceMiddleware(config.nonce));
    }

    function getFilters() {
        const formData = new FormData(elements.filters);
        const sort = String(formData.get('sort') || 'date:desc').split(':');

        return {
            page: state.page,
            per_page: state.perPage,
            s: String(formData.get('s') || '').trim(),
            status: String(formData.get('status') || ''),
            date_from: String(formData.get('date_from') || ''),
            date_to: String(formData.get('date_to') || ''),
            orderby: sort[0] || 'date',
            order: sort[1] || 'desc',
        };
    }

    function buildQueryPath() {
        const params = new URLSearchParams();
        const filters = getFilters();

        Object.entries(filters).forEach(([key, value]) => {
            if (value !== '') {
                params.set(key, String(value));
            }
        });

        return `${config.restPath}?${params.toString()}`;
    }

    function setLoading(loading) {
        state.loading = loading;
        setHidden(elements.loading, !loading);

        const controls = elements.filters
            ? elements.filters.querySelectorAll('button, input, select')
            : [];
        controls.forEach(control => {
            control.disabled = loading;
        });
    }

    function statusBadge(status) {
        const id = String(status?.id || '');
        const label = String(status?.label || id || '—');
        let modifier = 'neutral';

        if (['completed', 'processing', 'available'].includes(id)) {
            modifier = 'success';
        } else if (['pending', 'on-hold'].includes(id)) {
            modifier = 'warning';
        }

        return createElement(
            'span',
            `d360-badge d360-badge--${modifier}`,
            label
        );
    }

    function actionLink(label, url, options = {}) {
        const element = options.button
            ? createElement('button', 'd360-action-link', label)
            : createElement('a', 'd360-action-link', label);

        if (options.button) {
            element.type = 'button';
            if (options.disabled) {
                element.disabled = true;
            }
            if (typeof options.onClick === 'function') {
                element.addEventListener('click', options.onClick);
            }
            return element;
        }

        element.href = url || '#';
        element.target = options.target || '_blank';
        element.rel = 'noopener noreferrer';
        if (options.download) {
            element.removeAttribute('target');
            element.removeAttribute('rel');
        }
        return element;
    }

    function createRow(order) {
        const row = document.createElement('tr');

        const orderCell = document.createElement('td');
        orderCell.dataset.label = t('Pedido');
        const orderLink = createElement(
            'a',
            'd360-document-table__order-link',
            `#${String(order.number || order.id)}`
        );
        orderLink.href = String(order.actions?.edit_order_url || '#');
        orderCell.append(orderLink);

        const dateCell = createElement(
            'td',
            '',
            String(order.date?.display || '—')
        );
        dateCell.dataset.label = t('Fecha');

        const customerCell = document.createElement('td');
        customerCell.dataset.label = t('Cliente');
        customerCell.append(
            createElement(
                'span',
                'd360-document-table__customer-name',
                String(order.customer?.name || '—')
            )
        );
        customerCell.append(
            createElement(
                'span',
                'd360-document-table__customer-email',
                String(order.customer?.email || t('Sin email'))
            )
        );

        const totalCell = createElement(
            'td',
            '',
            String(order.total || '—')
        );
        totalCell.dataset.label = t('Importe');

        const statusCell = document.createElement('td');
        statusCell.dataset.label = t('Estados');
        const badges = createElement(
            'div',
            'd360-document-table__badges'
        );
        badges.append(
            statusBadge(order.order_status),
            statusBadge(order.document_status)
        );
        statusCell.append(badges);

        const actionsCell = document.createElement('td');
        actionsCell.dataset.label = t('Acciones');
        const actions = createElement(
            'div',
            'd360-document-table__actions'
        );
        const documentAvailable =
            order.document_status?.id === 'available';

        if (documentAvailable) {
            actions.append(
                actionLink(t('Previsualizar'), order.actions?.preview_url),
                actionLink(t('Descargar'), order.actions?.download_url, {
                    download: true,
                }),
                actionLink(t('Reimprimir'), order.actions?.print_url, {
                    button: true,
                    onClick: () => {
                        if (window.confirm(config.i18n?.confirmPrint || t('Abrir PDF para imprimir.'))) {
                            window.open(
                                order.actions?.print_url,
                                '_blank',
                                'noopener,noreferrer'
                            );
                        }
                    },
                }),
                actionLink(t('Reenviar email'), '', {
                    button: true,
                    onClick: () => openEmailDialog(order),
                })
            );
        } else {
            actions.append(
                actionLink(t('PDF no disponible'), '', {
                    button: true,
                    disabled: true,
                })
            );
        }

        actionsCell.append(actions);
        row.append(
            orderCell,
            dateCell,
            customerCell,
            totalCell,
            statusCell,
            actionsCell
        );
        return row;
    }

    function renderRows(items) {
        elements.rows.replaceChildren();
        items.forEach(order => {
            elements.rows.append(createRow(order));
        });
    }

    function updateMetrics(summary = {}) {
        elements.metricVisible.textContent = String(
            summary.visible_orders ?? 0
        );
        elements.metricDocuments.textContent = String(
            summary.available_documents ?? 0
        );
        elements.metricEmails.textContent = String(
            summary.orders_with_email ?? 0
        );
    }

    function paginationButton(label, page, disabled = false) {
        const button = createElement(
            'button',
            'button d360-button d360-button--secondary',
            label
        );
        button.type = 'button';
        button.disabled = disabled;
        button.addEventListener('click', () => {
            if (state.loading || disabled) {
                return;
            }
            state.page = page;
            void loadOrders();
        });
        return button;
    }

    function renderPagination(pagination = {}) {
        const page = Number.parseInt(String(pagination.page || 1), 10);
        const totalPages = Math.max(
            1,
            Number.parseInt(String(pagination.total_pages || 1), 10)
        );
        const total = Number.parseInt(String(pagination.total || 0), 10);
        state.totalPages = totalPages;

        const summary = createElement(
            'span',
            'd360-pagination__summary',
            t('Página %1$s de %2$s · %3$s pedidos', page, totalPages, total)
        );
        const buttons = createElement(
            'div',
            'd360-pagination__buttons'
        );
        buttons.append(
            paginationButton(t('Anterior'), page - 1, page <= 1),
            paginationButton(t('Siguiente'), page + 1, page >= totalPages)
        );
        elements.pagination.replaceChildren(summary, buttons);
        elements.resultsSummary.textContent =
            `${total} pedidos encontrados`;
    }

    function renderResponse(response) {
        const items = Array.isArray(response?.items) ? response.items : [];
        updateMetrics(response?.summary || {});
        renderRows(items);
        renderPagination(response?.pagination || {});

        const hasItems = items.length > 0;
        setHidden(elements.tableCard, !hasItems);
        setHidden(elements.empty, hasItems);
    }

    async function loadOrders() {
        if (!apiFetch) {
            notify(
                config.i18n?.loadError || t('API de WordPress no disponible.'),
                'error'
            );
            return;
        }

        setLoading(true);
        setHidden(elements.tableCard, true);
        setHidden(elements.empty, true);

        try {
            const response = await apiFetch({ path: buildQueryPath() });
            renderResponse(response);
        } catch (error) {
            updateMetrics();
            elements.resultsSummary.textContent = '';
            notify(
                getErrorMessage(
                    error,
                    config.i18n?.loadError || t('No se ha podido cargar.')
                ),
                'error'
            );
            setHidden(elements.empty, false);
        } finally {
            setLoading(false);
        }
    }

    function openEmailDialog(order) {
        state.currentEmailOrder = order;
        const email = String(order.customer?.email || '');
        elements.emailOrder.textContent =
            t('Pedido #%1$s · %2$s', String(order.number || order.id), String(order.customer?.name || ''));
        elements.emailRecipient.value = email;
        elements.useOrderEmail.checked =
            Boolean(email) && config.useOrderEmailByDefault !== false;
        syncEmailInput();

        if (typeof elements.emailDialog.showModal === 'function') {
            elements.emailDialog.showModal();
        } else {
            elements.emailDialog.setAttribute('open', 'open');
        }

        if (!elements.emailRecipient.disabled) {
            elements.emailRecipient.focus();
        }
    }

    function closeEmailDialog() {
        state.currentEmailOrder = null;
        if (typeof elements.emailDialog.close === 'function') {
            elements.emailDialog.close();
        } else {
            elements.emailDialog.removeAttribute('open');
        }
    }

    function syncEmailInput() {
        const useOrderEmail = elements.useOrderEmail.checked;
        elements.emailRecipient.disabled = useOrderEmail;
        elements.emailRecipient.required = !useOrderEmail;
    }

    async function submitEmail(event) {
        event.preventDefault();

        const order = state.currentEmailOrder;
        if (!order || !apiFetch) {
            return;
        }

        const useContextRecipient = elements.useOrderEmail.checked;
        const recipient = elements.emailRecipient.value.trim();
        if (!useContextRecipient && !elements.emailRecipient.reportValidity()) {
            return;
        }

        elements.emailSubmit.disabled = true;
        elements.emailSubmit.textContent = t('Enviando…');

        try {
            const path = String(config.actionPathTemplate || '')
                .replace('{orderId}', encodeURIComponent(String(order.id)));
            await apiFetch({
                path,
                method: 'POST',
                data: {
                    action: 'deliver',
                    channel: 'email',
                    idempotency_key: `document-center-${order.id}-${Date.now()}`,
                    options: {
                        use_context_recipient: useContextRecipient,
                        recipient: useContextRecipient ? '' : recipient,
                    },
                },
            });

            closeEmailDialog();
            notify(
                config.i18n?.emailSent || t('Factura enviada correctamente.'),
                'success'
            );
        } catch (error) {
            notify(
                getErrorMessage(
                    error,
                    config.i18n?.emailError || t('No se ha podido enviar.')
                ),
                'error'
            );
        } finally {
            elements.emailSubmit.disabled = false;
            elements.emailSubmit.textContent = t('Enviar factura');
        }
    }

    function clearFilters() {
        elements.filters.reset();
        state.page = 1;
        void loadOrders();
    }

    function cacheElements() {
        elements.filters = byId('d360-document-filters');
        elements.clearFilters = byId('d360-clear-filters');
        elements.loading = byId('d360-document-loading');
        elements.tableCard = byId('d360-document-table-card');
        elements.rows = byId('d360-document-rows');
        elements.empty = byId('d360-document-empty');
        elements.pagination = byId('d360-document-pagination');
        elements.resultsSummary = byId('d360-results-summary');
        elements.notification = byId('d360-document-notification');
        elements.metricVisible = byId('d360-metric-visible');
        elements.metricDocuments = byId('d360-metric-documents');
        elements.metricEmails = byId('d360-metric-emails');
        elements.emailDialog = byId('d360-email-dialog');
        elements.emailForm = byId('d360-email-form');
        elements.emailOrder = byId('d360-email-order');
        elements.emailRecipient = byId('d360-email-recipient');
        elements.useOrderEmail = byId('d360-use-order-email');
        elements.emailSubmit = byId('d360-email-submit');
    }

    function bindEvents() {
        elements.filters.addEventListener('submit', event => {
            event.preventDefault();
            state.page = 1;
            void loadOrders();
        });
        elements.clearFilters.addEventListener('click', clearFilters);
        elements.emailForm.addEventListener('submit', event => {
            void submitEmail(event);
        });
        elements.useOrderEmail.addEventListener('change', syncEmailInput);
        document.querySelectorAll('[data-d360-dialog-close]').forEach(button => {
            button.addEventListener('click', closeEmailDialog);
        });
        elements.emailDialog.addEventListener('cancel', event => {
            event.preventDefault();
            closeEmailDialog();
        });
    }

    function init() {
        cacheElements();
        if (!elements.filters) {
            return;
        }
        initializeApi();
        bindEvents();
        void loadOrders();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
