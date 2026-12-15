import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {crearInstaladorPwa} from '../../resources/js/pwa-install.js';
import {crearInicioPwa} from '../../resources/js/pwa-inicio.js';

function navegador(instalada = false) {
    const listeners = new Map();
    return {navigator: {}, matchMedia: () => ({matches: instalada}), Event,
        addEventListener(nombre, fn) { const handlers = listeners.get(nombre) ?? []; handlers.push(fn); listeners.set(nombre, handlers); },
        dispatchEvent(evento) { for (const fn of listeners.get(evento.type) ?? []) fn(evento); }};
}

function oferta(entorno, prompt, outcome = 'accepted') {
    const evento = new Event('beforeinstallprompt', {cancelable: true});
    evento.prompt = prompt; evento.userChoice = Promise.resolve({outcome});
    entorno.dispatchEvent(evento); return evento;
}

test('instalar invoca el diálogo nativo dentro del clic, una sola vez y sin diálogo de ayuda', async () => {
    const entorno = navegador(); let prompts = 0;
    const instalador = crearInstaladorPwa(entorno);
    assert.equal(instalador.disponible, false);
    const evento = oferta(entorno, async () => {prompts++;});
    assert.equal(evento.defaultPrevented, true); assert.equal(instalador.disponible, true);
    const solicitud = instalador.instalar();
    assert.equal(prompts, 1); // Antes de cualquier await: conserva la activación del usuario.
    assert.equal(instalador.disponible, false);
    assert.equal(await solicitud, ''); assert.equal(await instalador.instalar(), '');
    assert.equal(prompts, 1); assert.equal(instalador.instalada, false);
    entorno.dispatchEvent(new Event('appinstalled'));
    assert.equal(instalador.instalada, true); assert.equal(instalador.disponible, false);
});

test('el evento nativo recibido antes de Vite queda disponible para todos los botones', async () => {
    const entorno = navegador(); let prompts = 0;
    const head = readFileSync(new URL('../../resources/views/partials/head.blade.php', import.meta.url), 'utf8');
    const bootstrap = head.match(/<script id="hub-pwa-install-bootstrap"[^>]*>([\s\S]*?)<\/script>/)[1];
    vm.runInNewContext(bootstrap, {window: entorno, Event});
    oferta(entorno, async () => {prompts++;});
    const botones = Array.from({length: 3}, () => crearInstaladorPwa(entorno));
    assert.ok(botones.every(b => b.disponible));
    await botones[1].instalar(); assert.equal(prompts, 1);
    assert.ok(botones.every(b => !b.disponible));
    entorno.dispatchEvent(new Event('appinstalled'));
    assert.ok(botones.every(b => b.instalada));
});

test('sin oferta nativa o con PWA instalada no se ofrece un botón de instalación', async () => {
    for (const instalada of [false, true]) {
        const instalador = crearInstaladorPwa(navegador(instalada));
        assert.equal(instalador.disponible, false); assert.equal(await instalador.instalar(), '');
    }
});

test('cancelar consume la oferta y una oferta posterior permite instalar sin reutilizarla', async () => {
    const entorno = navegador(); let prompts = 0;
    const instalador = crearInstaladorPwa(entorno);
    oferta(entorno, async () => {prompts++;}, 'dismissed');
    assert.equal(await instalador.instalar(), ''); assert.equal(instalador.instalada, false);
    oferta(entorno, async () => {prompts++;});
    await instalador.instalar(); assert.equal(prompts, 2);
});

test('un fallo del instalador nativo no se anuncia como instalación completada', async () => {
    const entorno = navegador(); const instalador = crearInstaladorPwa(entorno);
    oferta(entorno, () => {throw new Error('rechazado');});
    assert.match(await instalador.instalar(), /no pudo abrir/);
    assert.equal(instalador.instalada, false); assert.equal(instalador.disponible, false);
});

