<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PermisosPantalla;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ControlPermisosPantalla
{
    public function handle(Request $request, Closure $siguiente): Response
    {
        $ruta = $request->route()?->getName();
        if ($request->user() && $ruta && $ruta !== 'livewire.update') {
            app(PermisosPantalla::class)->verificarRuta($ruta, $request->user(), $request->isMethodSafe());
        }

        return $siguiente($request);
    }
}
