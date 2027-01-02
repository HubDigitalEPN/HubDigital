<div x-show="dialogo" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-blue-navy/75 p-4" role="presentation">
    <section role="dialog" aria-modal="true" aria-labelledby="titulo-firma-solicitud" x-trap.inert.noscroll="dialogo" x-on:click.outside="cerrarDialogo()" class="hub-signature-dialog space-y-3 rounded-xl border border-border bg-surface p-4 text-text-primary shadow-2xl">
        <div class="flex items-start justify-between gap-3">
            <div><h3 id="titulo-firma-solicitud" class="text-lg font-semibold">Firma electrónica del oficio</h3></div>
            <button type="button" x-on:click="cerrarDialogo()" x-bind:disabled="estado === 'procesando'" class="cursor-pointer rounded border border-border px-2 text-xl" aria-label="Cerrar diálogo de firma">×</button>
        </div>
        <flux:select x-model="metodo" label="Método de firma" x-on:change="limpiarCamposCredenciales(); error = ''" x-bind:disabled="estado === 'procesando'">
            <option value="archivo">Certificado .p12 o .pfx</option><option value="token">Token USB</option>
        </flux:select>
        <p x-show="metodo === 'token'" class="text-xs text-text-secondary">Conecta tu token y abre el conector HubDigital en este equipo. <a href="{{ route('depositos.firmador.token.kit') }}" class="underline text-science-blue">Descargar conector USB</a></p>
        <div x-show="metodo === 'archivo'" class="hub-certificate-field">
            <label for="certificado-solicitud" class="text-sm font-semibold">Archivo del certificado (.p12 o .pfx)</label>
            <div class="hub-certificate-drop hub-file-picker"
                x-bind:class="{ 'is-dragging': arrastrandoCertificado, 'has-file': nombreCertificado, 'has-error': errorCertificado }"
                x-on:dragover.prevent.stop="arrastrandoCertificado = estado !== 'procesando'"
                x-on:dragleave="arrastrandoCertificado = false"
                x-on:drop.prevent.stop="seleccionarCertificado($event.dataTransfer.files, true)">
                <input id="certificado-solicitud" x-ref="certificado" type="file" accept=".p12,.pfx,application/x-pkcs12"
                    aria-describedby="certificado-solicitud-seleccion error-certificado-solicitud"
                    x-bind:aria-invalid="Boolean(errorCertificado).toString()" x-bind:disabled="estado === 'procesando' || metodo !== 'archivo'"
                    x-on:change="seleccionarCertificado($event.target.files)" required />
                <span class="hub-certificate-symbol hub-file-picker__icon" aria-hidden="true">
                    <flux:icon name="arrow-up-tray" x-show="!nombreCertificado" />
                    <flux:icon name="document-check" x-show="nombreCertificado" x-cloak />
                </span>
                <span id="certificado-solicitud-seleccion" role="status" aria-atomic="true" class="hub-certificate-info">
                    <strong x-text="arrastrandoCertificado ? 'Suelta el certificado aquí' : nombreCertificado || 'Arrastra el certificado aquí'"></strong>
                    <span x-text="nombreCertificado ? tamanoCertificado : 'Un archivo .p12 o .pfx de hasta 5 MB'"></span>
                </span>
                <span class="hub-certificate-choose" aria-hidden="true" x-text="nombreCertificado ? 'Cambiar' : 'Seleccionar archivo'"></span>
                <button type="button" class="hub-certificate-remove" x-show="nombreCertificado" x-cloak
                    aria-label="Quitar certificado" title="Quitar certificado" x-on:click="quitarCertificado()"
                    x-bind:disabled="estado === 'procesando'">
                    <flux:icon name="x-mark" class="size-5" aria-hidden="true" />
                </button>
            </div>
            <p id="error-certificado-solicitud" x-show="errorCertificado" x-cloak role="alert"
                class="text-sm text-error" x-text="errorCertificado"></p>
        </div>
        <flux:field x-show="metodo === 'token' && tokenCertificados.length > 1">
            <flux:label for="token-certificado">Certificado del token</flux:label>
            <select id="token-certificado" x-model="tokenAlias" class="w-full rounded border border-border p-2" x-bind:disabled="estado === 'procesando'"><option value="">Selecciona un certificado</option><template x-for="cert in tokenCertificados" :key="cert.alias"><option :value="cert.alias" x-text="cert.nombre"></option></template></select>
        </flux:field>
        <div class="relative">
            <flux:input id="clave-firma-solicitud" x-ref="clave" type="password" x-bind:type="claveVisible ? 'text' : 'password'"
                autocomplete="off" label="Clave del certificado o PIN del token" class:input="pr-12"
                x-bind:disabled="estado === 'procesando'" x-bind:aria-invalid="Boolean(error).toString()" aria-describedby="error-firma-solicitud" required />
            <button type="button" class="absolute bottom-0 right-0 flex size-11 cursor-pointer items-center justify-center text-text-secondary"
                x-on:click="claveVisible = !claveVisible" x-bind:disabled="estado === 'procesando'"
                x-bind:aria-label="claveVisible ? 'Ocultar clave' : 'Mostrar clave'" aria-controls="clave-firma-solicitud">
                <flux:icon name="eye" class="size-5" x-show="!claveVisible" aria-hidden="true" />
                <flux:icon name="eye-slash" class="size-5" x-show="claveVisible" x-cloak aria-hidden="true" />
            </button>
        </div>

        <p id="error-firma-solicitud" x-ref="errorFirma" x-show="error" x-cloak role="alert" class="text-sm text-error" x-text="error"></p>
        <div class="flex flex-wrap items-center justify-end gap-2">
            <flux:button variant="ghost" x-on:click="cerrarDialogo()" x-bind:disabled="estado === 'procesando'">Cancelar</flux:button>
            <flux:button variant="primary" icon="lock-closed" x-on:click="firmar" x-bind:disabled="estado === 'procesando' || pdfPreparando" x-bind:aria-busy="(estado === 'procesando' || pdfPreparando).toString()">
                <span x-show="estado !== 'procesando'">Firmar solicitud</span>
                <span x-show="estado === 'procesando'" role="status">Firmando…</span>
            </flux:button>
        </div>
    </section>
</div>
