import { Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';
import './hubdigital-firmador';
import { iniciarEsperaMovil } from './hub-acciones-moviles';
import { crearLov } from './hubdigital-lov';
import { crearAsistenteMovible, crearEditorDatoDeposito } from './deposito-dialogos';
import './pwa-notifications';
import './pwa-install';
import { crearInicioPwa } from './pwa-inicio';
import './connectivity-status';
import { portalSessionReady } from './portal-pwa';
import './portal-theme';
import { bootNotifications } from './hub-notifications';
import { bootManualPasswords } from './manual-password';
import { bootAuthForms } from './auth-forms';
import { crearEscanerIngreso } from './escaner-ingreso';
import { crearInspectorAccesos, iniciarPermisosPantalla } from './accesos-pantalla';

window.hubDigitalLov = crearLov;
bootNotifications(Livewire);
iniciarEsperaMovil(Livewire);
bootManualPasswords();
bootAuthForms(Livewire);
document.addEventListener('alpine:init', () => {
    window.Alpine.data('hubEditorDatoDeposito', crearEditorDatoDeposito);
    window.Alpine.data('hubAsistenteMovible', crearAsistenteMovible);
    window.Alpine.data('hubEscanerIngreso', crearEscanerIngreso);
    window.Alpine.data('hubInspectorAccesos', crearInspectorAccesos);
    window.Alpine.data('hubInicioPwa', crearInicioPwa);
}, { once: true });
iniciarPermisosPantalla();

// El mapa, los gráficos y el explorador no participan en la portada ni en el
// acceso. Cargarlos antes de Alpine sólo en las rutas que los necesitan.
const necesitaPortal = url => /^\/(portal\/catalogo|divulgacion\/analisis-diversidad)(?:\/|$)/.test(new URL(url, location.origin).pathname);
let portal;
const cargarPortal = () => portal ??= import('./portal-runtime');
if (necesitaPortal(location.href)) await cargarPortal();
document.addEventListener('livewire:navigate', event => {
    if (!necesitaPortal(event.detail.url) || window.hubPortalReady) return;
    event.preventDefault();
    cargarPortal().then(() => Livewire.navigate(event.detail.url.href)).catch(() => {
        location.assign(event.detail.url.href);
    });
});

// Los componentes propios y Flux ya están registrados cuando Alpine recorre el DOM.
await portalSessionReady;
Livewire.start();
