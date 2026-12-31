import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFile} from 'node:fs/promises';
import {File} from 'node:buffer';
import {webcrypto} from 'node:crypto';

const source = await readFile(new URL('../../resources/js/hubdigital-firmador.js', import.meta.url), 'utf8');
function signer(fetch, config = {}) {
    const events = [], credentials = {value: 'clave de prueba'}, certificate = {value: 'prueba.p12', files: [new File(['p12 temporal'], 'prueba.p12')], focused: false, focus() {this.focused = true;}};
    const window = {setTimeout: () => 1, clearTimeout() {}, dispatchEvent: event => events.push(event), location: {href: 'https://dev.labinvepn.org/depositos/solicitud', reload() { throw new Error('No debe recargar si hay callback'); }}};
    const context = vm.createContext({window, document: {querySelector: selector => selector.startsWith('meta') ? {content: 'csrf'} : null}, fetch, FormData, AbortController, AbortSignal, URL, TypeError, crypto: webcrypto, CustomEvent: class {constructor(type, options) {this.type = type; this.detail = options.detail;}}});
    vm.runInContext(source, context);
    const state = window.hubDigitalFirmador({uploadUrl: '/firmar', documentVersion: 3, onSigned: async () => {}, ...config});
    state.$refs = {certificado: certificate, clave: credentials};
    state.$nextTick = callback => callback();
    return {state, credentials, certificate, events};
}

test('el selector y el arrastre comparten el archivo local y solo se envía al firmar', async () => {
    let enviados = 0;
    const ui = signer(async (_url, request) => {
        enviados++;
        assert.equal(request.body.get('certificado').name, 'nuevo.PFX');
        return {ok: true, json: async () => ({})};
    });
    ui.state.seleccionarCertificado(ui.certificate.files);
    assert.equal(ui.state.nombreCertificado, 'prueba.p12');
    const archivos = [new File(['temporal'], 'nuevo.PFX')];
    ui.state.seleccionarCertificado(archivos, true);
    assert.equal(ui.certificate.files, archivos);
    assert.equal(ui.state.tamanoCertificado, '1 KB');
    assert.equal(ui.credentials.value, '');
    assert.equal(enviados, 0);
    ui.credentials.value = 'temporal';
    await ui.state.firmar();
    assert.equal(enviados, 1);
    assert.equal(ui.state.nombreCertificado, '');
    assert.equal(ui.state.tamanoCertificado, '');
});

test('un archivo inválido, vacío, demasiado grande o múltiple descarta la selección y nunca se transmite', async () => {
    const ui = signer(() => assert.fail('No debe enviar credenciales'));
    for (const archivos of [
        [new File(['a'], 'texto.txt')], [new File([], 'vacio.pfx')],
        [new File([new Uint8Array(5 * 1024 * 1024 + 1)], 'grande.p12')],
        [new File(['a'], 'uno.p12'), new File(['b'], 'dos.pfx')],
    ]) {
        ui.state.seleccionarCertificado(archivos, true);
        assert.ok(ui.state.errorCertificado);
        assert.equal(ui.certificate.value, '');
        assert.equal(ui.credentials.value, '');
        assert.equal(ui.state.nombreCertificado, '');
        await ui.state.firmar();
        assert.equal(ui.certificate.focused, true);
    }
    ui.state.seleccionarCertificado([new File(['archivo'], 'valido.p12')], true);
    assert.equal(ui.state.errorCertificado, '');
    ui.state.estado = 'procesando';
    ui.state.quitarCertificado();
    ui.state.seleccionarCertificado([new File(['archivo'], 'distinto.pfx')], true);
    assert.equal(ui.state.nombreCertificado, 'valido.p12');
    ui.state.estado = 'listo';
    ui.state.quitarCertificado();
    assert.equal(ui.state.nombreCertificado, '');
    assert.equal(ui.state.tamanoCertificado, '');
});

test('preparar el original no envia credenciales y espera antes de aceptar la firma', async () => {
    let resolveOriginal, originalRequest, postCalls = 0;
    const ui = signer(async (url, request) => {
        if (url === '/original') {
            originalRequest = request;
            return new Promise(resolve => { resolveOriginal = resolve; });
        }
        postCalls++;
        return {ok: true, json: async () => ({message: 'Solicitud firmada'})};
    }, {originalUrl: '/original'});
    ui.state.init();
    assert.equal(ui.state.pdfPreparando, true);
    assert.equal(ui.events.findLast(event => event.type === 'hub-firma-ocupada').detail.busy, true);
    await ui.state.firmar();
    assert.equal(postCalls, 0);
    assert.equal(originalRequest.body, undefined);
    assert.equal(originalRequest.headers.Accept, 'application/pdf');
    assert.equal(ui.credentials.value, 'clave de prueba');
    resolveOriginal({ok: true, arrayBuffer: async () => new ArrayBuffer(0)});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(ui.state.pdfPreparando, false);
    assert.equal(ui.state.pdfPreparado, true);
    assert.equal(ui.events.find(event => event.type === 'hub-original-preparado').detail.documentVersion, 3);
    ui.state.abrirDialogo();
    assert.equal(ui.certificate.focused, true);
    assert.equal(ui.state.pdfPreparando, false);
    await ui.state.firmar();
    assert.equal(postCalls, 1);
    assert.equal(ui.state.estado, 'completado');
});