test('la guía es para iPhone en el navegador y la instalación directa es para teléfonos Android', () => {
    const iphone = navegador();
    iphone.navigator = {standalone: false, platform: 'iPhone'};
    const acceso = crearInstaladorPwa(iphone);
    assert.equal(acceso.guiaIphone, true);
    assert.equal(acceso.telefonoAndroid, false);
    iphone.navigator.standalone = true;
    assert.equal(acceso.enApp, true);
    assert.equal(acceso.guiaIphone, false);

    const android = navegador();
    android.navigator = {userAgentData: {platform: 'Android', mobile: true}};
    assert.equal(crearInstaladorPwa(android).telefonoAndroid, true);
    assert.equal(crearInstaladorPwa(android).guiaIphone, false);
    android.navigator = {userAgent: 'Mozilla/5.0 (Linux; Android 15; Pixel 8) Chrome/142.0 Mobile Safari/537.36',
        userAgentData: {platform: 'Windows', mobile: false}};
    assert.equal(crearInstaladorPwa(android).telefonoAndroid, true);
    assert.equal(crearInstaladorPwa(navegador()).telefonoAndroid, false);
});

test('solo se mantiene la sesión automáticamente en la app segura del teléfono', () => {
    for (const datos of [{ platform: 'iPhone', standalone: true }, { userAgent: 'Android Mobile' }]) {
        const entorno = navegador(true);
        entorno.navigator = datos;
        entorno.isSecureContext = true;
        const instalador = crearInstaladorPwa(entorno);
        assert.equal(instalador.sesionAutomatica, true);
        entorno.isSecureContext = false;
        assert.equal(instalador.sesionAutomatica, false);
    }
    for (const instalada of [false, true]) {
        const entorno = navegador(instalada);
        entorno.isSecureContext = true;
        entorno.navigator = { platform: instalada ? 'Win32' : 'iPhone' };
        assert.equal(crearInstaladorPwa(entorno).sesionAutomatica, false);
    }
});

test('al entrar el móvil ofrece avisos una vez por sesión y espera un toque para activarlos', async () => {
    const guardado = new Map();
    const entorno = navegador(true);
    entorno.localStorage = {getItem: key => guardado.get(key), setItem: (key, value) => guardado.set(key, value)};
    let estado = 'disabled', solicitudes = 0;
    entorno.hubPwaNotifications = {
        status: async () => ({status: estado}),
        enable: async () => { solicitudes++; estado = 'enabled'; return {status: estado}; },
    };
    const identidad = { cuenta: 'primera', sesion: 'ingreso-1' };
    const inicio = crearInicioPwa(identidad, entorno);
    await inicio.init();
    assert.equal(inicio.oferta, 'avisos');
    assert.equal(solicitudes, 0);
    inicio.omitir();
    const regreso = crearInicioPwa(identidad, entorno);
    await regreso.init();
    assert.equal(regreso.oferta, '');

    const reingreso = crearInicioPwa({ ...identidad, sesion: 'ingreso-2' }, entorno);
    await reingreso.init();
    assert.equal(reingreso.oferta, 'avisos');
    assert.equal(solicitudes, 0);
    const otraCuenta = crearInicioPwa({ cuenta: 'segunda', sesion: 'ingreso-1' }, entorno);
    await otraCuenta.init();
    assert.equal(otraCuenta.oferta, 'avisos');
    await otraCuenta.activar();
    assert.equal(solicitudes, 1);
    assert.equal(otraCuenta.oferta, '');
    await otraCuenta.init();
    assert.equal(otraCuenta.oferta, '');
});

