import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFile} from 'node:fs/promises';
const source = await readFile(new URL('../../public/js/interactive-grid.js', import.meta.url), 'utf8');
function grid(extra = {}, count = 42, code = source) {
    const rows = Array.from({length: count}, (_, i) => {
        const cells = ['Registro '+(i+1), i === 40 ? 'Taxón único' : 'Taxón general'].map(innerText => ({innerText, hidden: false, colSpan: 1}));
        return {cells, children: cells, hidden: false, textContent: cells.map(c=>c.innerText).join(' '), querySelector: () => null};
    });
    const body = {rows, append(row) { const i=this.rows.indexOf(row); this.rows.splice(i,1); this.rows.push(row); }};
    const watches = {}, window = {};
    vm.runInNewContext(code, {window, MutationObserver: class {observe() {} disconnect() {}}, Intl, ...extra});
    const state = window.hubInteractiveGrid(['Registro', 'Taxón'], false, 'Prueba', true);
    state.$el = {querySelector: selector => selector === 'table tbody' ? body : {}, querySelectorAll: selector => selector === 'table tr' ? rows : []};
    state.$watch = (key, fn) => watches[key]=fn;
    state.$refs = {actionMenu: {}, actionsButton: {focus() {}}, columnsDialog: {close() {}}, sortDialog: {close() {}}};
    state.$wire = new Proxy({}, {get() { throw new Error('La grilla local no debe invocar al servidor'); }});
    state.init();
    return {state, rows, watches, window, visible: () => rows.filter(r=>!r.hidden)};
}
test('carga en memoria: la grilla filtra 5000 filas y limita el lote visible', () => {
    const start = performance.now();
    const g = grid({}, 5000);
    assert.equal(g.visible().length, 15);
    g.state.searchText = 'UNICO';
    g.state.searchPage();
    assert.equal(g.visible().length, 1);
    assert.equal(g.visible()[0].cells[0].innerText, 'Registro 41');
    assert.ok(performance.now() - start < 5000, 'El procesamiento local de 5000 filas debe terminar antes de 5 s.');
});

test('mutación: los contratos detectan un lote incorrecto y la pérdida de normalización', () => {
    const lote = code => assert.equal(grid({}, 42, code).visible().length, 15);
    const busqueda = code => {
        const g = grid({}, 42, code);
        g.state.searchText = 'UNICO';
        g.state.searchPage();
        assert.equal(g.visible().length, 1);
    };
    const mutaciones = [
        [lote, 'clientPerPage: 15', 'clientPerPage: 14'],
        [busqueda, "value.normalize('NFD').replace(/", 'value.replace(/'],
    ];
    for (const [contrato, original, alterado] of mutaciones) {
        assert.ok(source.includes(original));
        contrato(source);
        assert.throws(() => contrato(source.replace(original, alterado)), {code: 'ERR_ASSERTION'});
    }
});
test('la búsqueda abarca las filas no visibles y el paginado conserva todos los registros', () => {
    const g=grid();
    assert.equal(g.visible().length,15); assert.equal(g.state.clientLastPage,3);
    g.state.clientGo(3); assert.equal(g.visible().length,12);
    g.state.searchText='UNICO'; g.state.searchPage();
    assert.equal(g.visible().length,1); assert.equal(g.visible()[0].cells[0].innerText,'Registro 41');
    assert.equal(g.state.clientPage,1); assert.equal(g.state.clientTotal,1);
    g.state.reset(); assert.equal(g.rows.length,42); assert.equal(g.visible().length,15);
});

test('la carga continua agrega filas y limita la ventana; permite volver sin perder registros',()=>{
    const g=grid({},80);
    g.state.cargarClienteContinuo(1);assert.equal(g.visible().length,30);
    g.state.cargarClienteContinuo(1);assert.equal(g.visible().length,45);
    g.state.cargarClienteContinuo(1);assert.equal(g.visible().length,45);
    assert.equal(g.visible()[0].cells[0].innerText,'Registro 16');assert.equal(g.visible().at(-1).cells[0].innerText,'Registro 60');
    g.state.cargarClienteContinuo(-1);assert.equal(g.visible()[0].cells[0].innerText,'Registro 1');
    g.state.searchText='UNICO';g.state.searchPage();assert.equal(g.visible().length,1);assert.equal(g.state.clientFirstPage,1);assert.equal(g.state.clientLastLoaded,1);
});