test('un fallo al preparar el original libera la interfaz y permite la firma normal', async () => {
    const ui = signer(async url => {
        if (url === '/original') throw new TypeError('Preparación interrumpida');
        return {ok: true, json: async () => ({message: 'Solicitud firmada'})};
    }, {originalUrl: '/original'});
    await ui.state.prepararPdf();
    assert.equal(ui.state.pdfPreparando, false);
    assert.equal(ui.credentials.value, 'clave de prueba');
    assert.equal(ui.state.estado, 'listo');
    await ui.state.firmar();
    assert.equal(ui.state.estado, 'completado');
});
test('un 422 muestra la contraseña incorrecta, limpia la clave y conserva el certificado para reintentar', async () => {
    const ui = signer(async () => ({ok: false, json: async () => ({message: 'Datos incorrectos', errors: {clave_certificado: ['Contraseña incorrecta']}})}));
    await ui.state.firmar();
    assert.equal(ui.state.estado, 'error');
    assert.equal(ui.state.error, 'La contraseña del certificado es incorrecta. Escríbela nuevamente para firmar.');
    assert.equal(ui.events.find(event => event.type === 'show-toast').detail.variant, 'warning');
    assert.equal(ui.events.findLast(event => event.type === 'hub-firma-ocupada').detail.busy, false);
    assert.equal(ui.state.progreso, '');
    assert.equal(ui.credentials.value, '');
    assert.equal(ui.certificate.value, 'prueba.p12');
    ui.state.cerrarDialogo();
    assert.equal(ui.certificate.value, '');
});
test('cerrar el firmador borra el nombre seleccionado y vuelve a ocultar la clave', () => {
    const ui = signer(() => { throw new Error('Cerrar no debe llamar al servidor'); });
    ui.state.abrirDialogo();
    ui.state.claveVisible = true;
    ui.state.nombreCertificado = ui.certificate.value;

    ui.state.cerrarDialogo();

    assert.equal(ui.state.claveVisible, false);
    assert.equal(ui.state.nombreCertificado, '');
    assert.equal(ui.credentials.value, '');
    assert.equal(ui.certificate.value, '');
    assert.equal(ui.state.dialogo, false);
});

test('un PDF ya generado evita preparaciones repetidas al montar y abrir el firmador', () => {
    const ui = signer(() => { throw new Error('No debe volver a descargar ni generar el original'); }, {originalUrl: '/original', originalPrepared: true});
    ui.state.init(); ui.state.abrirDialogo();
    assert.equal(ui.state.pdfPreparado, true); assert.equal(ui.state.pdfPreparando, false);
    assert.equal(ui.state.dialogo, true); assert.equal(ui.events.length, 0);
});
test('el éxito actualiza la solicitud inmediatamente y envía su versión', async () => {
    let notified = 0, submitted;
    const ui = signer(async (_url, request) => { submitted = request.body; return {ok: true, json: async () => ({message: 'Solicitud firmada'})}; }, {onSigned: async () => notified++});
    await ui.state.firmar();
    assert.equal(ui.state.estado, 'completado');
    assert.equal(ui.state.dialogo, false);
    assert.equal(notified, 1);
    assert.equal(submitted.get('documento_version'), '3');
    assert.equal(submitted.get('clave_certificado'), null);
    assert.equal(submitted.get('certificado'), null);
    assert.equal(ui.events.find(event => event.type === 'toast').detail.message, 'Solicitud firmada');
    assert.equal(ui.events.filter(event => event.type === 'hub-firma-completada').length, 1);
    assert.equal(ui.events.findLast(event => event.type === 'hub-firma-ocupada').detail.busy, false);
});
test('una respuesta perdida recupera la firma persistida sin volver a firmar', async () => {
    let calls = 0, notified = 0;
    const ui = signer(async (url) => {
        calls++;
        if (String(url).includes('estado-firma')) return {ok: true, json: async () => ({firmada: true})};
        throw new TypeError('Conexión interrumpida');
    }, {statusUrl: '/estado-firma', onSigned: async () => notified++});
    await ui.state.firmar();
    assert.equal(calls, 2);
    assert.equal(ui.state.estado, 'completado');
    assert.equal(notified, 1);
    assert.equal(ui.credentials.value, '');
});
test('el token manda su PIN solo al conector local y el servidor recibe el PDF', async () => {
    let submitted, localPin;
    const ui = signer(async (url, request) => {
        const target = String(url);
        if (target.endsWith('/session')) return {ok: true, json: async () => ({token: 'sesion-efimera'})};
        if (target.endsWith('/certificates')) { localPin = request.headers['X-Token-Pin']; return {ok: true, json: async () => ({certificados: [{alias: 'firma', nombre: 'Firmante QA'}]})}; }
        if (target.endsWith('/original')) return {ok: true, headers: new Headers({'content-type': 'application/pdf'}), blob: async () => new Blob(['%PDF-original'])};
        if (target.endsWith('/sign')) return {ok: true, blob: async () => new Blob(['%PDF-firmado'])};
        submitted = request.body;
        return {ok: true, json: async () => ({message: 'Solicitud firmada'})};
    }, {originalUrl: '/original'});
    ui.state.metodo = 'token';
    await ui.state.firmar();
    assert.equal(ui.state.estado, 'completado');
    assert.equal(localPin, 'clave de prueba');
    assert.equal(submitted.get('clave_certificado'), null);
    assert.equal(submitted.get('certificado'), null);
    assert.equal(submitted.get('pdf_firmado').name, 'solicitud-token-firmada.pdf');
});
