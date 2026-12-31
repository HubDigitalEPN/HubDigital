import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtempSync,mkdirSync,writeFileSync,readFileSync,rmSync} from 'node:fs';
import path from 'node:path';
import {tmpdir} from 'node:os';
import ui from '../../scripts/deployment/contratos-ui-focales.cjs';
test('una aprobación UI exige todos los controles y huellas idénticas sin renovar otros recorridos', () => {
    const root=mkdtempSync(path.join(tmpdir(),'hub-ui-contract-'));
    try {
        const files=[...new Set([...Object.values(ui.definitions).flatMap(x=>x.sources),...Object.keys(ui.owner),'public/build/manifest.json'])];
        for(const file of files){const target=path.join(root,file);mkdirSync(path.dirname(target),{recursive:true});writeFileSync(target,'fixture '+file);}
        const before=ui.inputs(root,'laboratorio');assert.equal(ui.status(root,'laboratorio'),false);
        assert.throws(()=>ui.approve(root,'laboratorio',{navigation:true},before),/incompleto/);
        const checks=Object.fromEntries(ui.definitions.laboratorio.checks.map(check=>[check,true]));
        ui.approve(root,'laboratorio',checks,before);assert.equal(ui.status(root,'laboratorio'),true);
        const receipt=path.join(root,'.local/validation/ui-focal/laboratorio.json'),original=readFileSync(receipt,'utf8');
        writeFileSync(path.join(root,'resources/js/portal-map-model.js'),'cambio ajeno');assert.equal(ui.status(root,'laboratorio'),true);assert.equal(readFileSync(receipt,'utf8'),original);
        writeFileSync(path.join(root,'public/css/pagina-laboratorio.css'),'modificado');assert.equal(ui.status(root,'laboratorio'),false);
        assert.throws(()=>ui.approve(root,'laboratorio',checks,before),/Cambió/);
    } finally {assert.equal(path.dirname(root),path.resolve(tmpdir()));assert.ok(path.basename(root).startsWith('hub-ui-contract-'));rmSync(root,{recursive:true,force:true});}
});


test('los contratos de depósitos y Pasante seleccionan exclusivamente sus pantallas propias', async () => {
    const {default: impact}=await import('../../scripts/deployment/impacto-validacion.cjs');
    const ids=['depositos_documento','depositos_firma','depositos_ingreso','depositos_contenido','captura_dwc','depositos_origen','depositos_matriz','depositos_rechazo','depositos_reintento','depositos_cerrado'];
    const shared=['depositos_ingreso','depositos_rechazo','depositos_reintento','depositos_cerrado'].sort();
    const conEditor=['depositos_firma','depositos_origen','depositos_matriz'];
    for(const id of ids) {
        const previstos=shared.includes(id)
            ? (id==='depositos_cerrado' ? shared : [...shared,'recepcion_pwa'])
            : id==='depositos_firma' ? ['depositos_certificado',id,'depositos_validacion_oficio','editor_wizard']
            : conEditor.includes(id) ? [id,'editor_wizard'] : id==='depositos_contenido' ? ['app_movil',id,'depositos_grilla','recepcion_pwa'] : [id];
        assert.deepEqual(impact.focalScope(ui.definitions[id].sources).sort(),previstos);
        assert.ok(ui.definitions[id].checks.length>=4);
    }
    const misDepositos='Modules/GestionPrestamosRecepciones/resources/views/investigador/mis-depositos';
    assert.deepEqual(impact.focalScope([misDepositos+'.blade.php']),['depositos_grilla']);
    assert.deepEqual(impact.focalScope([misDepositos+'/_fila.blade.php']).sort(),['depositos_contenido','depositos_grilla']);
    assert.deepEqual(impact.focalScope(['tests/Browser/contratos-ui-focales.mjs']),[]);
    assert.deepEqual(impact.focalScope(['resources/views/components/catalogo-ayuda.blade.php']),
        ['catalogo_alta','catalogo_importacion','depositos_contenido']);
    // La portada móvil abre el escáner directamente, sin el asistente de pasos.
    assert.deepEqual(impact.focalScope(['resources/js/escaner-ingreso.js']).sort(),['app_movil','recepcion_pwa']);
    assert.deepEqual(impact.focalScope(['Modules/GestionPrestamosRecepciones/resources/views/components/pasos-recepcion-movil.blade.php']).sort(),
        ['depositos_contenido','recepcion_pwa']);
    assert.deepEqual(impact.focalScope(['Modules/GestionPrestamosRecepciones/resources/views/receptor/bandeja-recepciones.blade.php']).sort(),
        ['app_movil','depositos_contenido']);
    assert.deepEqual(impact.focalScope(['Modules/GestionPrestamosRecepciones/resources/views/curador/gestion-acta-recepcion.blade.php']),['acta_editable']);
    assert.deepEqual(impact.focalScope(['resources/js/hub-acciones-moviles.js']).sort(),['acta_editable','app_movil','recepcion_pwa']);
    assert.deepEqual(impact.focalScope(['resources/js/hub-notifications.js']).sort(),['app_movil','catalogo_alta','catalogo_importacion']);
    assert.deepEqual(impact.focalScope(['resources/js/pwa-notifications.js']).sort(),['app_movil','pwa_inicio']);
});