function notificaciones(guardar, { movil = false, sistema = false, existente = false } = {}) {
    const avisos = [], estados = [], nativas = [];
    const guardadas = new Map();
    const subscription = {endpoint: 'https://push.example.test/qa', toJSON: () => ({keys: {p256dh: 'sintetica', auth: 'sintetica'}})};
    const sw = {active: {}, pushManager: {async getSubscription() {return subscription;}},
        async getNotifications({tag}) { return existente && tag === 'expediente-42' ? [{tag}] : []; },
        async showNotification(...aviso) { nativas.push(aviso); }};
    const Notification = {permission: sistema ? 'granted' : 'default', requestPermission: async () => 'granted'};
    const window = {isSecureContext: true, Notification, PushManager: {},
        location: {origin: 'https://labinvepn.org'}, matchMedia: () => ({matches: movil}), setTimeout() {},
        atob: value => Buffer.from(value, 'base64').toString('binary'),
        dispatchEvent: event => estados.push(event.detail)};
    const contexto = {window, navigator: {serviceWorker: {async register() {}, async getRegistration() {return sw;}, ready: Promise.resolve(sw), addEventListener() {}}},
        Notification, PushManager: {}, AbortSignal, URL,
        localStorage: {getItem: key => guardadas.get(key), setItem: (key, value) => guardadas.set(key, value)},
        document: {body: {classList: {contains: name => name === 'hub-sistema'}}, querySelector: () => null, addEventListener() {}}, setTimeout, clearTimeout,
        CustomEvent: class {constructor(type, options) {this.type = type; this.detail = options.detail;}},
        fetch: async url => url.endsWith('/configuracion') ? {ok: true, json: async () => ({enabled: true, publicKey: 'AQID'})} : guardar(),
        showNotification: aviso => avisos.push(aviso)};
    const source = readFileSync(new URL('../../resources/js/pwa-notifications.js', import.meta.url), 'utf8').replace(/^import .*;\r?\n/, '');
    const presentar = vm.runInNewContext(source + '\n(presentarLote);', contexto);
    return { ...window.hubPwaNotifications, presentar, avisos, estados, nativas, contexto };
}

test('tras Ahora no, Cuenta y campana permiten activar con un solo permiso y un solo registro', async () => {
    let guardados = 0, permisos = 0;
    const n = notificaciones(async () => { guardados++; return {ok: true, json: async () => ({saved: true})}; }, {movil: true});
    n.contexto.Notification.requestPermission = async () => { permisos++; return 'granted'; };
    const {window} = n.contexto;
    const inicio = crearInicioPwa({cuenta:'uno', sesion:'1'}, window);
    await inicio.init();
    inicio.omitir();
    assert.equal(inicio.oferta, '');
    const cuenta = n.control(), campana = n.control();
    await Promise.all([cuenta.init(), campana.init()]);
    assert.equal(cuenta.estado, 'disabled');
    const solicitudes = [cuenta.activar(), campana.activar(), cuenta.activar()];
    assert.equal(permisos, 1);
    assert.equal(cuenta.ocupada, true);
    await Promise.all(solicitudes);
    assert.equal(guardados, 1);
    for (const control of [cuenta, campana]) {
        assert.equal(control.estado, 'enabled');
        assert.equal(control.ocupada, false);
    }
});

test('en iPhone se distingue Safari, permiso bloqueado y permiso sin decidir', async () => {
    const n = notificaciones(async () => assert.fail('No se debe guardar'), {movil:true});
    const {window, Notification} = n.contexto;
    window.hubPwaInstall = {guiaIphone: true, telefonoIphone: true};
    const control = n.control();
    await control.init();
    assert.equal(control.estado, 'install-required');
    window.hubPwaInstall.guiaIphone = false;
    Notification.permission = 'denied';
    Notification.requestPermission = async () => assert.fail('El sistema ya bloqueó el permiso');
    await control.activar();
    assert.equal(control.estado, 'denied');
    assert.match(control.mensaje, /Ajustes del iPhone/);
    assert.equal(n.avisos[0].variant, 'warning');
    Notification.permission = 'default';
    Notification.requestPermission = async () => 'default';
    await control.activar();
    assert.equal(control.estado, 'disabled');
    assert.match(control.mensaje, /desactivados/);
    assert.equal(control.ocupada, false);
});

test('si falla el alta de una suscripción nueva la siguiente entrada permite volver a activarla', async () => {
    const n = notificaciones(async () => ({ok:false, status:500}), {movil:true,sistema:true});
    const sw = await n.contexto.navigator.serviceWorker.ready;
    let actual = null;
    sw.pushManager.getSubscription = async () => actual;
    sw.pushManager.subscribe = async () => actual = {
        endpoint:'https://push.example.test/nueva', toJSON:()=>({keys:{}}), unsubscribe:async()=>{actual=null;},
    };
    const control = n.control();
    await control.activar();
    assert.equal(control.estado, 'error');
    assert.equal(control.ocupada, false);
    assert.equal((await n.status()).status, 'disabled');
    assert.equal(n.avisos[0].variant, 'error');
});

