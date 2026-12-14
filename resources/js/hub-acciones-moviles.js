const telefono = window.matchMedia('(max-width: 767px)');

window.hubHojaAccionMovil = () => ({
    ajustar: null,

    init() {
        this.ajustar = () => this.ajustarAlTeclado();
        window.visualViewport?.addEventListener('resize', this.ajustar);
        window.visualViewport?.addEventListener('scroll', this.ajustar);
        this.sincronizar();
    },

    destroy() {
        window.visualViewport?.removeEventListener('resize', this.ajustar);
        window.visualViewport?.removeEventListener('scroll', this.ajustar);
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
        this.ajustarAlTeclado();
        this.$refs.accionTitulo.focus({preventScroll: true});
    },

    ajustarAlTeclado() {
        const viewport = window.visualViewport;
        if (!viewport || !this.$el.matches(':modal')) return;
        this.$el.style.setProperty('--hub-alto-visible', `${viewport.height}px`);
        const espacioInferior = Math.max(0, innerHeight - viewport.height - viewport.offsetTop);
        this.$el.style.setProperty('--hub-teclado', `${espacioInferior}px`);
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