test('alta y taxones seleccionan el inventario afectado y los consumidores del popup compartido', async () => {
    const {default: impact}=await import('../../scripts/deployment/impacto-validacion.cjs');
    for(const id of ['catalogo_alta','catalogo_taxones']) {
        assert.deepEqual(impact.focalScope(ui.definitions[id].sources),id==='catalogo_alta'?[id,'catalogo_borrado','grillas_continuas','inventario_continuo','depositos_selector_anidado']:[id,'grillas_continuas']);
        assert.ok(ui.definitions[id].checks.includes('responsive'));
    }
    assert.deepEqual(impact.focalScope(['Modules/InventarioGestionColeccion/app/Infrastructure/SeguimientoFisico/Importers/LectorActualizacionCatalogo.php']),[]);
    assert.ok(ui.contracts['Modules/InventarioGestionColeccion/app/Infrastructure/SeguimientoFisico/Importers/LectorActualizacionCatalogo.php'].includes('tests/Unit/LectorCatalogoNamespacesTest.php'));
});

test('la pantalla única de instituciones tiene cobertura propia incluso de las pantallas retiradas', async () => {
    const {default: impact}=await import('../../scripts/deployment/impacto-validacion.cjs');
    assert.deepEqual(impact.focalScope(ui.definitions.instituciones_unificadas.sources),['instituciones_unificadas','grillas_continuas']);
    for(const file of ['Modules/InventarioGestionColeccion/app/Presentation/Http/Controllers/SeguimientoFisico/GestionRegistrosTaxonomicos/EntidadDepositanteIndex.php','Modules/InventarioGestionColeccion/resources/views/admin/taxonomia/entidades/index.blade.php']) {
        assert.deepEqual(ui.contracts[file],['tests/Feature/InstitucionesUnificadasTest.php']);
        assert.deepEqual(impact.focalScope([file]),[]);
    }
});


test('la reorganización selecciona solo sus espacios canónicos y las pantallas retiradas no requieren DOM inexistente', async () => {
    const {default: impact}=await import('../../scripts/deployment/impacto-validacion.cjs');
    for(const id of ['menu_curaduria','publicacion_unificada','contenidos_unificados','catalogo_importacion']) {
        const propios={menu_curaduria:[id,'app_movil','accesos_unificados'],publicacion_unificada:[id,'grillas_continuas'],contenidos_unificados:[id,'ficha_editor_directo','editor_wizard','textos_contexto'],catalogo_importacion:[id]};
        assert.deepEqual(impact.focalScope(ui.definitions[id].sources),propios[id]);
        assert.ok(ui.definitions[id].checks.includes('responsive'));
    }
    for(const source of ['app/Livewire/Administracion/CentroAdministracion.php','Modules/InventarioGestionColeccion/resources/views/admin/taxonomia/revision/centro.blade.php']) {
        assert.deepEqual(impact.focalScope([source]),[]);
        assert.deepEqual(ui.contracts[source],['tests/Feature/NavegacionCuraduriaUnificadaTest.php']);
    }
});

