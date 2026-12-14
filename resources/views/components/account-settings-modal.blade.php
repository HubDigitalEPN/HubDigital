@php
    $usuario = auth()->user();
    $mostrarRoles = $usuario->hasVerifiedEmail() && ! $usuario->must_change_password
        && (! $usuario->esUsuarioInterno() || $usuario->rolesAsignados()->count() > 1);
@endphp

<flux:modal name="account-settings" class="hub-account-settings-modal w-full max-w-5xl" x-data="{ section: 'profile' }"
    x-on:hub-cuenta-menu.window="section = 'menu'"
    x-on:resize.window="if (matchMedia('(min-width: 768px)').matches && ['menu', 'avisos'].includes(section)) section = 'profile'">
    <div class="hub-cuenta-contenido space-y-6" x-bind:data-seccion="section">
        <header class="hub-cuenta-cabecera flex items-start justify-between gap-5 border-b border-border pb-5">
            <div class="flex min-w-0 items-start gap-3">
                <button type="button" class="hub-cuenta-volver" x-show="section !== 'menu'" x-on:click="section = 'menu'" aria-label="Volver a Cuenta">
                    <flux:icon name="arrow-left" class="size-5" />
                </button>
                <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-blue-navy text-white shadow-sm">
                    <x-app-logo-icon class="size-7 fill-current" />
                </span>
                <div>
                    <flux:heading size="xl" level="2" class="font-display">Configuración de cuenta</flux:heading>

                </div>
            </div>
        </header>

        <div class="hub-cuenta-panel grid min-h-[28rem] gap-6 md:grid-cols-[12rem_minmax(0,1fr)]">
            <nav class="hub-settings-rail flex gap-2 overflow-x-auto border-b border-border pb-4 md:flex-col md:overflow-visible md:border-b-0 md:border-e md:pb-0 md:pe-5" aria-label="Secciones de configuración">
                <button type="button" x-on:click="section = 'profile'" x-bind:aria-current="section === 'profile' ? 'page' : null" class="hub-settings-rail__item">
                    <flux:icon name="user" class="size-5" />
                    <span><strong>Perfil</strong></span>
                </button>
                @if($mostrarRoles)
                    <button type="button" x-on:click="section = 'roles'" x-bind:aria-current="section === 'roles' ? 'page' : null" class="hub-settings-rail__item">
                        <flux:icon name="arrows-right-left" class="size-5" />
                        <span><strong>Roles</strong></span>
                    </button>
                @endif
                <button type="button" x-on:click="section = 'avisos'" class="hub-settings-rail__item hub-cuenta-movil">
                    <flux:icon name="bell" class="size-5" />
                    <span><strong>Avisos</strong></span>
                </button>
                <button type="button" x-on:click="section = 'security'" x-bind:aria-current="section === 'security' ? 'page' : null" class="hub-settings-rail__item">
                    <flux:icon name="lock-closed" class="size-5" />
                    <span><strong>Seguridad</strong></span>
                </button>
                <button type="button" x-on:click="section = 'danger'" x-bind:aria-current="section === 'danger' ? 'page' : null" class="hub-settings-rail__item hub-settings-rail__item--danger">
                    <flux:icon name="trash" class="size-5" />
                    <span><strong>Eliminar cuenta</strong></span>
                </button>
            </nav>

            <div class="hub-cuenta-secciones min-w-0">
                <section x-show="section === 'profile'" x-cloak aria-labelledby="settings-profile-title">
                    <div class="mb-5">
                        <h3 id="settings-profile-title" class="font-display text-xl font-semibold text-blue-navy">Perfil</h3>

                    </div>
                    <livewire:pages::settings.profile :modal-mode="true" :key="'account-settings-profile-'.auth()->id()" />
                    <div class="hub-cuenta-movil mt-6 border-t border-border pt-4" x-data>
                        <h4 class="font-semibold text-text-primary">Apariencia</h4>
                        <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Apariencia">
                            @foreach ([['light', 'sun', 'Claro'], ['dark', 'moon', 'Oscuro'], ['system', 'computer-desktop', 'Sistema']] as [$value, $icon, $label])
                                <button type="button" role="radio" x-on:click="$flux.appearance = '{{ $value }}'" x-bind:aria-checked="$flux.appearance === '{{ $value }}'" x-bind:data-selected="$flux.appearance === '{{ $value }}'" class="hub-appearance-choice">
                                    <flux:icon :name="$icon" class="size-4" />
                                    <span>{{ $label }}</span>
                                </button>
                            @endforeach
                        </div>
                        <details>
                            <summary class="cursor-pointer font-semibold text-text-primary">Información de la plataforma</summary>
                            <div class="mt-2 grid gap-1 text-sm text-science-blue">
                                @foreach (['privacidad' => 'Política de privacidad', 'terminos' => 'Términos de uso', 'licencia' => 'Licencia', 'citar' => 'Cómo citar', 'creditos' => 'Créditos'] as $enlace => $etiqueta)
                                    <a class="flex min-h-11 items-center" href="{{ route('portal.'.$enlace) }}">{{ $etiqueta }}</a>
                                @endforeach
                            </div>
                        </details>
                    </div>
                </section>

                <section class="hub-cuenta-movil" x-show="section === 'avisos'" x-cloak aria-labelledby="settings-avisos-title">
                    <h3 id="settings-avisos-title" class="font-display font-semibold text-blue-navy">Avisos del dispositivo</h3>
                    <x-pwa-install-button />
                    <x-pwa-notification-button />
                </section>

                @if($mostrarRoles)
                    <section x-show="section === 'roles'" x-cloak aria-labelledby="settings-roles-title">
                        <h3 id="settings-roles-title" class="font-display text-xl font-semibold text-blue-navy">Cambiar de rol</h3>

                        <livewire:selector-rol-activo />
                    </section>
                @endif

                <section x-show="section === 'security'" x-cloak aria-labelledby="settings-security-title">
                    <div class="mb-5">
                        <h3 id="settings-security-title" class="font-display text-xl font-semibold text-blue-navy">Seguridad</h3>

                    </div>
                    <div class="grid gap-3">
                        <a href="{{ route('security.edit') }}" wire:navigate class="group flex items-center gap-4 rounded-xl border border-border bg-surface p-4 transition hover:-translate-y-0.5 hover:border-bio-green/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-bio-green">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-bio-green/10 text-bio-green">
                                <flux:icon name="key" class="size-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <strong class="block text-sm text-text-primary">Cambiar contraseña</strong>

                            </span>
                            <flux:icon name="chevron-right" class="size-5 text-text-secondary transition group-hover:translate-x-0.5" />
                        </a>

                        <button type="button" class="hub-cuenta-movil hub-cuenta-eliminar" x-on:click="section = 'danger'">Eliminar cuenta</button>
                        <a href="{{ route('security.edit') }}" wire:navigate class="group flex items-center gap-4 rounded-xl border border-border bg-surface p-4 transition hover:-translate-y-0.5 hover:border-bio-green/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-bio-green">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-science-blue/10 text-science-blue">
                                <flux:icon name="shield-check" class="size-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <strong class="block text-sm text-text-primary">Verificación en dos pasos (2FA)</strong>

                            </span>
                            <flux:icon name="chevron-right" class="size-5 text-text-secondary transition group-hover:translate-x-0.5" />
                        </a>

                    </div>
                </section>

                <section x-show="section === 'danger'" x-cloak aria-labelledby="settings-danger-title">
                    <div class="rounded-lg border border-error/25 bg-error/5 p-5">
                        <h3 id="settings-danger-title" class="font-display text-xl font-semibold text-error">Eliminar cuenta</h3>
                        <p class="mt-2 max-w-xl text-sm leading-6 text-text-secondary">Esta acción elimina permanentemente tu cuenta y los recursos asociados. Se solicitará tu contraseña antes de continuar.</p>
                        <div class="mt-5">
                            <livewire:pages::settings.delete-user-form :key="'account-settings-delete-'.auth()->id()" />
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
    <div class="hub-cuenta-movil hub-hoja-movil__pie">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="hub-cuenta-salir" data-hub-logout-movil>Cerrar sesión</button>
        </form>
        <flux:modal.close>
            <button type="button" class="hub-hoja-movil__cerrar" aria-label="Cerrar configuración de cuenta">Cerrar</button>
        </flux:modal.close>
    </div>
</flux:modal>