test('la grilla conserva su altura al desplazar la página y se adapta al tamaño visible', () => {
    const {state, window} = grid();
    window.visualViewport = {height: 800};
    window.scrollY = 0;
    let top = 236;
    let modal = null;
    state.root = {closest: () => modal};
    state.superficie = {isConnected: true, style: {}, getBoundingClientRect: () => ({top})};

    state.ajustarScroll();
    assert.equal(state.superficie.style.maxHeight, '500px');
    window.scrollY = 150;
    top = 86;
    state.ajustarScroll();
    assert.equal(state.superficie.style.maxHeight, '500px');
    window.visualViewport.height = 730;
    state.ajustarScroll();
    assert.equal(state.superficie.style.maxHeight, '430px');

    top = 810;
    state.ajustarScroll();
    assert.equal(parseFloat(state.superficie.style.maxHeight), 730 / 3);

    modal = {getBoundingClientRect: () => ({bottom: 500})};
    top = 100;
    state.ajustarScroll();
    assert.equal(state.superficie.style.maxHeight, '336px');
});
test('el menú espera a ser visible, admite Fin y Escape y queda dentro de una pantalla estrecha', () => {
    const frames=[], document={activeElement: null};
    const g=grid({document, requestAnimationFrame: fn=>frames.push(fn), innerWidth:390, innerHeight:740});
    const buttons=['Columnas','Restablecer'].map(textContent=>({textContent, focus() {document.activeElement=this;}, getClientRects:()=>[{}]}));
    let opened=false;
    const menu={style:{},offsetWidth:264,offsetHeight:284,showPopover() {opened=true;},hidePopover() {opened=false;},matches:()=>opened,querySelector:()=>buttons[0],querySelectorAll:()=>buttons};
    const trigger={getBoundingClientRect:()=>({left:350,bottom:720}),focus() {document.activeElement=this;}};
    g.state.$refs.actionMenu=menu;g.state.$refs.actionsButton=trigger;g.state.$nextTick=fn=>fn();
    g.state.openMenu();assert.equal(document.activeElement,null);frames.shift()();
    assert.equal(document.activeElement,buttons[0]);
    assert.ok(parseFloat(menu.style.left)+264<=382 && parseFloat(menu.style.top)+284<=732);
    const event=key=>({key,preventDefault() {},stopPropagation() {}});
    g.state.menuKey(event('End'));assert.equal(document.activeElement,buttons[1]);
    g.state.menuKey(event('Escape'));assert.equal(opened,false);assert.equal(document.activeElement,trigger);
});
test('ordenar es numérico y estable; cambiar filas por página y restaurar no pierde selección ni datos', async () => {
    const g=grid(); g.rows[0].selected=true;
    g.state.sortField='0'; g.state.sortDirection='desc'; await g.state.applySort();
    assert.equal(g.visible()[0].cells[0].innerText,'Registro 42');
    g.state.clientGo(3); g.state.clientPerPage=25; g.watches.clientPerPage();
    assert.equal(g.state.clientPage,1); assert.equal(g.visible().length,25);
    g.state.reset(); assert.equal(g.visible()[0].cells[0].innerText,'Registro 1');
    assert.equal(g.visible()[0].selected,true); assert.equal(g.rows.length,42);
    g.state.hidden=[1]; g.state.applyColumns();
    assert.equal(g.rows.every(row=>row.cells[1].hidden),true);
});

test('la fecha de depósito se ordena por año, mes y día y se filtra por su texto visible', async () => {
    const g = grid({}, 2);
    const [enero, diciembre] = g.rows;
    Object.assign(enero.cells[1], {innerText: '01/01/2026', dataset: {gridSortValue: '2026-01-01'}});
    Object.assign(diciembre.cells[1], {innerText: '31/12/2025', dataset: {gridSortValue: '2025-12-31'}});
    g.state.sortField = '1';
    await g.state.applySort();
    assert.deepEqual(g.visible(), [diciembre, enero]);
    g.state.sortDirection = 'desc';
    await g.state.applySort();
    assert.deepEqual(g.visible(), [enero, diciembre]);
    g.state.columnFilters = {1: {operator: 'equals', value: '31/12/2025'}};
    g.state.renderClientRows();
    assert.deepEqual(g.visible(), [diciembre]);
});

test('mover y ocultar columnas solo cambia su posición visual; conserva controles y DOM canónico', () => {
    const g = grid();
    g.rows.forEach(row => { row.cells.forEach(cell => cell.style = {}); });
    const before = [...g.rows[0].cells];
    g.state.moveColumn(1, -1);
    assert.deepEqual([...g.state.columnOrder], [1, 0]);
    assert.equal(g.rows[0].cells[0], before[0]); assert.equal(g.rows[0].cells[1], before[1]);
    assert.equal(before[1].style.gridColumn, '1'); assert.equal(before[0].style.gridColumn, '2');
    g.state.hidden = [0]; g.state.applyColumns();
    assert.equal(before[0].hidden, true); assert.equal(before[1].style.gridColumn, '1');
    g.state.moveColumn(1, -1); assert.deepEqual([...g.state.columnOrder], [1, 0]);
    g.state.reset(); assert.deepEqual([...g.state.columnOrder], [0, 1]);
    assert.equal(before[0].hidden, false);
});

test('el filtro de cabecera combina columnas y busca también filas fuera de la página visible', async () => {
    const g = grid();
    g.state.activeColumn = 1; await g.state.applyColumn('único', 'contains');
    assert.equal(g.visible().length, 1); assert.equal(g.visible()[0].cells[0].innerText, 'Registro 41');
    g.state.activeColumn = 0; await g.state.applyColumn('Registro 4', 'starts');
    assert.equal(g.visible().length, 1);
    await g.state.applyColumn('Registro 1', 'equals'); assert.equal(g.visible().length, 0);
    await g.state.applyColumn('', 'contains'); assert.equal(g.visible().length, 1);
    assert.equal(g.state.matchesColumn('—', {value:'', operator:'empty'}), true);
    assert.equal(g.state.matchesColumn('1.2026', {value:'1.20', operator:'starts'}), true);
});

test('descargar respeta el orden visual de filas y columnas y neutraliza fórmulas CSV', async () => {
    let content;
    const g = grid({location:{pathname:'/administracion'}, Blob, URL:{createObjectURL(blob){content=blob;return 'blob:qa';},revokeObjectURL() {}},
        document:{createElement:()=>({click() {}})},setTimeout:()=>0});
    g.rows.forEach((row,index) => {row.style={order:42-index};row.cells.forEach(cell=>cell.dataset={});row.hidden=index>1;});
    g.rows[0].cells[1].innerText='=SUM(A1:A2)';g.state.moveColumn(1,-1);g.state.downloadPage();
    const csv=await content.text();
    assert.match(csv, /"Taxón general","Registro 2"\r\n"'=SUM\(A1:A2\)","Registro 1"/);
});