test('wizard contextual y ventana continua acreditan contratos propios sin ejecutar recorridos históricos', async()=>{
    const {default:impact}=await import('../../scripts/deployment/impacto-validacion.cjs');
    assert.deepEqual(impact.focalScope(['app/Support/VistaPreviaWizard.php']),['editor_wizard']);
    assert.deepEqual(impact.focalScope(['app/Livewire/Concerns/WithContinuousGrid.php']),['grillas_continuas','inventario_continuo']);
    assert.deepEqual(impact.focalScope(['public/js/formularios-apex.js']),['textos_contexto']);
    for(const id of ['editor_wizard','textos_contexto','grillas_continuas','inventario_continuo'])assert.ok(ui.definitions[id].checks.length>=6);
});

test('conservar UI exige runner original fuentes y cuerpo identicos y no modifica la fecha ni el recibo',()=>{
    const root=mkdtempSync(path.join(tmpdir(),'hub-ui-contract-')),id='catalogo_alta';
    try{
        const files=[...new Set([...Object.values(ui.definitions).flatMap(x=>x.sources),...Object.keys(ui.owner),'public/build/manifest.json'])];
        for(const file of files){const target=path.join(root,file);mkdirSync(path.dirname(target),{recursive:true});writeFileSync(target,'fixture '+file);}
        const original="export async function comprobarUIFocal(caso) {\n    const q=()=>null;\n    const comprobarAyudas=()=>true;\n    if(caso==='catalogo_alta') {\n        checks.saved=true;\n    } else if(caso==='chat') {\n        checks.focus=true;\n    }\n}\n",runner=path.join(root,'tests/Browser/contratos-ui-focales.mjs');
        writeFileSync(runner,original);ui.approve(root,id,Object.fromEntries(ui.definitions[id].checks.map(c=>[c,true])),ui.inputs(root,id));
        const receipt=path.join(root,'.local/validation/ui-focal/'+id+'.json'),saved=readFileSync(receipt,'utf8');
        const changed=original.replace('checks.focus=true','checks.focus=false').replace('    const comprobarAyudas=', '    const comprobarOrden=async()=>false;\n    const comprobarAyudas=');writeFileSync(runner,changed);
        assert.equal(ui.status(root,id),false);assert.throws(()=>ui.preserveCompatible(root,id,original+' '),/runner original/);
        ui.preserveCompatible(root,id,original);assert.equal(ui.status(root,id),true);assert.equal(readFileSync(receipt,'utf8'),saved);
        writeFileSync(runner,changed.replace('const q=()=>null','const q=()=>false'));assert.equal(ui.status(root,id),false);assert.throws(()=>ui.preserveCompatible(root,id,original),/cuerpo|ayuda/);
        writeFileSync(runner,changed.replace('checks.saved=true','checks.saved=false'));assert.throws(()=>ui.preserveCompatible(root,id,original),/cuerpo/);
        writeFileSync(runner,changed);writeFileSync(path.join(root,ui.definitions[id].sources[0]),'fuente cambiada');assert.equal(ui.status(root,id),false);assert.throws(()=>ui.preserveCompatible(root,id,original),/fuente propia/);
    }finally{assert.equal(path.dirname(root),path.resolve(tmpdir()));assert.ok(path.basename(root).startsWith('hub-ui-contract-'));rmSync(root,{recursive:true,force:true});}
});
