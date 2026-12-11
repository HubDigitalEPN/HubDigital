<section @class(['p-6 space-y-3', 'hub-inicio-tecnico-escritorio' => $rol === \App\Enums\RolUsuario::AYUDANTE_CURADOR])>
    <h1 class="text-2xl font-semibold">{{ $rol->etiqueta() }}</h1>
    <p>Abre las pantallas asignadas a tu perfil desde el menú lateral.</p>
</section>
