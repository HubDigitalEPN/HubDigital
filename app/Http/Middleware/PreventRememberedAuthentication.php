<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as ResponseCookie;
use Symfony\Component\HttpFoundation\Response;

/** Admite únicamente las cookies persistentes emitidas con el consentimiento actual. */
final class PreventRememberedAuthentication
{
    private const CONSENT_COOKIE = 'hubdigital_pwa_session';

    public function handle(Request $request, Closure $next): Response
    {
        $nombre = Auth::guard('web')->getRecallerName();
        $recuerdo = $request->cookie($nombre);
        $consentimiento = $request->cookie(self::CONSENT_COOKIE);
        if ($request->cookies->has($nombre) && (! is_string($recuerdo) || ! is_string($consentimiento)
            || ! hash_equals(hash('sha256', $recuerdo), $consentimiento))) {
            $request->cookies->remove($nombre);
            Cookie::expire($nombre);
            Cookie::expire(self::CONSENT_COOKIE);
        }

        if ($request->routeIs('login.store')) {
            $recordar = $request->boolean('mantener_sesion_app')
                && ($request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true));
            $request->merge(['remember' => $recordar]);
            if (! $recordar) Cookie::expire($nombre);
        }

        $response = $next($request);
        $cookie = Cookie::queued($nombre);

        // Fortify emite la cookie después de validar también el segundo factor, cuando aplica.
        if ($cookie && ! $cookie->isCleared() && $cookie->getValue()) {
            Cookie::queue(ResponseCookie::create(
                self::CONSENT_COOKIE,
                hash('sha256', $cookie->getValue()),
                $cookie->getExpiresTime(),
                $cookie->getPath(),
                $cookie->getDomain(),
                $cookie->isSecure(),
                sameSite: $cookie->getSameSite(),
            ));
        } elseif ($cookie || $request->routeIs('logout')) {
            Cookie::expire(self::CONSENT_COOKIE);
        }

        return $response;
    }
}
