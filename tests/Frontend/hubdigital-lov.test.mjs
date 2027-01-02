import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';

const source = await readFile(new URL('../../resources/js/hubdigital-lov.js', import.meta.url), 'utf8');
const {crearLov} = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));
function lov(options = {}) {
    const state = crearLov({campo: 'cargo', placeholder: 'Selecciona un cargo', opciones: Array.from({length: 45}, (_, i) => ({valor: String(i), etiqueta: `Coordinación técnica ${i}`})), ...options});
    state.$wire = {$get: () => '30'};
    state.$refs = {busqueda: {focus() {}}, lista: {querySelector: () => null}};
    state.$nextTick = callback => callback?.();
    return state;
}
test('abrir la lista incluye el valor actual y mostrar más amplía sin repetir opciones', () => {
    const state = lov();
    assert.equal(state.visibles.length, 20);
    state.abrir();
    assert.equal(state.activa, 30);
    assert.equal(state.visibles.at(-1).valor, '30');
    state.mostrarMas();
    assert.equal(state.visibles.length, 45);
    assert.equal(new Set(state.visibles.map(o => o.valor)).size, 45);
    state.mostrarMas();
    assert.equal(state.visibles.length, 45);
});
test('la búsqueda ignora tildes, reduce la ventana y conserva sólo las coincidencias', () => {
    const state = lov();
    state.abrir();
    state.busqueda = 'coordinacion tecnica 4';
    state.buscar();
    assert.deepEqual(state.visibles.map(o => o.valor), ['4', '14', '24', '34', '40', '41', '42', '43', '44']);
    assert.equal(state.activa, 0);
    assert.equal(state.limite, 20);
});
test('el teclado alcanza una opción fuera de la ventana y la lista bloqueada no abre', () => {
    const state = lov();
    state.activa = 19;
    state.mover(1);
    assert.equal(state.activa, 20);
    assert.equal(state.visibles.at(-1).valor, '20');
    const locked = lov({disabled: true});
    locked.abrir();
    assert.equal(locked.abierto, false);
});
function sinAnimacion(t) {
    const anterior = globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame = () => {};
    t.after(() => {
        if (anterior === undefined) delete globalThis.requestAnimationFrame;
        else globalThis.requestAnimationFrame = anterior;
    });
}

test('seleccionar solo difiere el envío cuando la lista lo solicita', async t => {
    sinAnimacion(t);
    for (const opciones of [{}, {diferir: true}]) {
        const state = lov(opciones);
        const envios = [];
        state.$wire.$set = (...args) => envios.push(args);
        state.abrir();
        await state.escoger('4');
        assert.equal(state.abierto, false);
        assert.deepEqual(envios, [['cargo', '4', !opciones.diferir]]);
    }
});

test('al cerrar una lista diferida ya se muestra la nueva opción aunque la lectura de Livewire siga en el valor inicial', async t => {
    sinAnimacion(t);
    const state = lov({diferir: true});
    const envios = [];
    const cierres = [];
    let sincronizar;
    state.$wire.$set = (...args) => envios.push(args);
    state.$watch = (leer, actualizar) => {
        assert.equal(leer(), '30');
        sincronizar = actualizar;
    };
    state.init();
    state.$root = {querySelector: () => ({close: () => cierres.push([state.valor, state.etiqueta, envios.length])})};
    state.abrir();
    await state.escoger('4');
    assert.deepEqual(cierres, [['4', 'Coordinación técnica 4', 1]]);
    state.abrir();
    assert.equal(state.activa, 4);
    state.mover(1);
    await state.escoger();
    assert.deepEqual(cierres[1], ['5', 'Coordinación técnica 5', 2]);
    assert.deepEqual(envios, [['cargo', '4', false], ['cargo', '5', false]]);
    sincronizar('12');
    assert.equal(state.etiqueta, 'Coordinación técnica 12');
    sincronizar('');
    assert.equal(state.etiqueta, 'Selecciona un cargo');
});
