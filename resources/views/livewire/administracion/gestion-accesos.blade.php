<div class="hub-workspace space-y-5 px-4 pb-6 pt-3 sm:px-6" data-testid="admin-accesos">
    <flux:heading size="xl" level="1" class="font-display">Usuarios, roles y accesos</flux:heading>

    <nav aria-label="Administración de accesos" class="flex flex-wrap gap-2 border-b border-border pb-3">
        @foreach(['permisos' => 'Roles y pantallas', 'usuarios' => 'Usuarios y perfiles', 'menu' => 'Entradas de menú', 'botones' => 'Botones del sistema'] as $clave => $etiqueta)
            <flux:button wire:key="accesos-panel-{{ $clave }}" wire:click="ver('{{ $clave }}')" :variant="$panel === $clave ? 'primary' : 'ghost'" :aria-pressed="$panel === $clave ? 'true' : 'false'">
                {{ $etiqueta }}
            </flux:button>
        @endforeach
    </nav>

    @switch($panel)
        @case('usuarios')
            <livewire:administracion.gestion-usuarios key="accesos-usuarios" />
            @break
        @case('menu')
            <livewire:administracion.gestion-menu-lateral key="accesos-menu" />
            @break
        @case('botones')
            <livewire:administracion.gestion-botones key="accesos-botones" />
            @break
        @default
            <div class="rounded-xl border border-border bg-surface p-4 space-y-4">
                <div class="grid gap-3 md:grid-cols-[1fr_1fr_1.5fr]">
                    <flux:select wire:model.live="perspectiva" label="Consultar por">
                        <flux:select.option value="rol">Perfil</flux:select.option>
                        <flux:select.option value="pantalla">Pantalla</flux:select.option>
                    </flux:select>
                    @if($perspectiva === 'rol')
                        <flux:select wire:model.live="rol" label="Perfil activo">
                            @foreach($roles as $id => $perfil)<flux:select.option :value="$id">{{ $perfil->etiqueta() }}</flux:select.option>@endforeach
                        </flux:select>
                    @endif
                    <flux:select wire:model.live="pantalla" label="Pantalla">
                        @foreach($pantallas as $ruta => $datos)<flux:select.option :value="$ruta">{{ $datos['titulo'] }} · {{ $datos['uri'] }}</flux:select.option>@endforeach
                    </flux:select>
                </div>
                @if($perspectiva === 'pantalla')
                    @if($controles !== [])
                        <flux:select wire:model.live="controlVista" label="Acceso que quieres consultar por perfil">
                            @foreach($controles as $clave => $etiqueta)<flux:select.option :value="$clave">{{ $etiqueta }}</flux:select.option>@endforeach
                        </flux:select>
                    @endif
                    <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3" aria-label="Perfiles de la pantalla">
                        @foreach($roles as $id => $perfil)
                            @php($modoActual = $permisos->modo($pantalla, $id, $controlVista))
                            <li>
                                <button type="button" wire:click="editarRol('{{ $id }}')" aria-pressed="{{ $rol === $id ? 'true' : 'false' }}"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg border border-border p-3 text-left aria-pressed:border-science-blue aria-pressed:bg-science-blue/5">
                                    <span>{{ $perfil->etiqueta() }}</span>
                                    <flux:badge size="sm">{{ $modoActual ? \App\Support\PermisosPantalla::MODOS[$modoActual] : ($controlVista === 'pantalla' ? $permisos->describirBase($pantalla, $perfil) : 'Heredado') }}</flux:badge>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($permisos->administracion($pantalla))
                    <p class="text-sm text-text-secondary">La administración de usuarios, roles y accesos está reservada al Administrador-Curador.</p>
                @else
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-medium">Entradas de menú</span>
                        @forelse(array_filter($menuOpciones, fn ($opcion) => $opcion['ruta'] === $pantalla) as $opcion)
                            <flux:badge size="sm">
                                {{ $opcion['texto'] }} · {{ $opcion['visible'] && (in_array($rol, $opcion['roles'], true) || ($opcion['todosLosPerfiles'] ?? false)) ? 'Visible para el perfil' : 'Oculta para el perfil' }}
                            </flux:badge>
                        @empty
                            <span class="text-sm text-text-secondary">Sin entrada directa.</span>
                        @endforelse
                        <flux:button size="sm" wire:click="ver('menu')">Editar menú</flux:button>
                    </div>
                @endif
            </div>

            @unless($permisos->administracion($pantalla))
                <details x-data="hubInspectorAccesos(@js($pantalla))" wire:key="inspector-accesos-{{ $pantalla }}" class="space-y-4 rounded-xl border border-border bg-surface p-4">
                    <summary class="cursor-pointer font-semibold">Inspeccionar botones y secciones de la pantalla</summary>
                    <div class="flex flex-col items-end gap-3 sm:flex-row">
                        <flux:input class="w-full" x-ref="direccion" :value="$direccion" label="Dirección dentro de HubDigital" placeholder="/ruta/del/expediente" />
                        <flux:button type="button" x-on:click="abrir">Abrir vista</flux:button>
                        <flux:button type="button" x-on:click="inspeccionar" x-bind:disabled="!visible">Cargar controles visibles</flux:button>
                    </div>
                    <p x-text="estado" role="status" class="text-sm text-text-secondary"></p>
                    <div wire:ignore>
                        <iframe x-ref="vista" x-show="visible" x-cloak title="Vista de la pantalla para inventariar sus controles"
                            class="h-[32rem] w-full rounded-md border border-border bg-white"></iframe>
                    </div>
                </details>
                <form wire:submit="guardar" class="space-y-3 rounded-xl border border-border bg-surface p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <flux:heading level="2" size="lg">Accesos de {{ $roles->get($rol)?->etiqueta() }}</flux:heading>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Guardar accesos</flux:button>
                    </div>
                    <p class="text-sm text-text-secondary">Ver permite consultar. Ver y usar habilita la acción cuando el perfil cumple los requisitos de la pantalla.</p>
                    @if(session('accesos-guardados'))<p class="text-bio-green" role="status">{{ session('accesos-guardados') }}</p>@endif
                    <flux:error name="reglas" />
                    <div class="divide-y divide-border">
                        @foreach($controles as $clave => $etiqueta)
                            <div wire:key="control-{{ sha1($pantalla.$rol.$clave) }}" class="grid items-center gap-2 py-2 sm:grid-cols-[1fr_13rem]">
                                <div>
                                    <span class="font-medium">{{ $etiqueta }}</span>
                                    @if(str_starts_with($clave, 'ui:'))
                                        <span class="block text-xs text-text-secondary">Elemento visible de la pantalla</span>
                                    @elseif($clave !== 'pantalla')
                                        <span class="block text-xs text-text-secondary">Acción del sistema</span>
                                    @endif
                                </div>
                                <flux:select wire:model="modos.{{ sha1($clave) }}" :aria-label="'Permiso para '.$etiqueta">
                                    @foreach(\App\Support\PermisosPantalla::MODOS as $valor => $nombre)
                                        <flux:select.option :value="$valor">{{ $nombre }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                        @endforeach
                    </div>
                </form>
            @endunless
    @endswitch
</div>