test('la confirmación de notificaciones aparece solo después de guardar la suscripción', async () => {
    let finalizar, enviados = 0;
    const guardado = new Promise(resolve => finalizar = resolve);
    const n = notificaciones(() => {enviados++; return guardado;});
    const pendiente = n.enable();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(enviados, 1); assert.equal(n.avisos.length, 0);
    finalizar({ok: true, json: async () => ({ok: true})}); await pendiente;
    assert.equal(n.avisos.length, 1); assert.equal(n.avisos[0].variant, 'success');
    assert.equal(n.avisos[0].title, 'Notificaciones activadas');
    assert.equal(n.estados.at(-1).status, 'enabled');
    assert.match(n.estados.at(-1).message, /correctamente/);
});

test('si falla el guardado de push no se muestra una confirmación de éxito', async () => {
    const n = notificaciones(async () => ({ok: false, status: 500}));
    await n.enable(); assert.equal(n.avisos.length, 0); assert.equal(n.estados.at(-1).status, 'error');
});

test('un aviso recibido en primer plano usa la notificación del sistema móvil con la etiqueta del push', async () => {
    const n = notificaciones(async () => ({ok: true}), {movil: true, sistema: true});
    const aviso = {recordId: '1', eventId: 'expediente-42', title: 'HubDigital', body: 'Datos del trámite', url: '/prestamos/receptor/depositos'};
    await n.presentar('campana', 'entrega', [aviso]);
    await n.presentar('campana', 'entrega', [aviso]);
    assert.equal(n.avisos.length, 0);
    assert.equal(n.nativas.length, 1);
    const [, opciones] = n.nativas[0];
    assert.equal(opciones.tag, aviso.eventId);
    assert.equal(opciones.data.url, 'https://labinvepn.org/prestamos/receptor/depositos');
    assert.equal(opciones.renotify, false);
    assert.doesNotMatch(opciones.body, /Datos del trámite/);
});

test('un push que ya está en el sistema no dispara otro aviso al actualizar la campana', async () => {
    const n = notificaciones(async () => ({ok: true}), {movil: true, sistema: true, existente: true});
    await n.presentar('campana', 'entrega', [{recordId: '1', eventId: 'expediente-42', body: 'Aviso existente'}]);
    assert.equal(n.avisos.length, 0);
    assert.equal(n.nativas.length, 0);
});

test('web push presenta el aviso nativo antes de informar a la bandeja activa', async () => {
    for (const [url, activa] of [[null, false], ['https://otra-web.test', false],
        ['https://labinvepn.org/dashboard', true], ['https://labinvepn.org/depositos/ingreso/123/contenido', true]]) {
        const listeners = {};
        const mostradas = [];
        const mensajes = [];
        const ventanas = url ? [{url, focused: true, visibilityState: 'visible', postMessage(mensaje) {
            assert.equal(mostradas.length, 1);
            mensajes.push(mensaje);
        }}] : [];
        const clientes = {async matchAll() {
            assert.equal(mostradas.length, 1);
            if (!url) throw new Error('No hay ventanas accesibles con la app cerrada');
            return ventanas;
        }};
        const self = {location: {origin: 'https://labinvepn.org'}, clients: clientes,
            addEventListener: (nombre, fn) => listeners[nombre] = fn,
            registration: {async showNotification(...datos) {mostradas.push(datos);}}};
        vm.runInNewContext(readFileSync(new URL('../../public/service-worker.js', import.meta.url), 'utf8'),
            {self, clients: clientes, importScripts() {}, URL});
        let pendiente;
        listeners.push({data: {json: () => ({title: 'HubDigital · Nueva solicitud', body: 'Revisión pendiente.',
            actions: [{action: 'delete', title: 'Delete'}], data: {notificationId: 'evento-1', url: '/dashboard'}})}, waitUntil: p => pendiente = p});
        await pendiente;
        assert.equal(mostradas.length, 1); assert.equal(mostradas[0][1].actions.length, 0);
        assert.equal(mostradas[0][1].tag, 'evento-1');
        assert.equal(mostradas[0][1].body, 'Revisión pendiente.');
        assert.equal(mostradas[0][1].data.url, '/dashboard');
        assert.equal(mensajes.length, activa ? 1 : 0);
        if (activa) {
            assert.equal(mensajes[0].nativa, true);
            assert.equal(mensajes[0].notificationId, 'evento-1');
        }
    }
});
