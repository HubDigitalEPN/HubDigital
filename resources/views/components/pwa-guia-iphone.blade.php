<span x-data x-cloak x-show="window.hubPwaInstall?.guiaIphone">
    <button type="button" class="hub-install-button min-h-11" x-on:click="$refs.ayuda.showModal()" aria-haspopup="dialog">
        <flux:icon name="arrow-down-tray" class="size-4" />
        Cómo instalar en iPhone
    </button>
    <dialog x-ref="ayuda" class="hub-install-help" aria-label="Instalar Laboratorio de Invertebrados en iPhone">
        <h2>Instalar Laboratorio de Invertebrados</h2>
        <ol class="list-decimal space-y-2 pl-5 text-sm">
            <li>En Safari, toca <strong>Compartir</strong>.</li>
            <li>Elige <strong>Agregar a Inicio</strong> y <strong>Agregar</strong>.</li>
            <li>Abre el Laboratorio de Invertebrados desde su icono de inicio.</li>
        </ol>
        <form method="dialog"><button autofocus>Entendido</button></form>
    </dialog>
</span>
