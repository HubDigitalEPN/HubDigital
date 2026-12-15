<span x-data x-cloak x-show="window.hubPwaInstall?.guiaIphone">
    <button type="button" class="hub-install-button min-h-11" x-on:click="$refs.ayuda.showModal()" aria-haspopup="dialog">
        <flux:icon name="arrow-down-tray" class="size-4" />
        Cómo instalar en iPhone
    </button>
    <dialog x-ref="ayuda" class="hub-install-help" aria-label="Instalar HubDigital en iPhone">
        <h2>Instalar HubDigital</h2>
        <ol class="list-decimal space-y-2 pl-5 text-sm">
            <li>En Safari, toca <strong>Compartir</strong>.</li>
            <li>Elige <strong>Agregar a Inicio</strong> y confirma. Deja activado <strong>Abrir como app web</strong> si aparece.</li>
            <li>Abre HubDigital desde su icono en Inicio.</li>
        </ol>
        <form method="dialog"><button autofocus>Entendido</button></form>
    </dialog>
</span>
