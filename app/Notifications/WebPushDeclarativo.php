<?php

declare(strict_types=1);

namespace App\Notifications;

use NotificationChannels\WebPush\WebPushMessage;

final class WebPushDeclarativo extends WebPushMessage
{
    public function toArray(): array
    {
        $datos = parent::toArray();
        $inicio = url('/');
        $destino = url($datos['data']['url'] ?? '/dashboard');
        $navegacion = $destino === $inicio || str_starts_with($destino, $inicio.'/') ? $destino : route('dashboard');

        // Los clientes anteriores siguen leyendo los campos de primer nivel.
        return $datos + [
            'web_push' => 8030,
            'notification' => [
                'title' => $datos['title'],
                'body' => $datos['body'],
                'lang' => 'es',
                'tag' => $datos['tag'],
                'navigate' => $navegacion,
            ],
        ];
    }
}
