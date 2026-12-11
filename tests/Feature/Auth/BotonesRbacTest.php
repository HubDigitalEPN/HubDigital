<?php

use App\Enums\RolUsuario;
use App\Livewire\Administracion\GestionBotones;
use App\Livewire\Administracion\GestionUsuarios;
use App\Livewire\SelectorRolActivo;
use App\Models\User;
use App\Support\BotonesSistema;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\CatalogoPublico\Presentation\Http\Controllers\PortalCatalogo;

test('administración combina depositante y admin sin alterar el perfil principal ni permitir autoasignación', function (): void {
    $admin = User::factory()->administrador()->create();
    $persona = User::factory()->depositante()->create(['email' => 'investigador@example.org']);
    Livewire::actingAs($admin)->test(GestionUsuarios::class)->call('editar', $persona->id)
        ->set('edicionRoles', ['DEPOSITANTE', 'CURADOR'])->set('edicionRol', 'DEPOSITANTE')->call('actualizar')->assertHasNoErrors();
    $persona->refresh()->load('roles');
    expect($persona->rolesAsignados()->all())->toContain(RolUsuario::DEPOSITANTE, RolUsuario::ADMIN)
        ->and($persona->rol)->toBe(RolUsuario::DEPOSITANTE);
    $portal = $this->actingAs($persona)->get(route('portal.catalogo', ['vista' => 'mapa']))->assertOk();
    $documento = new DOMDocument;
    @$documento->loadHTML('<?xml encoding="UTF-8">'.$portal->getContent());
    $dom = new DOMXPath($documento);
    expect($dom->query('//nav[@id="menu-portal-movil"]//summary[normalize-space(.)="Cambiar perfil"]')->length)->toBe(1);
    $this->actingAs($persona)->get(route('dashboard'))->assertOk();
    Livewire::actingAs($persona)->test(SelectorRolActivo::class)->call('cambiar', 'ADMIN')->assertRedirect(route('dashboard'));
    expect(session('rol_activo'))->toBe('CURADOR');
    Livewire::actingAs($persona)->test(SelectorRolActivo::class)->call('cambiar', 'PASANTE');
    expect(session('rol_activo'))->toBe('CURADOR')->and($persona->tieneRol(RolUsuario::PASANTE))->toBeFalse();
    Livewire::actingAs(User::factory()->depositante()->create())->test(GestionUsuarios::class)->assertForbidden();
});

test('el ayudante accede a descargas curatoriales y no administra permisos ni usuarios', function (): void {
    $ayudante = User::factory()->create(['rol' => RolUsuario::AYUDANTE_CURADOR]);
    $this->actingAs($ayudante)->get(route('dashboard'))->assertOk();
    $this->get(route('admin.botones'))->assertForbidden();
    $this->get(route('admin.usuarios'))->assertForbidden();
    expect(BotonesSistema::permitido('catalogo.completo'))->toBeTrue();
    Livewire::actingAs($ayudante)->test(GestionBotones::class)->assertForbidden();
});

test('el Técnico entra al inicio y puede elegir recepción aunque carezca del panel curatorial', function (): void {
    $persona = User::query()->where('email_normalizado', 'hernan.troya@yahoo.com')->first()
        ?? User::factory()->depositante()->create(['email' => 'hernan.troya@yahoo.com']);
    $persona->sincronizarRoles([RolUsuario::DEPOSITANTE, RolUsuario::AYUDANTE_CURADOR], RolUsuario::DEPOSITANTE);
    $rol = RolUsuario::AYUDANTE_CURADOR->value;

    DB::table('usuarios.permisos_botones')->updateOrInsert(
        ['boton' => 'panel.curador', 'rol' => $rol],
        ['ver' => false, 'usar' => false],
    );

    $this->actingAs($persona)->withSession(['rol_activo' => RolUsuario::DEPOSITANTE->value]);
    Livewire::test(SelectorRolActivo::class)->call('cambiar', $rol)->assertRedirect(route('dashboard'));
    expect(session('rol_activo'))->toBe($rol)
        ->and(BotonesSistema::permitido('panel.curador', $persona))->toBeFalse();
    $this->get(route('dashboard'))->assertOk()
        ->assertSeeText('Abre las pantallas asignadas a tu perfil desde el menú lateral.')
        ->assertSee(route('prestamos.receptor.depositos'));
    $this->get(route('prestamos.receptor.depositos'))->assertOk()->assertSeeText('Recepción física de lotes');
});

