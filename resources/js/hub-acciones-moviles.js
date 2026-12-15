const telefono = window.matchMedia('(max-width: 767px)');

// Sólo las operaciones iniciadas por el usuario deben ocupar la pantalla.
// Varias peticiones pueden solaparse, por ejemplo al cambiar de rol y navegar.
export function iniciarEsperaMovil(livewire) {
    const pendientes = new Map();
    const ocupados = new Map();
    let dialogo, mostrar, limite;
    const cerrar = () => {
        clearTimeout(mostrar);
        clearTimeout(limite);
        pendientes.clear();
        ocupados.clear();
        dialogo?.close();
        dialogo?.remove();
        dialogo = null;
    };
    function presentar() {
        if (!pendientes.size || dialogo || !telefono.matches || document.querySelector('.hub-alerta-movil[open]')) return;
        dialogo = document.createElement('dialog');
        dialogo.className = 'hub-espera-movil';
        dialogo.setAttribute('aria-label', pendientes.values().next().value);
        dialogo.setAttribute('aria-busy', 'true');
        dialogo.textContent = pendientes.values().next().value;
        dialogo.addEventListener('cancel', evento => evento.preventDefault());
        document.body.append(dialogo);
        dialogo.showModal();
    }
    function iniciar(mensaje = 'Procesando…', inmediata = false) {
        if (!telefono.matches) return () => {};
        const clave = Symbol();
        pendientes.set(clave, mensaje);
        if (pendientes.size === 1) {
            mostrar = setTimeout(presentar, 280);
            limite = setTimeout(() => {
                cerrar();
                window.hubNotify?.({ variant: 'warning', message: 'La operación está tardando más de lo esperado. Comprueba el resultado antes de repetirla.' });
            }, 30000);
        }
        if (inmediata) presentar();
        return () => { if (pendientes.delete(clave) && !pendientes.size) cerrar(); };
    }
    window.hubEsperaMovil = iniciar;
    const duplicado = evento => {
        if (!pendientes.size || !evento.isTrusted || evento.target.closest('.hub-alerta-movil')) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
    };
    document.addEventListener('click', duplicado, true);
    document.addEventListener('submit', duplicado, true);
    document.addEventListener('submit', evento => {
        const form = evento.target;
        if (!telefono.matches || evento.defaultPrevented || form.method === 'dialog' || form.target && form.target !== '_self') return;
        const salir = form.querySelector('[data-hub-logout-movil]');
        if (salir || !form.hasAttribute('wire:submit')) iniciar(salir ? 'Cerrando sesión…' : 'Enviando…', !!salir);
    });
    document.addEventListener('livewire:navigate', evento => {
        queueMicrotask(() => { if (!evento.defaultPrevented) iniciar('Abriendo…'); });
    });
    document.addEventListener('click', evento => {
        const link = evento.target.closest('a[href]');
        if (!telefono.matches || !link || evento.defaultPrevented || evento.metaKey || evento.ctrlKey || evento.shiftKey
            || link.origin !== location.origin || link.target && link.target !== '_self' || link.hasAttribute('download')
            || link.hasAttribute('wire:navigate') || link.hash || /descargar|descarga|exportar|documento|\.pdf$/i.test(link.pathname)) return;
        iniciar('Abriendo…');
    });
    livewire.interceptMessage(({ message, onSend, onFinish }) => {
        let terminar;
        onSend(() => {
            if (!telefono.matches) return;
            for (const accion of message.actions) {
                const origen = accion.origin;
                if (!origen || !['click', 'submit'].includes(origen.directive?.value)) continue;
                const rol = !!origen.el.closest('[data-hub-roles]');
                terminar = iniciar(rol ? 'Cambiando de rol…' : 'Procesando…', rol);
                break;
            }
        });
        onFinish(() => terminar?.());
    });
    // Formularios asíncronos, diálogos de firma y otros controles que indican su propia actividad.
    new MutationObserver(cambios => {
        if (!telefono.matches) return;
        for (const { target } of cambios) {
            if (!target.matches('button, form, dialog:not(.hub-espera-movil), [role="button"]')) continue;
            if (target.getAttribute('aria-busy') === 'true' && target.isConnected && target.getClientRects().length) {
                if (!ocupados.has(target)) ocupados.set(target, iniciar(target.id === 'hub-login-form' ? 'Iniciando sesión…' : 'Procesando…'));
            } else {
                ocupados.get(target)?.();
                ocupados.delete(target);
            }
        }
    }).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['aria-busy'] });
    for (const evento of ['livewire:navigating', 'livewire:navigated']) document.addEventListener(evento, cerrar);
    window.addEventListener('pagehide', cerrar);
    window.addEventListener('pageshow', cerrar);
    telefono.addEventListener('change', cerrar);
}

function ajustarAreaMovil() {
    const raiz = document.documentElement;
    const viewport = window.visualViewport;

    if (!telefono.matches || !document.body?.classList.contains('hub-sistema') || !viewport || Math.abs(viewport.scale - 1) > 0.05) {
        raiz.style.removeProperty('--hub-alto-visible');
        raiz.style.removeProperty('--hub-teclado');
        return;
    }

    raiz.style.setProperty('--hub-alto-visible', `${viewport.height}px`);
    const espacioInferior = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop);
    raiz.style.setProperty('--hub-teclado', `${espacioInferior}px`);
}

window.visualViewport?.addEventListener('resize', ajustarAreaMovil);
window.visualViewport?.addEventListener('scroll', ajustarAreaMovil);
telefono.addEventListener('change', ajustarAreaMovil);
document.addEventListener('livewire:navigated', ajustarAreaMovil);
ajustarAreaMovil();

window.hubHojaAccionMovil = () => ({
    init() {
        this.sincronizar();
    },

    sincronizar() {
        if (telefono.matches) {
            if (this.$el.open && !this.$el.matches(':modal')) this.$el.close();
        } else {
            if (this.$el.matches(':modal')) this.$el.close();
            if (!this.$el.open) this.$el.show();
        }
    },

    abrir() {
        if (!telefono.matches || this.$el.open) return;
        this.$el.showModal();
        ajustarAreaMovil();
        this.$refs.accionTitulo.focus({preventScroll: true});
    },
});

window.hubEditorActaMovil = () => ({
    paso: 1,
    pasos: ['Destinatario', 'Texto del acta', 'Material recibido', 'Origen y nota'],

    cambiarPaso(paso) {
        this.paso = paso;
        this.$nextTick(() => {
            this.$refs.editorContenido.scrollTop = 0;
            this.$refs.editorPaso.focus({preventScroll: true});
        });
    },

    avanzar() {
        const invalido = this.$el.querySelector(`[data-paso-borrador="${this.paso}"] :invalid`);
        if (invalido) invalido.reportValidity();
        else this.cambiarPaso(this.paso + 1);
    },

    mostrarCampoInvalido(campo) {
        const seccion = campo.closest('[data-paso-borrador]');
        if (!telefono.matches || !seccion || Number(seccion.dataset.pasoBorrador) === this.paso) return;
        this.paso = Number(seccion.dataset.pasoBorrador);
        this.$nextTick(() => campo.focus());
    },
});
