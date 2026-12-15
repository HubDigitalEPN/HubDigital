<?php

declare(strict_types=1);

namespace App\Livewire\Administracion;

use App\Enums\RolUsuario;
use App\Models\PerfilPersonalizado;
use App\Support\MenuLateral;
use App\Support\PermisosPantalla;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Usuarios, roles y accesos')]
final class GestionAccesos extends Component
{
    #[Url(as: 'panel')]
    public string $panel = 'permisos';

    public string $perspectiva = 'rol';

    public string $rol = 'AYUDANTE_CURADOR';

    public string $pantalla = 'prestamos.receptor.depositos';

    public string $direccion = '';

    public string $controlVista = 'pantalla';

    #[Locked] public string $revision = '';

    public array $modos = [];

    public function boot(): void
    {
        request()->attributes->set('administracion_sensible', true);
        abort_unless(auth()->user()?->rolActivo() === RolUsuario::CURADOR, 403);
    }

    public function mount(): void
    {
        $this->panel = match (request()->route()?->getName()) {
            'admin.usuarios' => 'usuarios',
            'admin.botones' => 'botones',
            'admin.menu-lateral' => 'menu',
            default => in_array($this->panel, ['usuarios', 'permisos', 'menu', 'botones'], true) ? $this->panel : 'permisos',
        };
        if ($this->panel === 'permisos') {
            $this->cargar();
        }
    }

    public function ver(string $panel): void
    {
        abort_unless(in_array($panel, ['usuarios', 'permisos', 'menu', 'botones'], true), 404);
        $this->panel = $panel;
        if ($panel === 'permisos') {
            $this->cargar();
        }
    }

    public function updatedRol(): void
    {
        $this->cargar();
    }

    public function updatedPantalla(): void
    {
        $this->controlVista = 'pantalla';
        $this->cargar();
    }

    public function editarRol(string $rol): void
    {
        $this->rol = $rol;
        $this->cargar();
    }

    public function registrarElementos(array $elementos): void
    {
        $permisos = $this->seleccion();
        $inventario = [];
        foreach (array_slice($elementos, 0, 1500, true) as $clave => $datos) {
            if (is_string($clave) && preg_match('/^ui:[a-f0-9]{32}$/D', $clave) && is_string($datos['etiqueta'] ?? null)) {
                $metodo = $datos['metodo'] ?? null;
                $inventario[] = [
                    'ruta' => $this->pantalla,
                    'control' => $clave,
                    'etiqueta' => Str::limit($datos['etiqueta'], 115, ''),
                    'metodo' => is_string($metodo) && preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,119}$/D', $metodo) ? $metodo : null,
                ];
            }
        }
        $permisos->registrar($this->pantalla, $inventario);
        $cambios = $this->modos;
        $this->cargar();
        $this->modos = array_replace($this->modos, $cambios);
    }

    public function guardar(): void
    {
        $permisos = $this->seleccion();
        $preferencias = [];
        foreach ($this->controles($permisos) as $clave => $etiqueta) {
            $modo = $this->modos[sha1($clave)] ?? 'heredado';
            abort_unless(is_string($modo) && isset(PermisosPantalla::MODOS[$modo]), 422);
            $metodo = $permisos->inventario($this->pantalla)[$clave]->metodo ?? $permisos->reglas($this->pantalla, $this->rol)[$clave]->metodo ?? null;
            $preferencias[$clave] = [$modo, $etiqueta, $metodo];
        }
        $permisos->guardar($this->pantalla, $this->rol, $preferencias, $this->revision, auth()->user());
        $this->cargar();
        session()->flash('accesos-guardados', 'Accesos guardados para el perfil seleccionado.');
    }

    private function seleccion(): PermisosPantalla
    {
        $permisos = app(PermisosPantalla::class);
        abort_unless(isset($permisos->catalogo()[$this->pantalla]) && PerfilPersonalizado::resolver($this->rol), 422);
        abort_if($permisos->administracion($this->pantalla), 403);

        return $permisos;
    }

    private function cargar(): void
    {
        $permisos = app(PermisosPantalla::class);
        if ($permisos->administracion($this->pantalla)) {
            $this->modos = [];
            return;
        }
        $this->seleccion();
        $this->revision = $permisos->huella($this->pantalla, $this->rol);
        $reglas = $permisos->reglas($this->pantalla, $this->rol);
        $this->modos = [];
        foreach ($this->controles($permisos) as $clave => $etiqueta) {
            $this->modos[sha1($clave)] = $reglas[$clave]->modo ?? 'heredado';
        }
        $this->direccion = $permisos->catalogo()[$this->pantalla]['url'] ?? '';
    }

    private function controles(PermisosPantalla $permisos): array
    {
        $controles = ['pantalla' => 'Abrir la pantalla'] + $permisos->catalogoControles($this->pantalla);
        foreach ($permisos->reglas($this->pantalla, $this->rol) as $clave => $regla) {
            if (str_starts_with($clave, 'ui:')) {
                $controles[$clave] = $regla->etiqueta;
            }
        }

        return $controles + array_map(static fn ($fila) => $fila->etiqueta, $permisos->inventario($this->pantalla));
    }

    private function entradasDePantalla(MenuLateral $menu, RolUsuario|PerfilPersonalizado $perfil): array
    {
        $opciones = $menu->opciones();
        $entradas = array_filter($opciones, fn (array $opcion): bool => $opcion['ruta'] === $this->pantalla);
        if (!$entradas) {
            return [];
        }

        // La consulta inversa debe reflejar también los límites del grupo y el acceso del perfil.
        $arbol = $menu->visiblePara($perfil, $opciones);
        $movil = $menu->paraDispositivo($arbol, 'movil');
        $escritorio = $menu->paraDispositivo($arbol, 'escritorio');
        foreach ($entradas as $clave => $entrada) {
            $grupo = $entrada['grupo'];
            $enMovil = isset($movil[$clave]) || isset($movil[$grupo]['hijos'][$clave]);
            $enEscritorio = isset($escritorio[$clave]) || isset($escritorio[$grupo]['hijos'][$clave]);
            $entradas[$clave]['alcance'] = match (true) {
                $enMovil && $enEscritorio => MenuLateral::DISPOSITIVOS['ambos'],
                $enMovil => MenuLateral::DISPOSITIVOS['movil'],
                $enEscritorio => MenuLateral::DISPOSITIVOS['escritorio'],
                default => 'Oculta para el perfil',
            };
        }

        return $entradas;
    }

    public function render(PermisosPantalla $permisos, MenuLateral $menu): View
    {
        $pantallas = $this->panel === 'permisos' ? $permisos->catalogo() : [];
        $roles = $this->panel === 'permisos' ? PerfilPersonalizado::perfiles() : collect();
        $menuOpciones = $roles->has($this->rol) ? $this->entradasDePantalla($menu, $roles->get($this->rol)) : [];
        $controles = $this->panel === 'permisos' && !$permisos->administracion($this->pantalla)
            ? $this->controles($permisos) : [];

        return view('livewire.administracion.gestion-accesos', compact('pantallas', 'roles', 'menuOpciones', 'controles', 'permisos'));
    }
}
