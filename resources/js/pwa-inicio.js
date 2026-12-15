export function crearInicioPwa(cuenta, entorno = window) {
    const clave = `hubdigital:pwa-inicio:${cuenta}`;
    let omitidas = [];
    try { omitidas = (entorno.localStorage.getItem(clave) ?? '').split(','); } catch { /* Guardar en memoria. */ }

    return {
        oferta: '',
        estado: '',
        mensaje: '',
        ocupada: false,

        async init() {
            const movil = entorno.matchMedia('(max-width: 767px), (pointer: coarse)').matches;
            if (!movil && !entorno.hubPwaInstall?.guiaIphone) return;
            this.consultar(await entorno.hubPwaNotifications.status());
        },

        consultar({ status }) {
            const oferta = status === 'disabled' ? 'avisos' : status === 'install-required' && entorno.hubPwaInstall?.guiaIphone ? 'instalar' : '';
            this.oferta = omitidas.includes(oferta) ? '' : oferta;
            this.estado = status;
        },

        omitir() {
            omitidas.push(this.oferta);
            try { entorno.localStorage.setItem(clave, omitidas.filter(Boolean).join(',')); } catch { /* Mantener la elección en memoria. */ }
            this.oferta = '';
        },

        async activar() {
            if (this.ocupada) return;
            this.ocupada = true;
            this.mensaje = '';
            try {
                const resultado = await entorno.hubPwaNotifications.enable();
                this.estado = resultado.status;
                this.mensaje = resultado.message ?? '';
                if (this.estado === 'enabled') this.oferta = '';
            } finally { this.ocupada = false; }
        },
    };
}