test('la matriz conserva permisos separados de ver y usar y bloquea HTTP y Livewire tras revocar', function (): void {
    $admin = User::factory()->administrador()->create();
    $tecnico = User::factory()->receptor()->create();
    Livewire::actingAs($admin)->test(GestionBotones::class)
        ->set('permisos.catalogo_completo.CURADOR.usar', false)
        ->set('permisos.catalogo_completo.AYUDANTE_CURADOR.usar', false)->call('guardar')->assertHasNoErrors();
    expect(BotonesSistema::permitido('catalogo.completo', $admin))->toBeTrue();
    $this->actingAs($tecnico);
    expect(BotonesSistema::visible('catalogo.completo'))->toBeTrue()->and(BotonesSistema::permitido('catalogo.completo'))->toBeFalse();
    $this->getJson(route('portal.descarga', ['exportacion' => 'datos']))->assertForbidden();
    Livewire::actingAs($tecnico)->test(PortalCatalogo::class)->call('descargarDatos')->assertForbidden();
    expect(BotonesSistema::permitido('catalogo.ipt'))->toBeTrue();
});

test('la matriz no puede divulgar el catálogo interno a perfiles externos ni guardar una edición obsoleta', function (): void {
    $admin = User::factory()->administrador()->create();
    $componente = Livewire::actingAs($admin)->test(GestionBotones::class);
    $componente->set('permisos.catalogo_completo.DEPOSITANTE.ver', true)->set('permisos.catalogo_completo.DEPOSITANTE.usar', true)
        ->call('guardar')->assertHasErrors('permisos');
    expect(DB::table('usuarios.permisos_botones')->count())->toBe(0);
    $primero = Livewire::actingAs($admin)->test(GestionBotones::class);
    $segundo = Livewire::actingAs($admin)->test(GestionBotones::class);
    $primero->call('guardar')->assertHasNoErrors();
    $segundo->call('guardar')->assertHasErrors('permisos');
    $admin->roles()->delete();
    $primero->call('guardar')->assertForbidden();
});

test('un perfil activo depositante no hereda los botones admin y una membresía revocada deja de servir', function (): void {
    $persona = User::factory()->conRoles(RolUsuario::DEPOSITANTE, RolUsuario::ADMIN)->create();
    $this->actingAs($persona);
    $persona->activarRol(RolUsuario::DEPOSITANTE);
    expect(BotonesSistema::permitido('catalogo.completo'))->toBeFalse();
    expect(\App\Support\DescargasCatalogo::equipoActivo())->toBeFalse();
    $persona->activarRol(RolUsuario::ADMIN);
    expect(BotonesSistema::permitido('catalogo.completo'))->toBeTrue();
    expect(\App\Support\DescargasCatalogo::equipoActivo())->toBeTrue();
    $persona->roles()->where('rol', 'CURADOR')->delete();
    expect(BotonesSistema::permitido('catalogo.completo'))->toBeFalse();
    expect($persona->nombreSaludo())->toBe(ucfirst(strtolower(explode(' ', $persona->first_name)[0])));
});

test('el comando de asignación agrega membresías sin crear cuentas ni elevarlas con valores desconocidos', function (): void {
    $persona = User::factory()->depositante()->create();
    $this->artisan('usuarios:asignar-perfiles', ['email' => $persona->email, 'roles' => ['ADMIN']])->assertSuccessful();
    expect($persona->fresh()->rolesAsignados()->all())->toContain(RolUsuario::DEPOSITANTE, RolUsuario::ADMIN);
    $this->artisan('usuarios:asignar-perfiles', ['email' => $persona->email, 'roles' => ['PASANTE', 'INVENTADO']])->assertFailed();
    expect($persona->fresh()->tieneRol(RolUsuario::PASANTE))->toBeFalse();
    $this->artisan('usuarios:asignar-perfiles', ['email' => 'ausente@example.org', 'roles' => ['ADMIN']])->assertFailed();
});
