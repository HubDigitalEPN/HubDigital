export function crearEscanerIngreso() {
    let flujo;
    let temporizador;
    let sesion = 0;

    function cerrar() {
        sesion++;
        clearTimeout(temporizador);
        flujo?.getTracks().forEach(pista => pista.stop());
        flujo = null;
    }

    return {
        activo: false,
        mensaje: '',
        error(mensaje) {
            if (window.matchMedia('(max-width: 767px)').matches && window.hubNotify) {
                window.hubNotify({ variant: 'error', title: 'Escáner QR', message: mensaje });
            } else {
                this.mensaje = mensaje;
            }
        },
        async iniciar() {
            if (this.activo) return;
            if (!navigator.mediaDevices?.getUserMedia) {
                this.error('La cámara no está disponible. Abre la app en un teléfono con cámara.');
                return;
            }
            this.activo = true;
            this.mensaje = '';
            const actual = ++sesion;
            const listo = window.hubEsperaMovil?.('Abriendo la cámara…');
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                if (actual !== sesion) {
                    stream.getTracks().forEach(pista => pista.stop());
                    return;
                }
                flujo = stream;
                const video = this.$refs.camara;
                video.srcObject = flujo;
                await video.play();
                const { default: leerQr } = await import('jsqr');
                listo?.();
                const canvas = document.createElement('canvas');
                const contexto = canvas.getContext('2d', { willReadFrequently: true });
                const limite = Date.now() + 60000;
                const leer = async () => {
                    if (actual !== sesion) return;
                    if (Date.now() > limite) {
                        this.cerrar();
                        this.error('No se pudo leer el QR. Centra el código y vuelve a escanear.');
                        return;
                    }
                    if (video.videoWidth) {
                        const escala = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
                        canvas.width = Math.round(video.videoWidth * escala);
                        canvas.height = Math.round(video.videoHeight * escala);
                        contexto.drawImage(video, 0, 0, canvas.width, canvas.height);
                        const imagen = contexto.getImageData(0, 0, canvas.width, canvas.height);
                        const qr = leerQr(imagen.data, imagen.width, imagen.height, { inversionAttempts: 'dontInvert' });
                        if (qr?.data) {
                            this.cerrar();
                            this.$wire.codigoQr = qr.data;
                            const terminar = window.hubEsperaMovil?.('Abriendo el lote…');
                            try { await this.$wire.abrirPorCodigo(); }
                            finally { terminar?.(); }
                            return;
                        }
                    }
                    temporizador = setTimeout(leer, 200);
                };
                await leer();
            } catch {
                if (actual !== sesion) return;
                this.cerrar();
                this.error('No se pudo abrir la cámara. Revisa el permiso de cámara y vuelve a intentarlo.');
            } finally { listo?.(); }
        },
        cerrar() {
            cerrar();
            this.activo = false;
            if (this.$refs.camara) this.$refs.camara.srcObject = null;
        },
        destroy() {
            cerrar();
        },
    };
}
