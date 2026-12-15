const TRAY_ID = 'hub-in-app-toast-tray';
export const NOTIFICATION_DURATION = 4000;
const rendered = new WeakMap();
const recent = new Map();
let scheduled = false;
const alertasMoviles = [];
const tiposAlerta = {
    error: ['Error', 'M12 8v5m0 3h.01 M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20'],
    warning: ['Advertencia', 'M10.25 4a2 2 0 0 1 3.5 0l8 14a2 2 0 0 1-1.75 3H4a2 2 0 0 1-1.75-3z M12 9v4m0 4h.01'],
    success: ['Completado', 'M7 12l3.4 3.4L17 9 M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20'],
    info: ['Aviso', 'M12 11v5m0-9h.01 M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20'],
};

function mostrarAlertaMovil({ type, text, title, action, onAction }) {
    const dialogo = document.createElement('dialog');
    dialogo.className = 'hub-alerta-movil';
    dialogo.dataset.variant = type;
    dialogo.setAttribute('role', ['error', 'warning'].includes(type) ? 'alertdialog' : 'dialog');
    const [titulo, trazo] = tiposAlerta[type];
    const icono = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icono.setAttribute('viewBox', '0 0 24 24');
    icono.setAttribute('aria-hidden', 'true');
    const ruta = document.createElementNS(icono.namespaceURI, 'path');
    ruta.setAttribute('d', trazo);
    icono.append(ruta);
    const cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.className = 'hub-alerta-movil__cerrar';
    cerrar.setAttribute('aria-label', 'Cerrar aviso');
    cerrar.autofocus = true;
    cerrar.textContent = '×';
    cerrar.addEventListener('click', () => dialogo.close());
    const encabezado = document.createElement('h2');
    encabezado.textContent = title || titulo;
    const contenido = document.createElement('p');
    contenido.textContent = text;
    dialogo.setAttribute('aria-label', encabezado.textContent);
    contenido.id = 'hub-alerta-movil-texto';
    dialogo.setAttribute('aria-describedby', contenido.id);
    dialogo.append(cerrar, icono, encabezado, contenido);
    if (action && typeof onAction === 'function') {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'hub-alerta-movil__accion';
        boton.textContent = action;
        boton.addEventListener('click', () => { dialogo.close(); onAction(); });
        dialogo.append(boton);
    }
    dialogo.addEventListener('close', () => {
        dialogo.remove();
        if (alertasMoviles[0] !== dialogo) return;
        alertasMoviles.shift();
        if (alertasMoviles.length) abrirSiguienteAlerta();
    }, { once: true });
    alertasMoviles.push(dialogo);
    if (alertasMoviles.length === 1) abrirSiguienteAlerta();
    return dialogo;
}

function abrirSiguienteAlerta() {
    const dialogo = alertasMoviles[0];
    document.body.append(dialogo);
    dialogo.showModal();
}

export function showNotification({ message, title, variant = 'info', id, action, onAction } = {}) {
    const text = typeof message === 'string' ? message.trim() : '';
    if (!text) return null;
    const type = ({ danger: 'error', error: 'error', warning: 'warning', success: 'success' })[variant] || 'info';
    const key = `${type}:${text}`;
    if (!id && Date.now() - (recent.get(key) || 0) < 500) return null;
    recent.set(key, Date.now());
    for (const [previous, time] of recent) if (Date.now() - time > NOTIFICATION_DURATION) recent.delete(previous);
    // Los avisos de bandeja con identidad se deduplican con Web Push.
    // Los mensajes de la interfaz móvil requieren un cierre explícito.
    if (window.matchMedia?.('(max-width: 767px)')?.matches && (!id || type === 'error' || type === 'warning')) {
        return mostrarAlertaMovil({ type, text, title, action, onAction });
    }
    let tray = document.getElementById(TRAY_ID);
    if (!tray) {
        tray = document.createElement('div');
        tray.id = TRAY_ID;
        tray.className = 'hub-in-app-toast-tray';
        tray.setAttribute('popover', 'manual');
        tray.setAttribute('aria-label', 'Notificaciones');
        document.body.append(tray);
    }
    if (id) tray.querySelector(`[data-hub-in-app-toast-id="${CSS.escape(id)}"]`)?.remove();
    const toast = document.createElement('aside');
    toast.className = 'hub-in-app-toast';
    toast.dataset.variant = type;
    if (id) toast.dataset.hubInAppToastId = id;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.setAttribute('aria-atomic', 'true');
    const content = document.createElement('div');
    content.className = 'hub-in-app-toast__content';
    const heading = document.createElement('p');
    heading.className = 'hub-in-app-toast__title';
    heading.textContent = title || ({ error: 'Error', warning: 'Atención', success: 'Completado', info: 'Aviso' })[type];
    const body = document.createElement('p');
    body.className = 'hub-in-app-toast__message';
    body.textContent = text;
    content.append(heading, body);
    if (action && typeof onAction === 'function') {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'hub-in-app-toast__action';
        button.textContent = action;
        button.addEventListener('click', onAction);
        content.append(button);
    }
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'hub-in-app-toast__close';
    close.setAttribute('aria-label', 'Cerrar notificación');
    close.textContent = '×';
    let timer;
    const dismiss = () => { clearTimeout(timer); toast.remove(); };
    const readingTime = Math.max(NOTIFICATION_DURATION, 1000 + text.split(/\s+/u).length * 300);
    const start = () => { clearTimeout(timer); timer = window.setTimeout(dismiss, readingTime); };
    close.addEventListener('click', dismiss);
    // Permite leer o usar una acción sin que desaparezca bajo el puntero o el foco.
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.addEventListener('mouseleave', start);
    toast.addEventListener('focusin', () => clearTimeout(timer));
    toast.addEventListener('focusout', start);
    toast.append(content, close);
    tray.append(toast);
    if (typeof tray.showPopover === 'function') {
        if (tray.matches(':popover-open')) tray.hidePopover();
        tray.showPopover();
    }
    start();
    return toast;
}

