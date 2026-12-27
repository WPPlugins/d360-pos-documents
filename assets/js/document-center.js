(() => {
    'use strict';

    const t = (s, ...a) => { const m = window.D360DocsI18n; let o = (m && m[s]) || s; a.forEach((v, i) => { o = o.split('%' + (i + 1) + '$s').join(String(v)); }); return o; };

    const INSTALLATION_KEY = Symbol.for(
        'digitalizat360.documentCenter'
    );

    if (window[INSTALLATION_KEY]?.installed) {
        return;
    }

    const ICONS = Object.freeze({
        email: '✉️',
        whatsapp: '◉',
        google_drive: '☁️',
        onedrive: '☁️',
        dropbox: '▣',
        telegram: '➤',
        default: '•',
    });

    const state = {
        installed: true,
        root: null,
        dialog: null,
        closeButton: null,
        form: null,
        documentLabel: null,
        channelList: null,
        emailForm: null,
        emailInput: null,
        useCustomerEmail: null,
        useCustomerEmailLabel: null,
        emailHint: null,
        whatsappForm: null,
        phoneInput: null,
        useCustomerPhone: null,
        useCustomerPhoneLabel: null,
        phoneHint: null,
        whatsappNotice: null,
        cancelButton: null,
        submitButton: null,
        status: null,
        handoffLinks: null,
        currentContext: null,
        capabilities: [],
        selectedChannel: '',
        customerEmail: '',
        customerPhone: '',
        billingCountry: '',
        sending: false,
        abortController: null,
        previousFocus: null,
        idempotencyKey: '',
    };

    Object.defineProperty(window, INSTALLATION_KEY, {
        value: state,
        configurable: false,
        enumerable: false,
        writable: false,
    });

    function getRestBase() {
        const vitePosBase = String(window.vitePosBase || '');

        if (!vitePosBase) {
            throw new Error(
                t('No se ha encontrado la configuración REST de VitePOS.')
            );
        }

        return new URL('../../digitalizat360/v1/', vitePosBase);
    }

    function getActionsEndpoint(context) {
        const base = getRestBase();
        const path = [
            'contexts',
            encodeURIComponent(context.contextType),
            encodeURIComponent(String(context.contextId)),
            'documents',
            encodeURIComponent(context.documentType),
            'actions',
        ].join('/');

        return new URL(path, base).toString();
    }

    function getNonce() {
        return String(window.vitePos?.wcnonce || '');
    }

    function createIdempotencyKey() {
        if (window.crypto?.randomUUID) {
            return window.crypto.randomUUID();
        }

        return [
            Date.now().toString(36),
            Math.random().toString(36).slice(2),
            Math.random().toString(36).slice(2),
        ].join('-');
    }

    async function requestJson(url, options = {}) {
        if (state.abortController) {
            state.abortController.abort();
        }

        const controller = new AbortController();
        state.abortController = controller;
        const timeoutId = window.setTimeout(
            () => controller.abort(),
            20000
        );

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getNonce(),
                    ...(options.headers || {}),
                },
            });

            let payload = null;

            try {
                payload = await response.json();
            } catch (error) {
                payload = null;
            }

            if (!response.ok) {
                const actionId = String(
                    payload?.data?.action_id ||
                    payload?.action_id ||
                    ''
                );
                const suffix = actionId
                    ? ` (Action ID: ${actionId})`
                    : '';

                throw new Error(
                    (payload?.message ||
                        t('No se ha podido completar la solicitud.')) +
                    suffix
                );
            }

            return payload;
        } catch (error) {
            if (error?.name === 'AbortError') {
                throw new Error(
                    t('La solicitud ha tardado demasiado. Inténtalo de nuevo.')
                );
            }

            throw error;
        } finally {
            window.clearTimeout(timeoutId);

            if (state.abortController === controller) {
                state.abortController = null;
            }
        }
    }

    function createElement(tag, className, text = '') {
        const element = document.createElement(tag);
        element.className = className;

        if (text) {
            element.textContent = text;
        }

        return element;
    }

    function clearElement(element) {
        while (element.firstChild) {
            element.removeChild(element.firstChild);
        }
    }

    function setStatus(message = '', type = '') {
        state.status.textContent = message;
        state.status.className = 'd360-document-center__status';

        if (type) {
            state.status.classList.add(
                `d360-document-center__status--${type}`
            );
        }

        state.status.hidden = !message;
    }

    function clearHandoffLinks() {
        clearElement(state.handoffLinks);
        state.handoffLinks.hidden = true;
    }

    function renderHandoffLinks(links, opened) {
        clearHandoffLinks();

        const items = [
            {
                key: 'document',
                label: t('Abrir factura PDF'),
                opened: Boolean(opened.document),
            },
            {
                key: 'channel',
                label: t('Abrir WhatsApp'),
                opened: Boolean(opened.channel),
            },
        ];

        items.forEach(item => {
            const url = String(links?.[item.key] || '');

            if (!url || item.opened) {
                return;
            }

            const anchor = createElement(
                'a',
                'd360-document-center__handoff-link',
                item.label
            );
            anchor.href = url;
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer';
            state.handoffLinks.appendChild(anchor);
        });

        state.handoffLinks.hidden =
            !state.handoffLinks.childElementCount;
    }

    function getAvailableCapability(channel) {
        return state.capabilities.find(
            capability =>
                capability?.channel === channel &&
                capability?.status === 'available'
        );
    }

    function getSelectedCapability() {
        return getAvailableCapability(state.selectedChannel);
    }

    function setSending(sending) {
        state.sending = sending;
        state.submitButton.disabled =
            sending || !getSelectedCapability();
        state.cancelButton.disabled = sending;
        state.closeButton.disabled = sending;
        state.emailInput.disabled = sending;
        state.phoneInput.disabled = sending;
        state.useCustomerEmail.disabled =
            sending || !state.customerEmail;
        state.useCustomerPhone.disabled =
            sending || !state.customerPhone;
        state.channelList
            .querySelectorAll('input[type="radio"]')
            .forEach(input => {
                input.disabled =
                    sending || input.dataset.available !== '1';
            });
        state.form.setAttribute(
            'aria-busy',
            sending ? 'true' : 'false'
        );
        updateSubmitLabel();
    }

    function updateSubmitLabel() {
        const capability = getSelectedCapability();
        const isHandoff =
            capability?.channel === 'whatsapp' &&
            capability?.mode === 'handoff';

        if (state.sending) {
            state.submitButton.textContent = isHandoff
                ? 'Preparando…'
                : t('Enviando…');
            return;
        }

        state.submitButton.textContent = isHandoff
            ? 'Preparar entrega'
            : t('Enviar');
    }

    function syncEmailField() {
        const useCustomer =
            state.useCustomerEmail.checked &&
            Boolean(state.customerEmail);

        state.emailInput.readOnly = useCustomer;

        if (useCustomer) {
            state.emailInput.value = state.customerEmail;
        }
    }

    function syncPhoneField() {
        const useCustomer =
            state.useCustomerPhone.checked &&
            Boolean(state.customerPhone);

        state.phoneInput.readOnly = useCustomer;

        if (useCustomer) {
            state.phoneInput.value = state.customerPhone;
        }
    }

    function selectChannel(channel) {
        const capability = getAvailableCapability(channel);

        if (!capability) {
            return;
        }

        state.selectedChannel = channel;
        state.emailForm.hidden = channel !== 'email';
        state.whatsappForm.hidden = channel !== 'whatsapp';
        state.whatsappNotice.hidden =
            channel !== 'whatsapp' ||
            capability?.mode !== 'handoff';
        clearHandoffLinks();
        setStatus('', '');
        updateSubmitLabel();
        state.submitButton.disabled = state.sending;

        state.channelList
            .querySelectorAll('.d360-document-center__channel')
            .forEach(label => {
                label.classList.toggle(
                    'd360-document-center__channel--selected',
                    label.dataset.channel === channel
                );
            });

        if (channel === 'email') {
            syncEmailField();
        } else if (channel === 'whatsapp') {
            syncPhoneField();
        }
    }

    function renderChannels(actions) {
        clearElement(state.channelList);
        state.capabilities = Array.isArray(actions) ? actions : [];

        state.capabilities.forEach(capability => {
            const channel = String(capability?.channel || '');
            const status = String(capability?.status || 'unavailable');
            const available = status === 'available';
            const label = createElement(
                'label',
                'd360-document-center__channel'
            );
            label.dataset.channel = channel;

            if (!available) {
                label.classList.add(
                    'd360-document-center__channel--disabled'
                );
            }

            const input = document.createElement('input');
            input.type = 'radio';
            input.name = 'd360-channel';
            input.value = channel;
            input.disabled = !available;
            input.dataset.available = available ? '1' : '0';

            const icon = createElement(
                'span',
                'd360-document-center__channel-icon',
                ICONS[String(capability?.icon || channel)] ||
                    ICONS.default
            );
            icon.setAttribute('aria-hidden', 'true');

            const content = createElement(
                'span',
                'd360-document-center__channel-content'
            );
            const name = createElement(
                'strong',
                'd360-document-center__channel-name',
                String(capability?.label || channel)
            );
            const description = createElement(
                'small',
                'd360-document-center__channel-description',
                String(
                    capability?.description ||
                    (status === 'coming_soon'
                        ? 'Próximamente.'
                        : '')
                )
            );
            content.append(name, description);

            if (status === 'coming_soon') {
                const badge = createElement(
                    'span',
                    'd360-document-center__badge',
                    t('Próximamente')
                );
                content.appendChild(badge);
            }

            label.append(input, icon, content);
            state.channelList.appendChild(label);

            input.addEventListener('change', () => {
                if (input.checked) {
                    selectChannel(channel);
                }
            });
        });

        const preferred =
            getAvailableCapability('email') ||
            getAvailableCapability('whatsapp') ||
            state.capabilities.find(
                capability => capability?.status === 'available'
            );

        if (!preferred) {
            state.selectedChannel = '';
            state.submitButton.disabled = true;
            return;
        }

        const input = state.channelList.querySelector(
            `input[value="${CSS.escape(preferred.channel)}"]`
        );

        if (input) {
            input.checked = true;
        }

        selectChannel(String(preferred.channel));
    }

    function resetForm() {
        state.customerEmail = '';
        state.customerPhone = '';
        state.billingCountry = '';
        state.capabilities = [];
        state.selectedChannel = '';
        state.form.reset();
        state.emailInput.value = '';
        state.emailInput.readOnly = false;
        state.emailInput.disabled = false;
        state.phoneInput.value = '';
        state.phoneInput.readOnly = false;
        state.phoneInput.disabled = false;
        state.useCustomerEmail.checked = false;
        state.useCustomerEmail.disabled = true;
        state.useCustomerPhone.checked = false;
        state.useCustomerPhone.disabled = true;
        state.useCustomerEmailLabel.classList.add(
            'd360-document-center__checkbox--disabled'
        );
        state.useCustomerPhoneLabel.classList.add(
            'd360-document-center__checkbox--disabled'
        );
        state.emailHint.textContent =
            t('Cargando datos del pedido…');
        state.phoneHint.textContent =
            t('Cargando datos del pedido…');
        state.emailForm.hidden = true;
        state.whatsappForm.hidden = true;
        state.submitButton.disabled = true;
        state.idempotencyKey = createIdempotencyKey();
        clearElement(state.channelList);
        clearHandoffLinks();
        setStatus(t('Cargando información del documento…'), 'info');
    }

    function populateFromCapabilities(payload) {
        const available = Boolean(payload?.document?.available);
        state.documentLabel.textContent = String(
            payload?.document?.label || t('Documento')
        );
        state.customerEmail = String(
            payload?.defaults?.customer_email || ''
        ).trim();
        state.customerPhone = String(
            payload?.defaults?.customer_phone || ''
        ).trim();
        state.billingCountry = String(
            payload?.defaults?.billing_country || ''
        ).trim();

        const hasCustomerEmail =
            Boolean(payload?.defaults?.has_customer_email) &&
            Boolean(state.customerEmail);
        const hasCustomerPhone =
            Boolean(payload?.defaults?.has_customer_phone) &&
            Boolean(state.customerPhone);

        state.emailInput.value = state.customerEmail;
        state.useCustomerEmail.checked = hasCustomerEmail;
        state.useCustomerEmail.disabled = !hasCustomerEmail;
        state.useCustomerEmailLabel.classList.toggle(
            'd360-document-center__checkbox--disabled',
            !hasCustomerEmail
        );
        state.emailHint.textContent = hasCustomerEmail
            ? 'Se utilizará el email guardado en el pedido.'
            : t('El pedido no tiene un email guardado. Introduce un destinatario.');

        state.phoneInput.value = state.customerPhone;
        state.useCustomerPhone.checked = hasCustomerPhone;
        state.useCustomerPhone.disabled = !hasCustomerPhone;
        state.useCustomerPhoneLabel.classList.toggle(
            'd360-document-center__checkbox--disabled',
            !hasCustomerPhone
        );
        state.phoneHint.textContent = hasCustomerPhone
            ? 'Se utilizará el teléfono guardado en el pedido.'
            : t('El pedido no tiene teléfono. Introduce el número en formato internacional.');

        syncEmailField();
        syncPhoneField();
        renderChannels(payload?.actions);

        if (!available) {
            state.submitButton.disabled = true;
            setStatus(
                t('El documento no está disponible para este pedido.'),
                'error'
            );
            return;
        }

        if (!getSelectedCapability()) {
            state.submitButton.disabled = true;
            setStatus(
                t('No hay canales documentales disponibles.'),
                'error'
            );
            return;
        }

        setStatus('', '');

        if (
            state.selectedChannel === 'email' &&
            !hasCustomerEmail
        ) {
            window.setTimeout(() => state.emailInput.focus(), 0);
        }
    }

    async function loadCapabilities() {
        try {
            const payload = await requestJson(
                getActionsEndpoint(state.currentContext),
                { method: 'GET' }
            );
            populateFromCapabilities(payload);
        } catch (error) {
            state.submitButton.disabled = true;
            setStatus(
                error instanceof Error
                    ? error.message
                    : t('No se ha podido cargar el Centro documental.'),
                'error'
            );
        }
    }

    function openPlaceholder(title) {
        const popup = window.open('about:blank', '_blank');

        if (!popup) {
            return null;
        }

        try {
            popup.opener = null;
            popup.document.title = title;
            popup.document.body.style.fontFamily = 'sans-serif';
            popup.document.body.style.padding = '24px';
            popup.document.body.textContent = title;
        } catch (error) {
            // The blank window may already have navigated.
        }

        return popup;
    }

    function closePopup(popup) {
        if (!popup || popup.closed) {
            return;
        }

        try {
            popup.close();
        } catch (error) {
            // Ignore cross-origin popup cleanup failures.
        }
    }

    function navigatePopup(popup, url) {
        if (!popup || popup.closed || !url) {
            return false;
        }

        try {
            popup.location.replace(url);
            return true;
        } catch (error) {
            return false;
        }
    }

    function prepareWhatsAppWindows() {
        return {
            document: openPlaceholder(t('Preparando factura PDF…')),
            channel: openPlaceholder(t('Preparando WhatsApp…')),
        };
    }

    function validateSelectedChannel() {
        if (state.selectedChannel === 'email') {
            syncEmailField();
            return state.emailInput.reportValidity();
        }

        if (state.selectedChannel === 'whatsapp') {
            syncPhoneField();
            return state.phoneInput.reportValidity();
        }

        setStatus(t('Selecciona un canal disponible.'), 'error');
        return false;
    }

    function getRequestOptions() {
        if (state.selectedChannel === 'email') {
            return {
                use_context_recipient:
                    state.useCustomerEmail.checked,
                recipient: state.useCustomerEmail.checked
                    ? ''
                    : state.emailInput.value.trim(),
            };
        }

        return {
            use_context_phone: state.useCustomerPhone.checked,
            phone: state.useCustomerPhone.checked
                ? ''
                : state.phoneInput.value.trim(),
        };
    }

    async function submit(event) {
        event.preventDefault();

        if (
            state.sending ||
            !state.currentContext ||
            !getSelectedCapability()
        ) {
            return;
        }

        if (!validateSelectedChannel()) {
            return;
        }

        const capability = getSelectedCapability();
        const isWhatsApp = state.selectedChannel === 'whatsapp';
        const isHandoff =
            isWhatsApp && capability?.mode === 'handoff';
        const popups = isHandoff
            ? prepareWhatsAppWindows()
            : { document: null, channel: null };

        setSending(true);
        clearHandoffLinks();
        setStatus(
            isHandoff
                ? 'Preparando la factura y WhatsApp…'
                : t('Enviando el documento…'),
            'info'
        );

        const body = {
            action: 'deliver',
            channel: state.selectedChannel,
            options: getRequestOptions(),
            idempotency_key: state.idempotencyKey,
        };

        try {
            const payload = await requestJson(
                getActionsEndpoint(state.currentContext),
                {
                    method: 'POST',
                    body: JSON.stringify(body),
                }
            );

            if (isHandoff) {
                const links = payload?.metadata?.links || {};
                const opened = {
                    document: navigatePopup(
                        popups.document,
                        String(links.document || '')
                    ),
                    channel: navigatePopup(
                        popups.channel,
                        String(links.channel || '')
                    ),
                };

                if (!opened.document) {
                    closePopup(popups.document);
                }

                if (!opened.channel) {
                    closePopup(popups.channel);
                }

                renderHandoffLinks(links, opened);
                setStatus(
                    payload?.message ||
                        t('Factura y WhatsApp preparados. Adjunta el PDF y pulsa enviar.'),
                    'success'
                );
            } else {
                setStatus(
                    payload?.message ||
                        t('Factura enviada correctamente.'),
                    'success'
                );
            }

            state.idempotencyKey = createIdempotencyKey();
        } catch (error) {
            closePopup(popups.document);
            closePopup(popups.channel);
            setStatus(
                error instanceof Error
                    ? error.message
                    : t('No se ha podido completar la entrega.'),
                'error'
            );
        } finally {
            setSending(false);
        }
    }

    function close() {
        if (!state.root || state.sending) {
            return;
        }

        state.abortController?.abort();
        state.root.hidden = true;
        state.root.setAttribute('aria-hidden', 'true');
        document.documentElement.classList.remove(
            'd360-document-center-open'
        );

        if (state.previousFocus instanceof HTMLElement) {
            state.previousFocus.focus();
        }

        state.currentContext = null;
        state.previousFocus = null;
    }

    function trapFocus(event) {
        if (event.key !== 'Tab' || state.root.hidden) {
            return;
        }

        const focusable = Array.from(
            state.dialog.querySelectorAll(
                'button:not([disabled]), input:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])'
            )
        ).filter(element => !element.hidden);

        if (!focusable.length) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (
            !event.shiftKey &&
            document.activeElement === last
        ) {
            event.preventDefault();
            first.focus();
        }
    }

    function buildEmailForm() {
        const wrapper = createElement(
            'div',
            'd360-document-center__channel-form'
        );
        wrapper.hidden = true;

        const field = createElement(
            'div',
            'd360-document-center__field'
        );
        const label = createElement(
            'label',
            'd360-document-center__label',
            t('Correo electrónico')
        );
        label.htmlFor = 'd360-document-center-email';
        const input = createElement(
            'input',
            'd360-document-center__input'
        );
        input.id = 'd360-document-center-email';
        input.name = 'recipient';
        input.type = 'email';
        input.autocomplete = 'email';
        input.required = true;
        input.placeholder = t('cliente@ejemplo.com');
        field.append(label, input);

        const checkboxLabel = createElement(
            'label',
            'd360-document-center__checkbox'
        );
        const checkbox = createElement(
            'input',
            'd360-document-center__checkbox-input'
        );
        checkbox.type = 'checkbox';
        checkbox.name = 'use_customer_email';
        const checkboxText = createElement(
            'span',
            'd360-document-center__checkbox-text',
            t('Utilizar el email del cliente')
        );
        checkboxLabel.append(checkbox, checkboxText);

        const hint = createElement(
            'p',
            'd360-document-center__hint'
        );
        wrapper.append(field, checkboxLabel, hint);

        state.emailForm = wrapper;
        state.emailInput = input;
        state.useCustomerEmail = checkbox;
        state.useCustomerEmailLabel = checkboxLabel;
        state.emailHint = hint;

        checkbox.addEventListener('change', syncEmailField);
        return wrapper;
    }

    function buildWhatsAppForm() {
        const wrapper = createElement(
            'div',
            'd360-document-center__channel-form'
        );
        wrapper.hidden = true;

        const field = createElement(
            'div',
            'd360-document-center__field'
        );
        const label = createElement(
            'label',
            'd360-document-center__label',
            t('Teléfono de WhatsApp')
        );
        label.htmlFor = 'd360-document-center-phone';
        const input = createElement(
            'input',
            'd360-document-center__input'
        );
        input.id = 'd360-document-center-phone';
        input.name = 'phone';
        input.type = 'tel';
        input.autocomplete = 'tel';
        input.required = true;
        input.placeholder = '+34 600 111 222';
        field.append(label, input);

        const checkboxLabel = createElement(
            'label',
            'd360-document-center__checkbox'
        );
        const checkbox = createElement(
            'input',
            'd360-document-center__checkbox-input'
        );
        checkbox.type = 'checkbox';
        checkbox.name = 'use_customer_phone';
        const checkboxText = createElement(
            'span',
            'd360-document-center__checkbox-text',
            t('Utilizar el teléfono del pedido')
        );
        checkboxLabel.append(checkbox, checkboxText);

        const hint = createElement(
            'p',
            'd360-document-center__hint'
        );
        const notice = createElement(
            'p',
            'd360-document-center__notice'
        );
        notice.textContent =
            t('Se abrirán la factura y la conversación. WhatsApp no permite adjuntar el PDF automáticamente: arrástralo o selecciónalo y pulsa enviar.');

        wrapper.append(field, checkboxLabel, hint, notice);

        state.whatsappForm = wrapper;
        state.phoneInput = input;
        state.useCustomerPhone = checkbox;
        state.useCustomerPhoneLabel = checkboxLabel;
        state.phoneHint = hint;
        state.whatsappNotice = notice;

        checkbox.addEventListener('change', syncPhoneField);
        return wrapper;
    }

    function buildModal() {
        if (state.root) {
            return;
        }

        const root = createElement(
            'div',
            'd360-document-center'
        );
        root.hidden = true;
        root.setAttribute('aria-hidden', 'true');

        const backdrop = createElement(
            'div',
            'd360-document-center__backdrop'
        );
        const dialog = createElement(
            'section',
            'd360-document-center__dialog'
        );
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute(
            'aria-labelledby',
            'd360-document-center-title'
        );

        const header = createElement(
            'header',
            'd360-document-center__header'
        );
        const title = createElement(
            'h2',
            'd360-document-center__title',
            t('Centro documental')
        );
        title.id = 'd360-document-center-title';
        const closeButton = createElement(
            'button',
            'd360-document-center__close',
            '×'
        );
        closeButton.type = 'button';
        closeButton.setAttribute('aria-label', t('Cerrar'));
        header.append(title, closeButton);

        const form = createElement(
            'form',
            'd360-document-center__form'
        );
        form.noValidate = false;

        const documentBlock = createElement(
            'div',
            'd360-document-center__document'
        );
        const documentIcon = createElement(
            'span',
            'd360-document-center__document-icon',
            '📄'
        );
        documentIcon.setAttribute('aria-hidden', 'true');
        const documentContent = createElement(
            'span',
            'd360-document-center__document-content'
        );
        const documentCaption = createElement(
            'small',
            'd360-document-center__document-caption',
            t('Documento actual')
        );
        const documentLabel = createElement(
            'strong',
            'd360-document-center__document-name',
            t('Factura')
        );
        documentContent.append(documentCaption, documentLabel);
        documentBlock.append(documentIcon, documentContent);

        const channelFieldset = createElement(
            'fieldset',
            'd360-document-center__fieldset'
        );
        const channelLegend = createElement(
            'legend',
            'd360-document-center__legend',
            t('Canales')
        );
        const channelList = createElement(
            'div',
            'd360-document-center__channel-list'
        );
        channelFieldset.append(channelLegend, channelList);

        const emailForm = buildEmailForm();
        const whatsappForm = buildWhatsAppForm();

        const status = createElement(
            'div',
            'd360-document-center__status'
        );
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.hidden = true;

        const handoffLinks = createElement(
            'div',
            'd360-document-center__handoff-links'
        );
        handoffLinks.hidden = true;

        const actions = createElement(
            'div',
            'd360-document-center__actions'
        );
        const cancelButton = createElement(
            'button',
            'd360-document-center__button d360-document-center__button--secondary',
            t('Cancelar')
        );
        cancelButton.type = 'button';
        const submitButton = createElement(
            'button',
            'd360-document-center__button d360-document-center__button--primary',
            t('Enviar')
        );
        submitButton.type = 'submit';
        actions.append(cancelButton, submitButton);

        form.append(
            documentBlock,
            channelFieldset,
            emailForm,
            whatsappForm,
            status,
            handoffLinks,
            actions
        );
        dialog.append(header, form);
        root.append(backdrop, dialog);
        document.body.appendChild(root);

        state.root = root;
        state.dialog = dialog;
        state.closeButton = closeButton;
        state.form = form;
        state.documentLabel = documentLabel;
        state.channelList = channelList;
        state.cancelButton = cancelButton;
        state.submitButton = submitButton;
        state.status = status;
        state.handoffLinks = handoffLinks;

        form.addEventListener('submit', event => {
            void submit(event);
        });
        closeButton.addEventListener('click', close);
        cancelButton.addEventListener('click', close);
        backdrop.addEventListener('click', close);
        root.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                close();
                return;
            }

            trapFocus(event);
        });
    }

    async function open(context) {
        const contextId = Number.parseInt(
            String(context?.contextId || ''),
            10
        );

        if (!Number.isSafeInteger(contextId) || contextId <= 0) {
            window.alert(
                t('No se ha podido identificar el pedido.')
            );
            return;
        }

        buildModal();

        state.previousFocus =
            context.trigger instanceof HTMLElement
                ? context.trigger
                : document.activeElement;
        state.currentContext = {
            contextType: String(
                context.contextType || 'woocommerce_order'
            ),
            contextId,
            documentType: String(
                context.documentType || 'invoice'
            ),
        };

        resetForm();
        state.root.hidden = false;
        state.root.setAttribute('aria-hidden', 'false');
        document.documentElement.classList.add(
            'd360-document-center-open'
        );
        state.closeButton.focus();

        await loadCapabilities();
    }

    window.D360DocumentCenter = Object.freeze({
        open,
        close,
    });
})();
