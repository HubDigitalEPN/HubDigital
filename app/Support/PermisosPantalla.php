<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\RolUsuario;
use App\Models\PerfilPersonalizado;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PermisosPantalla
{
    public const TABLA = 'usuarios.permisos_pantalla';

    public const MODOS = ['heredado' => 'Heredar', 'oculto' => 'Sin acceso', 'consulta' => 'Ver', 'uso' => 'Ver y usar'];

    public const ADMINISTRACION = ['admin.accesos', 'admin.usuarios', 'admin.botones', 'admin.menu-lateral'];

    private ?bool $disponible = null;

    private array $cargados = [];

    private array $inventario = [];

    public function contexto(): array
    {
        $ruta = request()->route()?->getName();
        $rol = auth()->user()?->rolActivo();
        $reglas = $ruta && $rol ? $this->reglas($ruta, $rol->value) : [];

        return ['ruta' => $ruta, 'modos' => json_encode(array_map(fn ($regla) => $regla->modo, $reglas), JSON_THROW_ON_ERROR)];
    }

    public function describirBase(string $ruta, RolUsuario|PerfilPersonalizado $rol): string
    {
        if ($this->administracion($ruta) || in_array($ruta, ['prestamos.curador.deposito.acta', 'prestamos.curador.deposito.acta.firmar'], true)) {
            return $rol === RolUsuario::CURADOR ? 'Administrador-Curador' : 'Reservado a Curaduría';
        }
        $menu = app(MenuLateral::class);
        $definicion = $menu->definiciones()[$ruta] ?? null;
        if ($definicion) {
            return ($definicion['todosLosPerfiles'] ?? false) || in_array($rol, $definicion['roles'], true)
                || $menu->accesoDelegado($ruta, $rol) ? 'Acceso del perfil' : 'Sin acceso asignado';
        }

        return 'Según el expediente y la ruta';
    }

    public function catalogo(): array
    {
        $menu = app(MenuLateral::class)->definiciones();
        $pantallas = [];
        foreach (Route::getRoutes()->getRoutes() as $ruta) {
            $nombre = $ruta->getName();
            if (!$nombre || !in_array('GET', $ruta->methods(), true)
                || (!isset($menu[$nombre]) && !in_array('verified', $ruta->gatherMiddleware(), true))
                || in_array($nombre, array_diff(self::ADMINISTRACION, ['admin.accesos']), true)) {
                continue;
            }
            $pantallas[$nombre] = [
                'titulo' => $menu[$nombre]['texto'] ?? Str::headline(substr($nombre, strrpos($nombre, '.') + 1)),
                'uri' => '/'.$ruta->uri(),
                'url' => $ruta->parameterNames() === [] ? route($nombre, absolute: false) : null,
            ];
        }

        return $pantallas;
    }

    public function catalogoControles(string $pantalla): array
    {
        $controles = [];
        $alcance = config('permisos-menu', [])[$pantalla] ?? [];
        foreach ($alcance['funciones'] ?? [] as $clave => $datos) {
            $controles['funcion:'.$clave] = $datos['etiqueta'];
        }
        $componente = Route::getRoutes()->getByName($pantalla)?->getControllerClass();
        if ($componente && is_subclass_of($componente, Component::class)) {
            foreach ((new ReflectionClass($componente))->getMethods(ReflectionMethod::IS_PUBLIC) as $metodo) {
                if ($metodo->getDeclaringClass()->getName() !== $componente
                    || preg_match('/^(?:__|mount$|boot|render|updated|updating|hydrate|dehydrate|generarUrl|placeholder)/', $metodo->name)) {
                    continue;
                }
                $controles['metodo:'.$metodo->name] = Str::headline($metodo->name);
            }
        }
        foreach (Route::getRoutes()->getRoutes() as $ruta) {
            $nombre = $ruta->getName();
            if (!$nombre || in_array('GET', $ruta->methods(), true)) {
                continue;
            }
            if (array_key_exists($nombre, $alcance['rutas'] ?? []) || str_starts_with($nombre, $pantalla.'.')) {
                $controles['ruta:'.$nombre] = Str::headline(substr($nombre, strrpos($nombre, '.') + 1));
            }
        }

        return $controles;
    }

    public function reglas(string $pantalla, string $rol): array
    {
        $disponible = $this->disponible ??= Schema::hasTable(self::TABLA);
        if (!$disponible) {
            return [];
        }

        $this->cargados[$rol] ??= DB::table(self::TABLA)->where('rol', $rol)->orderBy('control')->get()
            ->groupBy('ruta')->map(fn ($filas) => $filas->keyBy('control')->all())->all();

        return $this->cargados[$rol][$pantalla] ?? [];
    }

    public function inventario(string $pantalla): array
    {
        return $this->inventario[$pantalla] ??= DB::table('usuarios.controles_pantalla')
            ->where('ruta', $pantalla)->orderBy('etiqueta')->get()->keyBy('control')->all();
    }

    public function registrar(string $pantalla, array $elementos): void
    {
        foreach (array_chunk($elementos, 250) as $grupo) {
            DB::table('usuarios.controles_pantalla')->upsert($grupo, ['ruta', 'control'], ['etiqueta', 'metodo']);
        }
        unset($this->inventario[$pantalla]);
    }

    public function modo(string $pantalla, string $rol, string $control = 'pantalla'): ?string
    {
        return $this->reglas($pantalla, $rol)[$control]->modo ?? null;
    }

    public function huella(string $pantalla, string $rol): string
    {
        return hash('sha256', json_encode($this->reglas($pantalla, $rol), JSON_THROW_ON_ERROR));
    }

    public function guardar(string $pantalla, string $rol, array $controles, string $huella, User $actor): void
    {
        DB::transaction(function () use ($pantalla, $rol, $controles, $huella, $actor): void {
            DB::statement('LOCK TABLE usuarios.permisos_pantalla IN EXCLUSIVE MODE');
            unset($this->cargados[$rol]);
            if (!hash_equals($this->huella($pantalla, $rol), $huella)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reglas' => 'Otro administrador modificó estos accesos. Recarga la configuración.']);
            }
            foreach ($controles as $control => [$modo, $etiqueta, $metodo]) {
                $clave = ['ruta' => $pantalla, 'rol' => $rol, 'control' => $control];
                if ($modo === 'heredado') {
                    DB::table(self::TABLA)->where($clave)->delete();
                    continue;
                }
                DB::table(self::TABLA)->upsert([$clave + [
                    'modo' => $modo, 'etiqueta' => $etiqueta, 'metodo' => $metodo, 'actualizado_por' => $actor->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['ruta', 'rol', 'control'], ['modo', 'etiqueta', 'metodo', 'actualizado_por', 'updated_at']);
            }
            unset($this->cargados[$rol]);
        });
    }

    public function verificarRuta(string $ruta, User $usuario, bool $lectura): void
    {
        if ($this->administracion($ruta)) {
            abort_unless($usuario->rolActivo() === RolUsuario::CURADOR, 403);

            return;
        }
        $rol = $usuario->rolActivo()->value;
        $modo = $this->modo($ruta, $rol);
        abort_if($modo === 'oculto' || ($modo === 'consulta' && !$lectura), 403);
        foreach (config('permisos-menu', []) as $pantalla => $datos) {
            if (!array_key_exists($ruta, $datos['rutas'] ?? [])) {
                continue;
            }
            $funcion = $datos['rutas'][$ruta];
            $modos = [$this->modo($pantalla, $rol), $this->modo($pantalla, $rol, 'ruta:'.$ruta)];
            if ($funcion !== null) {
                $modos[] = $this->modo($pantalla, $rol, 'funcion:'.$funcion);
            }
            abort_if(in_array('oculto', $modos, true) || (!$lectura && in_array('consulta', $modos, true)), 403);
        }
    }

    public function verificarAccion(Component $componente, string $metodo, User $usuario): void
    {
        try {
            $ruta = Route::getRoutes()->match(Request::create('/'.ltrim(Livewire::originalPath(), '/'), 'GET'))->getName();
        } catch (HttpExceptionInterface) {
            return;
        }
        if (!$ruta) {
            return;
        }
        $rol = $usuario->rolActivo()->value;
        $consulta = config('permisos-menu', [])[$ruta]['consulta']['metodos'] ?? [];
        $lectura = in_array($metodo, [...$consulta, '$refresh', 'gotoPage', 'nextPage', 'previousPage', 'setPage', 'buscar', 'cambiarVista', 'cerrarQr'], true);
        $this->verificarRuta($ruta, $usuario, $lectura);
        $modo = $this->modo($ruta, $rol, 'metodo:'.$metodo);
        $modoPantalla = $this->modo($ruta, $rol);
        abort_if(in_array($modo, ['oculto', 'consulta'], true) || ($modoPantalla === 'consulta' && !$lectura), 403);
        foreach ($this->reglas($ruta, $rol) as $regla) {
            abort_if($regla->metodo === $metodo && in_array($regla->modo, ['oculto', 'consulta'], true), 403);
        }
        foreach ((config('permisos-menu', [])[$ruta]['funciones'] ?? []) as $clave => $datos) {
            if (in_array($metodo, $datos['metodos'] ?? [], true)) {
                abort_if(in_array($this->modo($ruta, $rol, 'funcion:'.$clave), ['oculto', 'consulta'], true), 403);
            }
        }
    }

    public function administracion(string $ruta): bool
    {
        return in_array($ruta, self::ADMINISTRACION, true);
    }
}
