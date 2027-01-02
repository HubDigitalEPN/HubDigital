// El editor abre con los valores del paso Datos. Solo Guardar envía los cambios.
export function crearEditorDatoDeposito() {
    return {
        get campoActivo() { return this.$wire.campoEditorManual; },
        get cantidad() { return ['N.º Individuos', 'N.º Morfoespecies', 'N.º Lotes'].includes(this.campoActivo); },
        get lista() { return ['Cargo', 'Institución', 'Grupo Animal', 'Provincia', 'Localidad'].includes(this.campoActivo); },
        abrirDato(campo, valor) {
            this.$wire.$set('campoEditorManual', campo, false);
            this.$wire.$set('valorEditorManual', String(valor ?? ''), false);
            this.$wire.$set('localidadEspecifica', '', false);
            this.$nextTick(() => {
                this.$flux.modal('editar-dato-deposito').show();
                requestAnimationFrame(() => {
                    const editor = document.getElementById('editor-dato-deposito');
                    editor?.querySelector('.hub-lov-trigger, input:not([type=hidden])')?.focus({preventScroll: true});
                });
            });
        },
    };
}

export function crearAsistenteMovible() {
    let inicio = null;
    return {
        x: 0, y: 0, moviendo: false,
        ubicar(x, y) {
            const dialogo = this.$el.closest('dialog');
            if (!dialogo?.open) return;
            const caja = dialogo.getBoundingClientRect();
            const izquierda = caja.left - this.x, arriba = caja.top - this.y;
            this.x = Math.max(8 - izquierda, Math.min(innerWidth - caja.width - izquierda - 8, x));
            this.y = Math.max(8 - arriba, Math.min(innerHeight - caja.height - arriba - 8, y));
            dialogo.style.translate = this.x + 'px ' + this.y + 'px';
        },
        iniciar(evento) {
            if (evento.button !== 0 || !evento.isPrimary || evento.target.closest('button, a, input')) return;
            evento.currentTarget.setPointerCapture(evento.pointerId);
            inicio = {id: evento.pointerId, x: evento.clientX - this.x, y: evento.clientY - this.y};
            this.moviendo = true;
        },
        mover(evento) {
            if (inicio?.id === evento.pointerId) this.ubicar(evento.clientX - inicio.x, evento.clientY - inicio.y);
        },
        terminar(evento) {
            if (inicio?.id !== evento.pointerId) return;
            inicio = null;
            this.moviendo = false;
        },
        teclado(evento) {
            if (evento.target !== evento.currentTarget) return;
            const paso = {ArrowLeft: [-16, 0], ArrowRight: [16, 0], ArrowUp: [0, -16], ArrowDown: [0, 16]}[evento.key];
            if (!paso && evento.key !== 'Home') return;
            evento.preventDefault();
            if (!paso) this.ubicar(0, 0);
            else this.ubicar(this.x + paso[0], this.y + paso[1]);
        },
    };
}
