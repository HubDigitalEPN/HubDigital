const telefono = window.matchMedia('(max-width: 767px)');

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
