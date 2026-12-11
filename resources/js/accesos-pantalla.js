const regiones = 'section,fieldset,details,[role=region],[data-acceso-seccion]';
const acciones = 'button,a[href],input[type=submit],input[type=button],[role=button],[role=menuitem]';
const enrutar = (valor) => valor?.replaceAll(/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}|\b\d{4,}\b/gi, '{id}');

const atributoWire = (elemento, nombre) => Array.from(elemento.attributes).find(
    atributo => atributo.name === nombre || atributo.name.startsWith(nombre + '.'),
)?.value;

function rutaElemento(elemento, raiz) {
    const partes = [];
    while (elemento && elemento !== raiz) {
        if (elemento.id && !elemento.id.match(/\d{3,}/)) {
            partes.unshift('#' + elemento.id);
            break;
        }
        const hermanos = Array.from(elemento.parentElement?.children ?? []).filter(hijo => hijo.tagName === elemento.tagName);
        partes.unshift(elemento.localName + ':' + hermanos.indexOf(elemento));
        elemento = elemento.parentElement;
    }
    return partes.join('/');
}

async function listarControles(raiz) {
    const elementos = Array.from(raiz.querySelectorAll(regiones + ',' + acciones));
    return Promise.all(elementos.map(async nodo => {
        const esRegion = nodo.matches(regiones);
        const wire = atributoWire(nodo, 'wire:click') ?? (nodo.matches('button[type=submit], input[type=submit]') && nodo.form
            ? atributoWire(nodo.form, 'wire:submit') : null);
        const metodo = wire?.match(/^([A-Za-z]\w*)(?:\(|$)/)?.[1] ?? null;
        const identidad = nodo.dataset.permisoElemento ?? nodo.dataset.disposicionId ?? (esRegion ? null : enrutar(wire ?? nodo.getAttribute('href'))) ?? rutaElemento(nodo, raiz);
        const firma = await crypto.subtle.digest('SHA-256', new TextEncoder().encode((esRegion ? 'seccion:' : 'control:') + identidad));
        const clave = 'ui:' + Array.from(new Uint8Array(firma).slice(0, 16), v => v.toString(16).padStart(2, '0')).join('');
        const rotulo = nodo.getAttribute('aria-label') ?? nodo.getAttribute('title')
            ?? (esRegion ? nodo.querySelector('h1,h2,h3,h4,legend,summary,[role=heading]')?.textContent : nodo.textContent || nodo.value);
        const etiqueta = (esRegion ? 'Sección · ' : 'Control · ') + (rotulo?.trim().replace(/\s+/g, ' ').slice(0, 95) || metodo || identidad);
        return { nodo, clave, etiqueta, metodo };
    }));
}

export function crearInspectorAccesos(pantalla) {
    return {
        visible: false,
        estado: '',
        abrir() {
            const origen = this.$refs.direccion.value.trim();
            if (!origen.startsWith('/') || origen.startsWith('//') || origen.includes('\\')) {
                this.estado = 'Escribe una ruta de HubDigital que comience con /.';
                return;
            }
            this.visible = true;
            this.estado = '';
            this.$refs.vista.src = origen;
        },
        async inspeccionar() {
            try {
                const cuerpo = this.$refs.vista.contentDocument?.querySelector('[data-accesos-pantalla]');
                if (!cuerpo || cuerpo.dataset.accesosPantalla !== pantalla) {
                    this.estado = 'Abre una dirección de la pantalla seleccionada.';
                    return;
                }
                const controles = Object.fromEntries((await listarControles(cuerpo))
                    .map(({ clave, etiqueta, metodo }) => [clave, { etiqueta, metodo }]));
                await this.$wire.registrarElementos(controles);
                this.estado = 'Controles disponibles en la lista de accesos.';
            } catch {
                this.estado = 'La vista no está disponible. Revisa la dirección y vuelve a abrirla.';
            }
        },
    };
}

export function iniciarPermisosPantalla() {
    let observador;
    let pendiente;
    const aplicar = async raiz => {
        const modos = JSON.parse(raiz.dataset.accesosModos || '{}');
        const limitado = modos.pantalla === 'consulta';
        const esOverride = Object.keys(modos).some(clave => clave.startsWith('ui:') || clave.startsWith('metodo:'));
        if (!limitado && !esOverride) return;
        for (const { nodo, clave, metodo } of await listarControles(raiz)) {
            const modo = modos[clave] ?? (metodo && modos['metodo:' + metodo]);
            if (modo === 'oculto') {
                nodo.style.setProperty('display', 'none', 'important');
            } else if (modo === 'consulta' || (limitado && metodo && modo !== 'uso')) {
                nodo.inert = true;
                nodo.setAttribute('aria-disabled', 'true');
                if ('disabled' in nodo) nodo.disabled = true;
            }
        }
    };
    const vincular = () => {
        observador?.disconnect();
        clearTimeout(pendiente);
        const raiz = document.querySelector('[data-accesos-pantalla]');
        if (!raiz || ['[]', '{}'].includes(raiz.dataset.accesosModos)) return;
        const actualizar = () => {
            clearTimeout(pendiente);
            pendiente = setTimeout(() => aplicar(raiz).catch(() => {}), 25);
        };
        observador = new MutationObserver(actualizar);
        observador.observe(raiz, { childList: true, subtree: true });
        actualizar();
    };
    document.addEventListener('livewire:navigated', vincular);
    document.addEventListener('alpine:initialized', vincular, { once: true });
}