function scanFeedback() {
    scheduled = false;
    const errors = [];
    document.querySelectorAll('[data-hub-feedback], [data-flux-error], [role="alert"]').forEach(source => {
        if (source.closest('.hub-in-app-toast, [data-hub-notification-root]')) return;
        // Las confirmaciones y los resultados con controles propios conservan sus acciones.
        if (source.querySelector('button, a, input, select, textarea, [role="button"]')) return;
        // Captura e importación necesitan conservar el motivo junto al campo.
        // La opción es explícita: el resto mantiene sus avisos habituales.
        if (source.closest('[data-hub-inline-feedback]')) {
            // innerText fuerza un layout por cada campo tras el morph de Livewire.
            // El texto del error no depende de su estado visual ni de su geometría.
            const message = (source.textContent || '').replace(/\s+/g, ' ').trim();
            const ocultar = !message;
            if (source.hidden !== ocultar) source.hidden = ocultar;
            rendered.delete(source);
            return;
        }
        const message = (source.innerText || source.textContent || '').replace(/\s+/g, ' ').trim();
        if (rendered.has(source) && rendered.get(source) !== message) source.hidden = false;
        if (!message || !source.getClientRects().length || getComputedStyle(source).visibility === 'hidden') return;
        rendered.set(source, message);
        const variant = source.dataset.hubFeedback || (source.matches('[data-flux-error], [role="alert"]') ? 'error' : 'info');
        source.hidden = true;
        if (variant === 'error' || variant === 'danger') errors.push(message);
        else showNotification({ message, variant });
    });
    if (errors.length) showNotification({ message: [...new Set(errors)].join('\n'), variant: 'error' });
}

function scheduleFeedback() {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(scanFeedback);
}

export function bootNotifications(livewire) {
    window.hubNotify = showNotification;
    for (const event of ['show-toast', 'toast', 'domain-error']) {
        window.addEventListener(event, notice => {
            if (!notice.detail?.message && !notice.detail?.text) return;
            notice.stopImmediatePropagation();
            showNotification({ ...notice.detail, message: notice.detail.message || notice.detail.text, variant: event === 'domain-error' ? 'error' : notice.detail.variant || 'info' });
        }, true);
    }
    livewire?.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            preventDefault();
            const message = ({
                0: 'No se pudo conectar con el servidor.',
                403: 'No tienes permiso para realizar esta acción.',
                419: 'La sesión ha caducado. Recarga la página para continuar.',
                429: 'Hay demasiadas solicitudes. Inténtalo de nuevo en unos momentos.',
            })[status] || 'No se pudo completar la operación. Inténtalo de nuevo.';
            showNotification({ message, variant: 'error', ...(status === 419 ? { action: 'Recargar página', onAction: () => location.reload() } : {}) });
        });
    });
    document.addEventListener('livewire:navigating', () => {
        for (const alerta of alertasMoviles.splice(0)) alerta.remove();
    });
    document.addEventListener('livewire:navigated', scheduleFeedback);
    document.addEventListener('livewire:initialized', scheduleFeedback);
    const observe = () => {
        new MutationObserver(scheduleFeedback).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'data-hub-feedback'] });
        scheduleFeedback();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observe, { once: true });
    else observe();
}
