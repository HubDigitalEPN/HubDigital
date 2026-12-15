<#
.SYNOPSIS
Valida, publica en Git y crea un paquete de despliegue OCI para HubDigital.

El comando compila y comprueba el codigo actual del repositorio en una sola
ejecucion. Reutiliza dependencias con el mismo lock y mantiene el alcance tecnico.

Publica exclusivamente en main de HubDigitalEPN/HubDigital. Antes de publicar
exige cobertura completa mediante ejecucion o evidencia integral vigente. Las opciones de omision se conservan
para mostrar un error claro: ya no pueden producir un paquete para main.
Solicita un token de HubDigital de forma oculta, o usa HUBDIGITAL_GITHUB_TOKEN
si ya existe en el entorno. No consulta el gestor global de credenciales de Git.

.EXAMPLE
crear-paquete-oci -DescripcionCambio "actualiza solicitudes de deposito"
# Destino W por defecto: deja el paquete listo en artifacts/oci.

.EXAMPLE
crear-paquete-oci -Destino W -DescripcionCambio "paquete local"

.EXAMPLE
crear-paquete-oci -Destino LP -DescripcionCambio "paquete para produccion"
# Copia a la VM PROD; la preparacion y activacion siguen siendo manuales.

.EXAMPLE
crear-paquete-oci -SoloValidacionLocal -DescripcionCambio "revision local"
# Compila y ejecuta los controles tecnicos del codigo actual; termina
# antes de registrar, publicar o empaquetar. Sin credenciales ni OCI.
#>
[CmdletBinding()]
param(
    [string]$Proyecto,
    [ValidateSet('W', 'LD', 'LP')] [string]$Destino = 'W',
    [string]$DirectorioSalida,
    [string]$DescripcionCambio,
    [switch]$SoloValidacionLocal,
    [switch]$ValidacionAgente,
    [switch]$Integral,
    [switch]$OmitirCompilacion,
    [switch]$OmitirPruebasPHP,
    [Alias('OmitirPruebasPostgreSQL', 'SoloFrontend')]
    [switch]$SinPostgres
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$directorioScript = Split-Path -Parent $MyInvocation.MyCommand.Path
$raizRepositorio = Split-Path -Parent (Split-Path -Parent $directorioScript)
if ([string]::IsNullOrWhiteSpace($Proyecto)) { $Proyecto = $raizRepositorio }

function Invoke-Comando {
    param(
        [Parameter(Mandatory)] [string]$Programa,
        [Parameter(Mandatory)] [string[]]$Argumentos,
        [Parameter(Mandatory)] [string]$Descripcion,
        [string]$DirectorioTrabajo
    )

    Write-Host "`n==> $Descripcion" -ForegroundColor Cyan
    $relojComando = [Diagnostics.Stopwatch]::StartNew()
    if ($DirectorioTrabajo) { Push-Location $DirectorioTrabajo }
    try {
        # .gitattributes ya fija LF. En Windows, Git avisa por cada archivo CRLF
        # aunque la conversion sea correcta; ese ruido puede saturar la consola.
        # PowerShell desenvuelve un array de un elemento al salir de `if`.
        # Mantener string[] evita que el splatting divida una ruta en letras.
        [string[]]$argumentosEjecucion = @($Argumentos)
        if ([IO.Path]::GetFileNameWithoutExtension($Programa) -eq 'git') {
            $argumentosEjecucion = @('-c', 'core.safecrlf=false') + $argumentosEjecucion
        }
        & $Programa @argumentosEjecucion
        if ($LASTEXITCODE -ne 0) { throw "Fallo: $Descripcion (codigo $LASTEXITCODE)." }
    }
    finally {
        if ($DirectorioTrabajo) { Pop-Location }
        Write-Host ('Tiempo: {0:N1} s | {1}' -f $relojComando.Elapsed.TotalSeconds, $Descripcion) -ForegroundColor DarkGray
    }
}

function Get-TokenGitHubHubDigital {
    $token = $env:HUBDIGITAL_GITHUB_TOKEN
    if ([string]::IsNullOrWhiteSpace($token)) {
        if (-not [Environment]::UserInteractive) {
            throw 'Falta HUBDIGITAL_GITHUB_TOKEN. Ejecute el paquete interactivamente o entregue el token en esa variable de entorno.'
        }
        $tokenSeguro = Read-Host 'Token GitHub con escritura en HubDigitalEPN/HubDigital' -AsSecureString
        $puntero = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($tokenSeguro)
        try {
            $token = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($puntero)
        }
        finally {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($puntero)
        }
    }
    if ([string]::IsNullOrWhiteSpace($token)) { throw 'El token GitHub de HubDigital no puede estar vacio.' }
    return $token.Trim()
}

function Invoke-GitOficial {
    param(
        [Parameter(Mandatory)] [string[]]$Argumentos,
        [Parameter(Mandatory)] [string]$Descripcion
    )

    if ($SoloValidacionLocal) { throw 'La validacion local no admite operaciones remotas de Git.' }
    # Solo estas operaciones de origin reciben la credencial de HubDigital.
    # La configuracion de Git Credential Manager de otros repositorios no se toca.
    $nombres = @('GIT_CONFIG_COUNT', 'GIT_CONFIG_KEY_0', 'GIT_CONFIG_VALUE_0',
        'GIT_TERMINAL_PROMPT', 'GIT_TRACE_REDACT')
    $anteriores = @{}
    foreach ($nombre in $nombres) {
        $anteriores[$nombre] = [Environment]::GetEnvironmentVariable($nombre, 'Process')
    }
    try {
        $env:GIT_CONFIG_COUNT = '1'
        $env:GIT_CONFIG_KEY_0 = "http.$($repositorioGit).git.extraHeader"
        $env:GIT_CONFIG_VALUE_0 = "AUTHORIZATION: basic $autorizacionGit"
        $env:GIT_TERMINAL_PROMPT = '0'
        $env:GIT_TRACE_REDACT = '1'
        # El valor vacio en -c desactiva los helpers heredados. En PowerShell
        # 5.1, una variable de entorno vacia se elimina y no sirve para esto.
        Invoke-Comando -Programa 'git.exe' -Argumentos (@('-c', 'credential.helper=') + $Argumentos) -Descripcion $Descripcion
    }
    finally {
        foreach ($nombre in $nombres) {
            [Environment]::SetEnvironmentVariable($nombre, $anteriores[$nombre], 'Process')
        }
    }
}

function Convertir-NombreSeguro {
    param([Parameter(Mandatory)] [string]$Texto)

    $normalizado = $Texto.Normalize([Text.NormalizationForm]::FormD)
    $sinAcentos = -join ($normalizado.ToCharArray() | Where-Object {
        [Globalization.CharUnicodeInfo]::GetUnicodeCategory($_) -ne [Globalization.UnicodeCategory]::NonSpacingMark
    })
    $seguro = ($sinAcentos.Normalize([Text.NormalizationForm]::FormC) -replace '[^A-Za-z0-9._-]+', '-').Trim('-', '.', '_')
    return $seguro.ToLowerInvariant()
}

function Get-ArchivosProduccionOci {
    param(
        [Parameter(Mandatory)] [string]$Identificador,
        [Parameter(Mandatory)] [string]$ArchivoFuente,
        [Parameter(Mandatory)] [string]$CommitFuente,
        [Parameter(Mandatory)] [string]$ShaFuente,
        [Parameter(Mandatory)] [string]$NombreScript
    )

    # Una sola sustitucion sirve a la validacion previa y a los archivos finales.
    # El texto Bash permanece literal; PowerShell no interpreta sus variables.
    $datos = [ordered]@{
        '__PACKAGE_ID__' = $Identificador
        '__SOURCE_ARCHIVE__' = $ArchivoFuente
        '__GIT_COMMIT__' = $CommitFuente
        '__SOURCE_SHA256__' = $ShaFuente
        '__PROD_SCRIPT__' = $NombreScript
    }
    $archivos = @{}
    foreach ($plantilla in @('instrucciones-produccion-oci.txt', 'produccion-vm.sh.template')) {
        $contenido = [IO.File]::ReadAllText((Join-Path $directorioScript $plantilla), [Text.Encoding]::UTF8)
        foreach ($marcador in $datos.Keys) { $contenido = $contenido.Replace($marcador, $datos[$marcador]) }
        if ($contenido -match '__[A-Z0-9_]+__') { throw "Marcador sin resolver en ${plantilla}: $($matches[0])" }
        $archivos[$plantilla] = $contenido.Replace("`r`n", "`n").TrimEnd() + "`n"
    }
    return @{
        Script = $archivos['produccion-vm.sh.template']
        Instrucciones = $archivos['instrucciones-produccion-oci.txt']
    }
}

function Get-ScriptTransferenciaDev {
    param(
        [Parameter(Mandatory)] [string]$ArchivoFuente,
        [Parameter(Mandatory)] [string]$ArchivoChecksum,
        [Parameter(Mandatory)] [string]$ArchivoEntorno
    )

    $contenidoScript = @'
#!/usr/bin/env bash
set -Eeuo pipefail

package_name='__PACKAGE__'
checksum_name='__CHECKSUM__'
environment_name='__ENVIRONMENT__'
vm_host="${VM_HOST:-129.153.23.57}"
vm_user="${VM_USER:-ubuntu}"
key_path="${SSH_KEY_PATH:-${HOME}/equiframe/LD.key}"
self_path="$(readlink -f -- "$0")"
base_dir="$(dirname -- "${self_path}")"
stage_script='/srv/hubdigital/current/deploy/oracle/scripts/stage-linux-candidate.sh'

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

verify_transfer() {
    [[ -f "${base_dir}/${package_name}" ]] || fail "Falta ${base_dir}/${package_name}"
    [[ -f "${base_dir}/${checksum_name}" ]] || fail "Falta ${base_dir}/${checksum_name}"
    [[ -f "${base_dir}/${environment_name}" ]] || fail "Falta ${base_dir}/${environment_name}"
    (cd "${base_dir}" && sha256sum -c "${checksum_name}")
}

install_environment() {
    local source="${base_dir}/${environment_name}"
    local target='/etc/hubdigital/hubdigital.env'
    local required=(
        APP_KEY APP_ENV APP_URL DB_CONNECTION DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD
        DEPOSIT_STORAGE_DRIVER R2_ACCOUNT_ID R2_BUCKET R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY R2_ENDPOINT
        TURNSTILE_ENABLED TURNSTILE_SITE_KEY TURNSTILE_SECRET TURNSTILE_EXPECTED_HOSTNAME
        VAPID_SUBJECT VAPID_PUBLIC_KEY VAPID_PRIVATE_KEY
    )
    grep -Eq '<[^>]+>' "${source}" && fail "${environment_name} conserva marcadores sin resolver."
    for key in "${required[@]}"; do
        grep -Eq "^${key}=.+$" "${source}" || fail "Falta ${key} en ${environment_name}."
    done
    sudo install -o root -g www-data -m 0600 "${source}" "${target}"
    sudo /srv/hubdigital/current/deploy/oracle/scripts/configure-postgres.sh
    if [[ "$(dirname -- "${base_dir}")" != /home/ubuntu/TEMP-BORRAR ]]; then
        sudo rm -f -- "${source}"
    fi
    printf 'Entorno OCI completo instalado automaticamente en %s.\n' "${target}"
}

if [[ -f "${stage_script}" ]]; then
    printf 'Entorno detectado: VM OCI.\n'
    verify_transfer
    install_environment
    stage_log="/tmp/${package_name%.tar.gz}-stage.log"
    # Usar el staging del bundle verificado, no el de una release antigua.
    stage_driver="$(mktemp /tmp/hubdigital-stage.XXXXXX)"
    trap 'rm -f -- "${stage_driver}"' EXIT
    tar -xOzf "${base_dir}/${package_name}" deploy/oracle/scripts/stage-linux-candidate.sh > "${stage_driver}"
    [[ -s "${stage_driver}" ]] || fail 'El bundle no contiene el asistente de staging.'
    sudo bash "${stage_driver}" "${base_dir}/${package_name}" 2>&1 | tee "${stage_log}"
    rm -f -- "${stage_driver}"
    trap - EXIT

    candidate="$(awk -F= '$1 == "candidate" {print $2}' "${stage_log}" | tail -n 1)"
    checksum="$(awk -F= '$1 == "checksum" {print $2}' "${stage_log}" | tail -n 1)"
    staging="$(awk -F= '$1 == "staging" {print $2}' "${stage_log}" | tail -n 1)"
    [[ "${candidate}" =~ ^[A-Za-z0-9._-]+\.tar\.gz$ ]] || fail 'El staging no devolvio un candidato valido.'
    [[ "${checksum}" =~ ^[0-9a-f]{64}$ ]] || fail 'El staging no devolvio un checksum valido.'
    [[ "${staging}" =~ ^/srv/hubdigital/staging/[0-9a-f]{16}$ ]] || fail 'El staging no devolvio una ruta valida.'
    release_id="${checksum:0:16}"

    if [[ "$(dirname -- "${base_dir}")" == /home/ubuntu/TEMP-BORRAR ]]; then
        # La carpeta se conserva hasta que la activacion termine con exito.
        transfer_record="/var/lib/hubdigital/migration/transferencia-${release_id}.txt"
        sudo mkdir -p -- /var/lib/hubdigital/migration
        printf '%s\n' DEV "${base_dir}" "${package_name}" "${checksum_name}" "${environment_name}" "$(basename -- "${self_path}")" | sudo tee "${transfer_record}" >/dev/null
        sudo chmod 0600 "${transfer_record}"
    else
        rm -f -- "${base_dir}/${package_name}" "${base_dir}/${checksum_name}" "${base_dir}/${environment_name}" "${self_path}"
    fi
    printf '\nCandidato preparado correctamente.\n'
    printf 'TEMP-BORRAR se elimina con sus archivos al finalizar la activacion; en el flujo /tmp se retira la copia transferida.\n'
    printf 'Registro conservado: %s\n' "${stage_log}"
    printf 'Candidato: %s\n' "${candidate}"
    printf 'Staging: %s\n' "${staging}"
    printf 'Release ID previsto: %s\n\n' "${release_id}"
    printf '\n============================================================\n'
    printf 'COPIE Y PEGUE ESTE COMANDO EN LA VM (CON MIGRACIONES):\n'
    printf '============================================================\n'
    printf 'sudo env APPLY_MIGRATIONS=1 %q %q %q\n' \
        "${staging}/deploy/oracle/scripts/deploy-release.sh" \
        "/srv/hubdigital/staging/${candidate}" \
        "/srv/hubdigital/staging/${candidate}.sha256"
    printf '============================================================\n'
    printf '\nEste comando comprueba la preparacion y, si todo termina OK, activa la release automaticamente.\n'
    printf 'No hace falta copiar otro comando de activacion. Ante un error se detiene sin activar.\n'
    exit 0
fi

printf 'Entorno detectado: OCI Cloud Shell.\n'
verify_transfer
[[ -f "${key_path}" ]] || fail "No se encontro la clave SSH: ${key_path}"
chmod 600 "${key_path}"
scp -i "${key_path}" \
    "${base_dir}/${package_name}" \
    "${base_dir}/${checksum_name}" \
    "${base_dir}/${environment_name}" \
    "${self_path}" \
    "${vm_user}@${vm_host}:/tmp/"

printf '\nTransferencia a la VM completada.\n'
cleanup_failed=0
for transferred_file in \
    "${base_dir}/${package_name}" \
    "${base_dir}/${checksum_name}" \
    "${base_dir}/${environment_name}" \
    "${self_path}"; do
    if [[ -e "${transferred_file}" ]] && ! rm -f -- "${transferred_file}"; then
        printf 'ADVERTENCIA: no se pudo eliminar de Cloud Shell: %s\n' "${transferred_file}" >&2
        cleanup_failed=1
    fi
done
if [[ "${cleanup_failed}" -eq 0 ]]; then
    printf 'Limpieza Cloud Shell: OK. Paquete, entorno, checksum y script eliminados.\n'
    printf 'Clave SSH conservada: %s\n' "${key_path}"
else
    printf 'Limpieza Cloud Shell: NO OK. Revise las advertencias anteriores.\n' >&2
fi
printf 'Conectate con:\nssh -i %q %q\n' "${key_path}" "${vm_user}@${vm_host}"
printf '\nDentro de la VM verifica y ejecuta:\n'
printf 'cd /tmp\nsha256sum -c %q\nbash %q\n' "${checksum_name}" "$(basename -- "${self_path}")"
'@
    $contenidoScript = $contenidoScript.Replace('__PACKAGE__', $ArchivoFuente).Replace('__CHECKSUM__', $ArchivoChecksum).Replace('__ENVIRONMENT__', $ArchivoEntorno)
    if ($contenidoScript -match '__[A-Z0-9_]+__') { throw "Marcador sin resolver en el script DEV: $($matches[0])" }
    return $contenidoScript.Replace("`r`n", "`n").Trim() + "`n"
}

function Invoke-TarConProgreso {
    param(
        [Parameter(Mandatory)] [string[]]$Argumentos,
        [Parameter(Mandatory)] [string]$ArchivoSalida,
        [string]$Descripcion = 'Comprimiendo bundle fuente filtrado'
    )

    Write-Host "`n==> $Descripcion" -ForegroundColor Cyan
    Write-Host 'Se mostrara actividad cada 5 segundos.'
    $argumentosNativos = $Argumentos | ForEach-Object {
        if ($_ -match '[\s"]') { '"' + $_.Replace('"', '\"') + '"' } else { $_ }
    }
    $inicioProceso = [Diagnostics.ProcessStartInfo]::new()
    $inicioProceso.FileName = (Get-Command 'tar.exe').Source
    $inicioProceso.Arguments = $argumentosNativos -join ' '
    $inicioProceso.UseShellExecute = $false
    $proceso = [Diagnostics.Process]::new()
    $proceso.StartInfo = $inicioProceso
    if (-not $proceso.Start()) { throw 'No se pudo iniciar tar.exe.' }

    $inicio = Get-Date
    while (-not $proceso.WaitForExit(5000)) {
        $transcurrido = (Get-Date) - $inicio
        $tamanoActual = if (Test-Path -LiteralPath $ArchivoSalida) {
            [Math]::Round((Get-Item -LiteralPath $ArchivoSalida).Length / 1MB, 2)
        } else { 0 }
        Write-Host ('  Trabajando... tiempo {0:hh\:mm\:ss} | paquete {1:N2} MiB' -f $transcurrido, $tamanoActual)
        $proceso.Refresh()
    }

    $proceso.WaitForExit()
    $codigoSalida = $proceso.ExitCode
    $proceso.Dispose()
    if ($codigoSalida -ne 0) {
        if (Test-Path -LiteralPath $ArchivoSalida) { Remove-Item -LiteralPath $ArchivoSalida -Force }
        throw "Fallo la creacion del paquete (codigo $codigoSalida)."
    }
}

function Get-SalidaGit {
    param([Parameter(Mandatory)] [string[]]$Argumentos)

    # Git emite las rutas en UTF-8. Windows PowerShell 5.1 las decodifica con
    # la codificacion de consola, que puede ser OEM y alterar tildes o simbolos.
    $codificacionAnterior = [Console]::OutputEncoding
    try {
        [Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
        $salida = @(& git.exe -c core.safecrlf=false -c core.quotepath=false -C $Proyecto @Argumentos)
        if ($LASTEXITCODE -ne 0) { throw "Fallo git $($Argumentos -join ' ')." }
        return $salida
    }
    finally {
        [Console]::OutputEncoding = $codificacionAnterior
    }
}

function Get-HuellasCodigo {
    $codificacionTemporal = [Console]::OutputEncoding
    try {
        [Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
        $huellas = @(& node.exe (Join-Path $directorioScript 'huellas-codigo.cjs') $Proyecto)
        if ($LASTEXITCODE -ne 0) { throw 'No se pudo verificar la identidad completa del código.' }
        return $huellas
    } finally { [Console]::OutputEncoding = $codificacionTemporal }
}

function Guardar-RespaldoFuentes {
    param(
        [string]$Raiz, [string[]]$Huellas, [string]$Commit,
        [string]$DatosLocales = [Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)
    )

    Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
    $base = [IO.Path]::GetFullPath($Raiz).TrimEnd('\', '/')
    if ($DatosLocales -notmatch '^[A-Za-z]:[\\/]') { throw 'Los respaldos requieren una ruta local absoluta de Windows.' }
    $respaldo = [IO.Path]::GetFullPath((Join-Path $DatosLocales 'HubDigital\Respaldos\codigo-fuente'))
    $unidad = [IO.DriveInfo]::new([IO.Path]::GetPathRoot($respaldo))
    if ($unidad.DriveType -ne [IO.DriveType]::Fixed) { throw 'Los respaldos requieren una unidad local fija.' }
    if ($respaldo.StartsWith($base + '\', [StringComparison]::OrdinalIgnoreCase) -or $respaldo -eq $base) {
        throw 'La carpeta de respaldos debe estar fuera del repositorio fuente.'
    }
    for ($ruta = $respaldo; $ruta; $ruta = [IO.Path]::GetDirectoryName($ruta)) {
        $entrada = Get-Item -LiteralPath $ruta -Force -ErrorAction SilentlyContinue
        if ($entrada -and (!$entrada.PSIsContainer -or ($entrada.Attributes -band [IO.FileAttributes]::ReparsePoint))) {
            throw 'La carpeta de respaldos y sus directorios superiores deben ser carpetas reales.'
        }
        $git = Join-Path $ruta '.git'
        if ((Test-Path -LiteralPath $git -PathType Leaf) -or (Test-Path -LiteralPath (Join-Path $git 'HEAD') -PathType Leaf)) {
            throw 'La carpeta de respaldos debe estar fuera de todo repositorio Git.'
        }
    }
    New-Item -ItemType Directory -Path $respaldo -Force | Out-Null
    $identificador = 'hubdigital-fuente-{0}-{1}-{2}' -f (Get-Date -Format 'yyyyMMdd-HHmmss'), $Commit.Substring(0, 8), [Guid]::NewGuid().ToString('N').Substring(0, 8)
    $final = Join-Path $respaldo ($identificador + '.zip')
    $temporal = $final + '.tmp'
    $esperadas = [Collections.Generic.Dictionary[string,string]]::new([StringComparer]::Ordinal)
    try {
        $zip = [IO.Compression.ZipFile]::Open($temporal, [IO.Compression.ZipArchiveMode]::Create)
        try {
            foreach ($linea in $Huellas) {
                if ($linea -match '^eliminado  ') { continue }
                if ($linea -notmatch '^([a-f0-9]{64})  (.+)$') { throw 'Huella de fuente inválida.' }
                $sha = $Matches[1]
                $archivo = $Matches[2]
                if ($archivo -match '(^|/)(?:docs|tests?|specs?|fixtures|autoprueba)(/|$)|(?:\.test\.|\.spec\.|Test\.php$)' -or
                    $archivo -match '(^|/)(?:resources|database)/data/') { continue }
                if ($archivo -notmatch '\.(?:php|js|mjs|cjs|ts|tsx|jsx|css|scss|sass|less|vue|svelte|java|py|sql|sh|bash|ps1|psm1|bat|cmd|html?|json|xml|ya?ml|toml|ini|conf|service|timer|lock)(?:\.template)?$|(^|/)(?:artisan|Dockerfile|Makefile|\.env\.example|\.htaccess|\.gitignore)$') { continue }
                if ($archivo -match '(^|/)(?:\.git|\.local|node_modules)(/|$)|^vendor/' -or
                    $archivo -match '(^|/)\.env($|\.(?!example$))|\.(?:key|pem|p12|pfx|pass)$') {
                    throw "Archivo privado o generado dentro de la selección de respaldo: $archivo."
                }
                $origen = [IO.Path]::GetFullPath((Join-Path $base $archivo))
                if (!$origen.StartsWith($base + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) {
                    throw "Ruta fuera del repositorio: $archivo."
                }
                $atributos = [IO.File]::GetAttributes($origen)
                if ($atributos -band ([IO.FileAttributes]::Directory -bor [IO.FileAttributes]::ReparsePoint)) { throw "Archivo inesperado: $archivo." }
                $esperadas.Add($archivo, $sha)
                [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $origen, $archivo, [IO.Compression.CompressionLevel]::Fastest) | Out-Null
            }
        } finally { $zip.Dispose() }
        if (!$esperadas.Count) { throw 'El respaldo de código fuente está vacío.' }
        $zip = [IO.Compression.ZipFile]::OpenRead($temporal)
        $calculador = [Security.Cryptography.SHA256]::Create()
        try {
            if ($zip.Entries.Count -ne $esperadas.Count) { throw 'El respaldo contiene un número incorrecto de archivos.' }
            foreach ($entrada in $zip.Entries) {
                if (!$esperadas.ContainsKey($entrada.FullName)) { throw "Entrada inesperada: $($entrada.FullName)." }
                $flujo = $entrada.Open()
                try { $huella = [BitConverter]::ToString($calculador.ComputeHash($flujo)).Replace('-', '') }
                finally { $flujo.Dispose() }
                if ($huella -ne $esperadas[$entrada.FullName]) { throw "El código cambió al respaldar $($entrada.FullName)." }
            }
        } finally { $calculador.Dispose(); $zip.Dispose() }
        [IO.File]::Move($temporal, $final)
        Write-Host "RESPALDO_FUENTE_OK=$final"
    } finally {
        if (Test-Path -LiteralPath $temporal -PathType Leaf) { Remove-Item -LiteralPath $temporal -Force }
    }
}

$Proyecto = [IO.Path]::GetFullPath($Proyecto)
$Destino = $Destino.ToUpperInvariant()
if ($DirectorioSalida -and $Destino -ne 'W') { throw '-DirectorioSalida solo se admite con -Destino W.' }
$raizSalidaPaquete = if ($Destino -eq 'W') {
    if ($DirectorioSalida) { [IO.Path]::GetFullPath($DirectorioSalida) } else { Join-Path $Proyecto 'artifacts\oci' }
} else { Join-Path $Proyecto '.local\deployment\oci-transfer' }
if (-not (Test-Path -LiteralPath (Join-Path $Proyecto 'artisan') -PathType Leaf)) {
    throw "No se encontro el proyecto Laravel en: $Proyecto"
}
foreach ($programa in @('git.exe', 'tar.exe')) {
    if (-not (Get-Command $programa -ErrorAction SilentlyContinue)) { throw "No se encontro $programa en PATH." }
}

if ($ValidacionAgente) {
    $SoloValidacionLocal = $true
    if ([string]::IsNullOrWhiteSpace($DescripcionCambio)) { $DescripcionCambio = 'Validacion automatica de cambios por el agente' }
    $evidenciaAnterior = Join-Path $Proyecto '.local\validation\evidencia-agente.json'
    if (Test-Path -LiteralPath $evidenciaAnterior -PathType Leaf) { Remove-Item -LiteralPath $evidenciaAnterior -Force }
    Write-Host 'VALIDACION AGENTE: 6 de 20 familias (30 %), exclusivamente en localhost.' -ForegroundColor Cyan
} else {
    Write-Host 'VALIDACION PAQUETE: compilacion y controles tecnicos del codigo actual.' -ForegroundColor Cyan
}

if (-not $SoloValidacionLocal -and $Destino -ne 'W') {
    Invoke-Comando -Programa 'node.exe' -Argumentos @((Join-Path $directorioScript 'destino-paquete.cjs'), 'comprobar', $Proyecto, $Destino) -Descripcion "Comprobando acceso al destino $Destino antes de pruebas y publicacion"
}

while ([string]::IsNullOrWhiteSpace($DescripcionCambio)) {
    $DescripcionCambio = Read-Host 'Describe el cambio; se usara para el commit y el paquete'
}
$DescripcionCambio = $DescripcionCambio.Trim() -replace '(?i)^HT:\s*', ''
if ([string]::IsNullOrWhiteSpace($DescripcionCambio)) { throw 'La descripcion del cambio no puede quedar vacia.' }
$nombreSeguro = Convertir-NombreSeguro -Texto $DescripcionCambio
if ([string]::IsNullOrWhiteSpace($nombreSeguro)) { throw 'La descripcion debe contener al menos una letra o un numero.' }
$mensajeCommit = "HT: $DescripcionCambio"
Write-Host "`n$(if ($SoloValidacionLocal) { 'Validacion local:' } else { 'Commit previsto: ' }) $mensajeCommit" -ForegroundColor Yellow
Write-Host "Nombre base:      $nombreSeguro" -ForegroundColor Yellow

$rama = (Get-SalidaGit -Argumentos @('symbolic-ref', '--short', 'HEAD') | Select-Object -First 1).Trim()
if (-not $ValidacionAgente) {
    $principal = Get-SalidaGit -Argumentos @('worktree', 'list', '--porcelain') | Select-Object -First 1
    if ($principal -notmatch '^worktree (.+)$' -or $Proyecto.TrimEnd('\', '/') -ne [IO.Path]::GetFullPath($Matches[1]).TrimEnd('\', '/')) {
        throw 'OCI solo se puede generar desde el repositorio de trabajo principal de HubDigital.'
    }
}
$remoto = 'origin'
$ramaRemota = 'main'
$repositorioGit = 'https://github.com/HubDigitalEPN/HubDigital'
$upstream = "$remoto/$ramaRemota"
$urlRemota = (Get-SalidaGit -Argumentos @('remote', 'get-url', $remoto) | Select-Object -First 1).Trim()
$urlPush = (Get-SalidaGit -Argumentos @('remote', 'get-url', '--push', $remoto) | Select-Object -First 1).Trim()
if ($urlRemota -ne "$repositorioGit.git" -or $urlPush -ne "$repositorioGit.git") {
    throw "El destino oficial debe ser $repositorioGit.git en origin. No se publico en otro repositorio."
}
if ($OmitirCompilacion -or $OmitirPruebasPHP -or $SinPostgres) {
    throw 'Publicar en main exige compilacion Java/Vite y los controles tecnicos del paquete. No se admiten opciones de omision.'
}

if (-not $SoloValidacionLocal) {
Write-Host "`n==> Comprobando acceso de escritura al repositorio oficial antes de las pruebas" -ForegroundColor Cyan
$tokenGitHub = Get-TokenGitHubHubDigital
Remove-Item Env:HUBDIGITAL_GITHUB_TOKEN -ErrorAction SilentlyContinue
$cabecerasGitHub = @{
    Authorization = "Bearer $tokenGitHub"
    Accept = 'application/vnd.github+json'
}
try {
    $cuentaGitHub = Invoke-RestMethod -Uri 'https://api.github.com/user' -Headers $cabecerasGitHub -ErrorAction Stop
    $repositorioOficial = Invoke-RestMethod -Uri 'https://api.github.com/repos/HubDigitalEPN/HubDigital' -Headers $cabecerasGitHub -ErrorAction Stop
}
catch {
    throw 'No se pudo autenticar el token o consultar HubDigitalEPN/HubDigital. Compruebe que el token siga vigente y tenga acceso al repositorio oficial.'
}
if ($repositorioOficial.full_name -ne 'HubDigitalEPN/HubDigital') {
    throw 'El token GitHub no corresponde al repositorio oficial HubDigitalEPN/HubDigital.'
}
$autorizacionGit = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes("$($cuentaGitHub.login):$tokenGitHub"))
$tokenGitHub = $null
$cabecerasGitHub = $null

Invoke-GitOficial -Argumentos @('-C', $Proyecto, 'fetch', $remoto, 'refs/heads/main:refs/remotes/origin/main') -Descripcion "Actualizando $upstream sin borrar ramas"
& git.exe -C $Proyecto merge-base --is-ancestor $upstream HEAD
if ($LASTEXITCODE -ne 0) {
    throw 'main contiene trabajo que no esta en esta rama. Integralo en la rama de trabajo antes de reintentar; no se sobrescribira main.'
}
}
$estadoInicial = @(Get-SalidaGit -Argumentos @('status', '--porcelain=v1', '--untracked-files=all'))
if ($rama -eq 'main' -and $estadoInicial) {
    throw 'Los cambios deben desarrollarse en una rama nueva. Conservamos todos los archivos; prepara esa rama antes de empaquetar.'
}
& git.exe -C $Proyecto show-ref --verify --quiet refs/heads/main
$mainExiste = $LASTEXITCODE -eq 0
$mainAnterior = $null
if ($mainExiste) {
    $mainAnterior = (Get-SalidaGit -Argumentos @('rev-parse', 'refs/heads/main') | Select-Object -First 1).Trim()
    & git.exe -C $Proyecto merge-base --is-ancestor $mainAnterior HEAD
    if ($LASTEXITCODE -ne 0) { throw 'main local contiene trabajo distinto. No se movera ni se publicara hasta integrarlo en esta rama.' }
}

if (-not $SoloValidacionLocal) {
    Invoke-GitOficial -Argumentos @('-C', $Proyecto, 'push', '--dry-run', $remoto, 'HEAD:refs/heads/main') -Descripcion 'Comprobando que origin/main acepta esta cuenta sin publicar cambios'
    Write-Host "Cuenta GitHub con escritura comprobada para HubDigital: $($cuentaGitHub.login)" -ForegroundColor Green
}

$archivosRastreadosCambiados = @(Get-SalidaGit -Argumentos @('diff', '--name-only', $upstream))
$archivosNuevos = @(Get-SalidaGit -Argumentos @('ls-files', '--others', '--exclude-standard'))
$archivosCambiados = @(($archivosRastreadosCambiados + $archivosNuevos) | Sort-Object -Unique)
$rutasProhibidas = @($archivosCambiados | Where-Object {
    $_ -match '(^|/)\.env($|\.(?!example$))' -or $_ -match '(^|/)\.[^/]*-' -or $_ -match '\.(key|pem|p12|pfx|pass)$'
})
if ($rutasProhibidas) {
    throw "Hay archivos sensibles no ignorados. No se agrego nada a Git: $($rutasProhibidas -join ', ')"
}

$headAntesValidacion = (Get-SalidaGit -Argumentos @('rev-parse', 'HEAD') | Select-Object -First 1).Trim()
$huellasAntesValidacion = @(Get-HuellasCodigo)
if (-not $ValidacionAgente) { Guardar-RespaldoFuentes -Raiz $Proyecto -Huellas $huellasAntesValidacion -Commit $headAntesValidacion }

$planImpactoRuta = Join-Path $Proyecto '.local\validation\plan-impacto.json'
$argumentosImpacto = @((Join-Path $directorioScript 'impacto-validacion.cjs'), 'generar', $Proyecto)
if ($Integral) { $argumentosImpacto += 'integral' }
if (-not $ValidacionAgente) { $argumentosImpacto += 'recompilar' }
Invoke-Comando -Programa 'node.exe' -Argumentos $argumentosImpacto -Descripcion 'Determinando impacto acumulado y cobertura que se ejecuta o reutiliza'
$planImpacto = [IO.File]::ReadAllText($planImpactoRuta, [Text.Encoding]::UTF8) | ConvertFrom-Json
# Las comprobaciones de sintaxis tambien se limitan a la nueva diferencia con
# la base aprobada, no a cambios anteriores ya incorporados a esa base.
$archivosCambiados = @($planImpacto.changes)

if (-not $ValidacionAgente) {
    Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'diff', $upstream, '--check') -Descripcion 'Validando espacios, conflictos y formato basico del diff'
}

$archivosJson = @($archivosCambiados | Where-Object { $_ -match '\.json$' })
if ($archivosJson -and -not $ValidacionAgente) {
    if (-not (Get-Command 'node.exe' -ErrorAction SilentlyContinue)) {
        throw 'No se encontro node.exe en PATH para validar los archivos JSON.'
    }
    # package-lock.json contiene una clave raiz vacia valida que ConvertFrom-Json
    # no puede representar como propiedad en Windows PowerShell.
    # Usar un archivo evita que Windows PowerShell altere las comillas de node -e.
    $rutaValidadorJson = Join-Path $directorioScript 'validar-json.cjs'
    if (-not (Test-Path -LiteralPath $rutaValidadorJson -PathType Leaf)) {
        throw "No se encontro el validador JSON: $rutaValidadorJson"
    }
    Write-Host "`n==> Validando archivos JSON" -ForegroundColor Cyan
    foreach ($archivo in $archivosJson) {
        $rutaJson = Join-Path $Proyecto $archivo
        if (Test-Path -LiteralPath $rutaJson -PathType Leaf) {
            & node.exe $rutaValidadorJson $rutaJson
            if ($LASTEXITCODE -ne 0) { throw "JSON invalido: $archivo (codigo $LASTEXITCODE)." }
            Write-Host "  OK $archivo"
        }
    }
}

$composer = Get-Command 'composer' -ErrorAction SilentlyContinue
if (-not $composer) {
    $composerAlternativo = Join-Path $env:LOCALAPPDATA 'Microsoft\WindowsApps\composer.cmd'
    if (Test-Path -LiteralPath $composerAlternativo -PathType Leaf) {
        $composer = Get-Item -LiteralPath $composerAlternativo
    }
}
if (-not $composer) { throw 'No se encontro Composer. Ejecute composer --version para revisar su instalacion.' }
$composerPrograma = if ($composer.PSObject.Properties['Source'] -and $composer.Source) { $composer.Source } else { $composer.FullName }
if ($planImpacto.agente.composer) {
    Invoke-Comando -Programa $composerPrograma -Argumentos @('install', '--no-interaction', '--prefer-dist', '--no-progress') -Descripcion 'Sincronizando dependencias PHP desde composer.lock' -DirectorioTrabajo $Proyecto
} else { Write-Host 'REUTILIZADO: dependencias PHP compatibles.' }
if (-not $ValidacionAgente) {
    if ($planImpacto.integral -or 'composer.json' -in $archivosCambiados -or 'composer.lock' -in $archivosCambiados) {
        Invoke-Comando -Programa $composerPrograma -Argumentos @('validate', '--no-check-publish') -Descripcion 'Validando composer.json y composer.lock modificados' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: contrato Composer sin cambios; su auditoria de seguridad se actualiza igualmente.' }
    Invoke-Comando -Programa $composerPrograma -Argumentos @('audit', '--locked', '--format=plain', '--no-interaction') -Descripcion 'Comprobando vulnerabilidades de dependencias PHP desde composer.lock' -DirectorioTrabajo $Proyecto
}

# Las pruebas de carga PDF usan el inspector Java: debe estar compilado antes de la suite PHP.
$destinoJar = Join-Path $Proyecto 'resources/bin/hubdigital-pdf-signature.jar'
if ($planImpacto.agente.java_build) {
    $maven = Get-Command 'mvn.cmd' -ErrorAction SilentlyContinue
    if (-not $maven) { throw 'No se encontro Maven para compilar el validador criptografico Java.' }
    Invoke-Comando -Programa $maven.Source -Argumentos @('-q', '-f', 'tools/pdf-signature/pom.xml', '-DskipTests', 'clean', 'package') -Descripcion 'Compilando firmador y validador criptografico Java' -DirectorioTrabajo $Proyecto
    Write-Host 'OK Maven: firmador y validador Java compilados.' -ForegroundColor Green
    New-Item -ItemType Directory -Path (Split-Path -Parent $destinoJar) -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path $Proyecto 'tools/pdf-signature/target/pdf-signature-1.0.0.jar') -Destination $destinoJar -Force
}
if (!(Test-Path -LiteralPath (Join-Path $Proyecto 'tests/Python/test_portal_ete.py') -PathType Leaf)) {
    throw 'Falta el contrato obligatorio del renderizador ETE; no se admite una suite Python vacía.'
}
if (-not $ValidacionAgente -and $planImpacto.paquete.python) {
    $basesPaquete = Join-Path $directorioScript 'bases-sectores-paquete.cjs'
    $argumentosSectorEte = @($basesPaquete, 'seleccionar-ete', $Proyecto)
    if ($Integral) { $argumentosSectorEte += 'integral' }
    $decisionEte = ((& node.exe @argumentosSectorEte) -join '').Trim()
    if ($LASTEXITCODE -ne 0 -or $decisionEte -notin @('EJECUTAR', 'REUTILIZAR')) { throw 'No se pudo determinar la evidencia propia de ETE.' }
    if ($decisionEte -eq 'EJECUTAR') {
        Invoke-Comando -Programa 'powershell.exe' -Argumentos @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', (Join-Path $Proyecto 'scripts/development/instalar-ete.ps1')) -Descripcion 'Preparando runtime aislado ETE del portal' -DirectorioTrabajo $Proyecto
        Invoke-Comando -Programa 'node.exe' -Argumentos @($basesPaquete, 'preparar-ete', $Proyecto) -Descripcion 'Identificando entradas y runtime ETE antes de su prueba'
        if ($planImpacto.integral) {
            Invoke-Comando -Programa (Join-Path $Proyecto '.local/ete-venv/Scripts/python.exe') -Argumentos @('-m', 'unittest', 'discover', '-s', 'tests/Python', '-p', 'test_*.py') -Descripcion 'Validacion Python integral solicitada' -DirectorioTrabajo $Proyecto
        } else {
            foreach ($pruebaPython in @($planImpacto.paquete.python_tests)) {
                $argumentosPython = @('-m', 'unittest', 'discover', '-s', (Split-Path -Parent $pruebaPython), '-p', (Split-Path -Leaf $pruebaPython))
                Invoke-Comando -Programa (Join-Path $Proyecto '.local/ete-venv/Scripts/python.exe') -Argumentos $argumentosPython -Descripcion "Validando solo el contrato Python del cambio: $pruebaPython" -DirectorioTrabajo $Proyecto
            }
        }
        Invoke-Comando -Programa 'node.exe' -Argumentos @($basesPaquete, 'acreditar-ete', $Proyecto) -Descripcion 'Conservando la aprobacion propia de ETE'
    } else { Write-Host 'REUTILIZADO: ETE/Python conserva fuentes, dependencias, interprete y fecha real aprobados.' }
} elseif (-not $ValidacionAgente) { Write-Host 'REUTILIZADO: ETE/Python fuera del cambio; no se instala runtime ni se ejecutan sus pruebas.' }

$suiteJavaScriptCompletada = $false
$suiteJavaCriptograficaCompletada = $false
if (-not $OmitirCompilacion) {
    if (-not (Get-Command 'npm.cmd' -ErrorAction SilentlyContinue)) { throw 'No se encontro npm.cmd en PATH.' }
    # Cada modulo conserva su build independiente y su propio lock. Revisar solo
    # la raiz dejaba sin validar los Vite declarados por los tres modulos.
    $proyectosFrontend = @($Proyecto) + @(Get-ChildItem -LiteralPath (Join-Path $Proyecto 'Modules') -Directory |
        Where-Object { Test-Path -LiteralPath (Join-Path $_.FullName 'package.json') -PathType Leaf } |
        Sort-Object Name | ForEach-Object { $_.FullName })
    foreach ($proyectoFrontend in $proyectosFrontend) {
        $nombreFrontend = Split-Path -Leaf $proyectoFrontend
        if (-not (Test-Path -LiteralPath (Join-Path $proyectoFrontend 'package-lock.json') -PathType Leaf)) {
            throw "Falta package-lock.json en $nombreFrontend. No se pueden validar dependencias reproducibles."
        }
        $rutaFrontendRelativa = if ($proyectoFrontend -eq $Proyecto) { '.' } else { 'Modules/' + $nombreFrontend }
        if ($rutaFrontendRelativa -in @($planImpacto.agente.frontend)) {
            if (-not $planImpacto.agente.PSObject.Properties['frontend_deps'] -or $rutaFrontendRelativa -in @($planImpacto.agente.frontend_deps)) {
                Invoke-Comando -Programa 'npm.cmd' -Argumentos @('ci', '--include=dev', '--include=optional', '--no-audit') -Descripcion "Instalando dependencias frontend exactas: $nombreFrontend" -DirectorioTrabajo $proyectoFrontend
            } else { Write-Host "REUTILIZADO: dependencias frontend $nombreFrontend con evidencia propia compatible." }
            Invoke-Comando -Programa 'npm.cmd' -Argumentos @('run', 'build') -Descripcion "Compilando y validando JavaScript y CSS con Vite: $nombreFrontend" -DirectorioTrabajo $proyectoFrontend
        } else { Write-Host "REUTILIZADO: build $nombreFrontend e insumos compatibles." }
        if (-not $ValidacionAgente) {
            # npm ci puede terminar correctamente aunque anuncie vulnerabilidades.
            # audit exige una respuesta satisfactoria del registro, incluye las
            # herramientas de desarrollo afectadas y bloquea antes de publicar.
            Invoke-Comando -Programa 'npm.cmd' -Argumentos @('audit', '--audit-level=low', '--include=dev', '--include=optional') -Descripcion "Comprobando vulnerabilidades de dependencias: $nombreFrontend" -DirectorioTrabajo $proyectoFrontend
        }
    }

    Invoke-Comando -Programa 'node.exe' -Argumentos @((Join-Path $directorioScript 'evidencia-agente.cjs'), 'preparar', $Proyecto) -Descripcion 'Registrando las compilaciones de esta ejecucion'
    $planImpacto = [IO.File]::ReadAllText($planImpactoRuta, [Text.Encoding]::UTF8) | ConvertFrom-Json
    if ($planImpacto.agente.java_test) {
        Invoke-Comando -Programa 'java.exe' -Argumentos @('-Djava.awt.headless=true', '-Xms24m', '-Xmx160m', '-XX:+UseSerialGC', '-XX:ActiveProcessorCount=2', '-jar', $destinoJar, 'selftest') -Descripcion 'Probando firma valida, alterada, ausente, QR y seguridad PDF con Java' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: autoprueba Java; codigo, comando y JAR coinciden con su base aprobada.' }
    $suiteJavaCriptograficaCompletada = $true
    $directorioPruebasFrontend = Join-Path $Proyecto 'tests\Frontend'
    foreach ($contratoPortal in @('portal-map-model.test.mjs', 'portal-image-model.test.mjs', 'portal-selection-history.test.mjs', 'portal-photo-model.test.mjs', 'portal-dashboard-actions.test.mjs', 'portal-chart-model.test.mjs', 'portal-tree-model.test.mjs')) {
        if (-not (Test-Path -LiteralPath (Join-Path $directorioPruebasFrontend $contratoPortal) -PathType Leaf)) {
            throw "Falta el contrato JavaScript del portal: $contratoPortal"
        }
    }
    $pruebasFrontend = @($planImpacto.agente.node_tests | ForEach-Object { Join-Path $Proyecto $_ })
    if ($pruebasFrontend.Count -eq 0 -and $planImpacto.integral -and -not $planImpacto.agente.PSObject.Properties['node_reutilizado']) { throw 'Faltan los contratos JavaScript del mapa cartografico.' }
    if ($pruebasFrontend.Count -gt 0) {
        Invoke-Comando -Programa 'node.exe' -Argumentos (@('--test') + $pruebasFrontend) -Descripcion 'Validando contratos JavaScript seleccionados por impacto con Node' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: contratos Node sin impacto, respaldados por la base integral.' }
    $suiteJavaScriptCompletada = $true
}

if (-not $suiteJavaScriptCompletada -or -not $suiteJavaCriptograficaCompletada) {
    throw 'No se completaron los controles de JavaScript y Java.'
}
if ($ValidacionAgente) {
    $headTrasAgente = (Get-SalidaGit -Argumentos @('rev-parse', 'HEAD') | Select-Object -First 1).Trim()
    $huellasTrasAgente = @(Get-HuellasCodigo)
    if ($headAntesValidacion -ne $headTrasAgente -or
        [string]::Join("`n", $huellasAntesValidacion) -ne [string]::Join("`n", $huellasTrasAgente)) {
        throw 'El codigo cambio durante la validacion del agente. No se emite evidencia; vuelve a validar los cambios finales.'
    }
}
# El control PDF usa este recibo para identificar el JAR y vendor que va a probar.
Invoke-Comando -Programa 'node.exe' -Argumentos @((Join-Path $directorioScript 'evidencia-agente.cjs'), 'crear', $Proyecto) -Descripcion 'Registrando compilaciones y contratos de JavaScript y Java aprobados'
if ($ValidacionAgente) {
    Write-Host 'VALIDACION LOCAL DEL AGENTE COMPLETA. Sin commit, push ni archivos OCI.' -ForegroundColor Green
    exit 0
}

# El paquete ejecuta los controles afectados; el resto exige una base integral vigente.
$suitePhpUnitariaCompletada = $false
$solucionPdfComprobada = $false
$php = Get-Command 'php' -ErrorAction SilentlyContinue
if (-not $php) {
    $phpAlternativo = Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
    if (Test-Path -LiteralPath $phpAlternativo -PathType Leaf) {
        $php = Get-Item -LiteralPath $phpAlternativo
    }
}
$phpPrograma = if ($php -and $php.PSObject.Properties['Source'] -and $php.Source) { $php.Source } elseif ($php) { $php.FullName } else { $null }
$archivosPhp = @($archivosCambiados | Where-Object { $_ -match '\.php$' -and $_ -notmatch '\.blade\.php$' })
$archivosShell = @($archivosCambiados | Where-Object { $_ -match '\.sh(?:\.template)?$' })
$bashGit = Join-Path (Split-Path -Parent (Split-Path -Parent (Get-Command git.exe).Source)) 'bin\bash.exe'
if (-not $ValidacionAgente -and -not (Test-Path -LiteralPath $bashGit -PathType Leaf)) { throw 'Falta Bash de Git para comprobar los scripts de despliegue y las guias generadas.' }
if ($archivosShell -and -not $ValidacionAgente) {
    foreach ($archivoShell in $archivosShell) {
        $rutaShell = Join-Path $Proyecto $archivoShell
        if (Test-Path -LiteralPath $rutaShell -PathType Leaf) {
            Invoke-Comando -Programa $bashGit -Argumentos @('-n', $rutaShell.Replace('\', '/')) -Descripcion "Validando sintaxis Bash: $archivoShell" -DirectorioTrabajo $Proyecto
        }
    }
}
# Validar la misma generacion que se usara al empaquetar, antes del commit/push.
# Son archivos temporales sin credenciales: Bash solo analiza, nunca los ejecuta.
if (-not $ValidacionAgente -and $planImpacto.paquete.guias) {
    $archivosProduccionPrueba = Get-ArchivosProduccionOci -Identificador 'validacion-oci' -ArchivoFuente 'validacion-oci.tar.gz' -CommitFuente ('0' * 40) -ShaFuente ('0' * 64) -NombreScript 'validacion-oci-produccion-vm.sh'
    $scriptsGeneradosPrueba = [ordered]@{
        DEV = (Get-ScriptTransferenciaDev -ArchivoFuente 'validacion-oci.tar.gz' -ArchivoChecksum 'validacion-oci.tar.gz.sha256' -ArchivoEntorno 'validacion-oci.env')
        PROD = $archivosProduccionPrueba.Script
    }
    foreach ($entornoPrueba in $scriptsGeneradosPrueba.Keys) {
        $scriptPrueba = Join-Path ([IO.Path]::GetTempPath()) ("hubdigital-guia-{0}-{1}.sh" -f [Guid]::NewGuid().ToString('N'), $entornoPrueba)
        try {
            [IO.File]::WriteAllText($scriptPrueba, $scriptsGeneradosPrueba[$entornoPrueba], [Text.UTF8Encoding]::new($false))
            Invoke-Comando -Programa $bashGit -Argumentos @('-n', $scriptPrueba.Replace('\', '/')) -Descripcion "Validando el script generado y marcadores de la guia $entornoPrueba" -DirectorioTrabajo $Proyecto
        }
        finally {
            if (Test-Path -LiteralPath $scriptPrueba -PathType Leaf) { Remove-Item -LiteralPath $scriptPrueba -Force }
        }
    }
}
if (-not $phpPrograma) { throw 'No se encontro PHP para los controles tecnicos.' }
if (-not $ValidacionAgente) {
    if ($planImpacto.paquete.laravel) {
        Invoke-Comando -Programa $phpPrograma -Argumentos @('artisan', 'about', '--only=environment') -Descripcion 'Validando el arranque de Laravel requerido por el cambio' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: arranque Laravel fuera del cambio.' }
    $pruebasPhpUnitarias = @($planImpacto.paquete.pruebas_php)
    if ($pruebasPhpUnitarias.Count -gt 0) {
        $cachePest = Join-Path (Split-Path -Parent $planImpactoRuta) 'pest-paquete'
        $argumentosPest = @('vendor/bin/pest', '--no-coverage', '--do-not-cache-result', '--cache-directory', $cachePest, '--colors=never') + $pruebasPhpUnitarias
        Invoke-Comando -Programa $phpPrograma -Argumentos $argumentosPest -Descripcion 'Validando los contratos unitarios PHP seleccionados' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: pruebas unitarias PHP sin impacto.' }
    $suitePhpUnitariaCompletada = $true
    if (@($planImpacto.paquete.pruebas_db).Count -gt 0) {
        $validadorBase = Join-Path $directorioScript 'windows/validar-postgresql-temporal.ps1'
        Invoke-Comando -Programa 'powershell.exe' -Argumentos @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $validadorBase,
            '-Proyecto', $Proyecto, '-Php', $phpPrograma, '-PlanImpacto', $planImpactoRuta, '-ContratosTecnicos') `
            -Descripcion 'Validando integración y base de datos con esquema aislado'
    }
    if ($planImpacto.paquete.pdf) {
        $entornoPdf = $env:APP_ENV
        $urlPdf = $env:APP_URL
        $mailerPdf = $env:MAIL_MAILER
        try {
            $env:APP_ENV = 'local'
            $env:APP_URL = 'http://localhost:8000'
            $env:MAIL_MAILER = 'log'
            $sectoresPaquete = Join-Path $directorioScript 'bases-sectores-paquete.cjs'
            Invoke-Comando -Programa 'node.exe' -Argumentos @($sectoresPaquete, 'preparar-pdf', $Proyecto) -Descripcion 'Identificando los insumos del control PDF'
            Invoke-Comando -Programa $phpPrograma -Argumentos @('deploy/oracle/scripts/verify-deposit-pdf.php', '--medir-tiempo-local') -Descripcion 'Comprobando admision de PDF y firma PHP/Java' -DirectorioTrabajo $Proyecto
            Invoke-Comando -Programa 'node.exe' -Argumentos @($sectoresPaquete, 'acreditar-pdf', $Proyecto) -Descripcion 'Conservando la evidencia del control PDF'
        } finally {
            $env:APP_ENV = $entornoPdf
            $env:APP_URL = $urlPdf
            $env:MAIL_MAILER = $mailerPdf
        }
    } else { Write-Host 'REUTILIZADO: control tecnico PDF con evidencia compatible.' }
    $solucionPdfComprobada = $true
    Write-Host 'PHP unitario y PDF finalizados. Siguen migraciones y sintaxis.' -ForegroundColor Cyan
    if ($planImpacto.paquete.migraciones) {
        Invoke-Comando -Programa $phpPrograma -Argumentos @('deploy/oracle/scripts/verify-migration-classes.php') -Descripcion 'Comprobando clases de las migraciones modificadas' -DirectorioTrabajo $Proyecto
    } else { Write-Host 'REUTILIZADO: migraciones sin cambios.' }
    if ($archivosPhp) {
        Write-Host "`n==> Validando sintaxis PHP" -ForegroundColor Cyan
        foreach ($archivo in $archivosPhp) {
            $rutaPhp = Join-Path $Proyecto $archivo
            if (Test-Path -LiteralPath $rutaPhp -PathType Leaf) {
                & $phpPrograma -l $rutaPhp | Out-Host
                if ($LASTEXITCODE -ne 0) { throw "Sintaxis PHP invalida: $archivo" }
            }
        }
    }
    foreach ($archivo in @($archivosCambiados | Where-Object { $_ -match '\.(js|mjs|cjs)$' })) {
        $rutaJs = Join-Path $Proyecto $archivo
        if (Test-Path -LiteralPath $rutaJs -PathType Leaf) {
            & node.exe --check $rutaJs
            if ($LASTEXITCODE -ne 0) { throw "Sintaxis JavaScript invalida: $archivo" }
        }
    }
}

$requeridos = @(
    'vendor/autoload.php', 'vendor/livewire/flux/dist/manifest.json',
    'public/build/manifest.json', 'deploy/oracle/scripts/stage-linux-candidate.sh',
    'public/build-catalogopublico/manifest.json',
    'public/build-gestionprestamosrecepciones/manifest.json',
    'public/build-inventariogestioncoleccion/manifest.json',
    'Modules/CatalogoPublico/app/Application/Services/IlustracionTaxonomica.php',
    'Modules/CatalogoPublico/app/Application/Services/FotografiasTaxonomicas.php',
    'Modules/CatalogoPublico/app/Application/Services/DendrogramaTaxonomico.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/EnlaceSeleccionCatalogo.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/SeleccionPaginaChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/EstadisticasCatalogoChat.php',
    'Modules/CatalogoPublico/app/Infrastructure/EtiquetaDatoPublico.php',
    'app/Support/InformacionRelease.php',
    'app/Http/Controllers/VersionPortalController.php',
    'resources/js/portal-history-model.js',
    'resources/js/portal-chart-model.js',
    'resources/js/portal-charts.js',
    'resources/js/portal-tree-model.js',
    'resources/js/portal-dashboard-export.js',
    'config/figuras_portal.php',
    'Modules/CatalogoPublico/app/Infrastructure/NormalizacionGeografica.php',
    'Modules/CatalogoPublico/app/Infrastructure/ProtocoloColectaPublico.php',
    'Modules/CatalogoPublico/database/migrations/2026_10_02_000012_restore_original_sampling_protocol.php',
    'Modules/CatalogoPublico/database/migrations/2026_10_02_000013_add_portal_lookup_indexes.php',
    'Modules/CatalogoPublico/database/migrations/2026_10_02_000014_add_portal_cache_revision.php',
    'Modules/CatalogoPublico/database/migrations/2026_10_02_000015_restore_original_locality_verbatim.php',
    'resources/data/coleccion-principal-protocolos-20260925.csv.gz',
    'resources/data/coleccion-principal-localidades-20260925.csv.gz',
    'Modules/CatalogoPublico/resources/views/components/ayuda-taxon.blade.php',
    'Modules/CatalogoPublico/resources/views/components/nodo-arbol-mapa.blade.php',
    'Modules/CatalogoPublico/resources/views/components/dendrograma-mapa.blade.php',
    'Modules/CatalogoPublico/resources/views/components/registro-mapa.blade.php',
    'Modules/CatalogoPublico/resources/views/components/tabla-registros-mapa.blade.php',
    'Modules/CatalogoPublico/resources/views/components/catalogo-cargando.blade.php',
    'Modules/CatalogoPublico/resources/views/components/figura-panel.blade.php',
    'Modules/CatalogoPublico/resources/views/components/grafico-panel.blade.php',
    'Modules/CatalogoPublico/resources/views/components/avisos-curatoriales.blade.php',
    'Modules/CatalogoPublico/resources/views/components/representacion-especie.blade.php',
    'Modules/CatalogoPublico/resources/views/components/fotografia-taxonomica.blade.php',
    'Modules/CatalogoPublico/resources/views/components/fotografia-mosaico.blade.php',
    'Modules/CatalogoPublico/resources/views/components/paginacion-hermanos.blade.php',
    'Modules/CatalogoPublico/resources/views/components/visor-imagen.blade.php',
    'public/images/taxonomia/fotografias/linepithema-humile.webp',
    'public/images/taxonomia/fotografias/dolichoderus-bispinosus.webp',
    'public/images/taxonomia/fotografias/atta-cephalotes.webp',
    'public/images/taxonomia/fotografias/paratrechina-longicornis.webp',
    'resources/js/portal-photo-model.js',
    'resources/js/portal-photos.js',
    'deploy/oracle/scripts/verify-source-identity.sh',
    'deploy/oracle/scripts/verify-deposit-pdf.php',
    'scripts/content/importar-fichas-avif.php',
    'scripts/content/convertir-fichas-webp-avif.php',
    'bootstrap/app.php', 'bootstrap/providers.php', 'bootstrap/cache/.gitignore',
    'composer.json', 'composer.lock', 'modules_statuses.json',
    'resources/bin/hubdigital-pdf-signature.jar',
    'deploy/oracle/systemd/hubdigital-signature.service', 'deploy/oracle/scripts/verify-signature-worker.php',
    'deploy/oracle/systemd/hubdigital-r2-signatures.service',
    'deploy/oracle/systemd/hubdigital-r2-transport.service',
    'Modules/GestionPrestamosRecepciones/app/Infrastructure/Storage/ColaFirmasSolicitudR2.php',
    'Modules/GestionPrestamosRecepciones/database/migrations/2026_10_13_000002_extend_r2_outbox_to_uploaded_documents.php',
    'Modules/GestionPrestamosRecepciones/app/Infrastructure/Services/ClienteFirmadorPreparado.php',
    'resources/token-usb/Iniciar-Conector.ps1', 'resources/token-usb/LEEME.txt',
    'resources/python/portal_ete/server.py', 'resources/python/portal_ete/requirements.txt',
    'config/portal-ete.php', 'deploy/oracle/scripts/install-ete.sh', 'deploy/oracle/systemd/hubdigital-ete.service',
    'resources/data/ecuador-localidades-inec.json',
    'resources/data/qa7-referencias-taxonomicas.json',
    'resources/data/catalogos-deposito-mepn.csv',
    'app/Support/NormalizadorNombreCatalogo.php',
    'app/Support/CatalogoTerritoriosDesglose.php',
    'app/Livewire/Administracion/CargosCatalogo.php',
    'resources/views/livewire/administracion/cargos-catalogo.blade.php',
    'Modules/InventarioGestionColeccion/app/Domain/SeguimientoFisico/Services/DesgloseLocalidad.php',
    'Modules/InventarioGestionColeccion/app/Infrastructure/SeguimientoFisico/RevisionNombreCientifico.php',
    'Modules/CatalogoPublico/app/Infrastructure/LocalidadPublica.php',
    'Modules/CatalogoPublico/app/Application/Services/ReferenciaTaxonomicaPublica.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/AyudaContextualPortal.php',
    'Modules/CatalogoPublico/app/Domain/ValueObjects/EstadioVidaPublico.php',
    'Modules/CatalogoPublico/resources/views/components/referencia-taxonomica.blade.php',
    'Modules/CatalogoPublico/resources/views/diccionario-exportacion.blade.php',
    'database/migrations/2026_09_28_000001_create_localidades_ecuador_catalogo.php',
    'app/Support/CatalogoLocalidadesEcuador.php',
    'app/Livewire/Administracion/LocalidadesEcuadorCatalogo.php',
    'Modules/GestionPrestamosRecepciones/app/Infrastructure/Services/FirmaPdfJava.php',
    'Modules/GestionPrestamosRecepciones/app/Infrastructure/Storage/ValidacionPreviaDocumentoDeposito.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000001_create_portal_chat_knowledge.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000002_enhance_portal_chat.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000003_chat_language_examples.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000004_chat_paraphrase_vocabulary.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000005_chat_confidence_observations.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000006_chat_quality_and_versions.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000007_chat_node_drafts.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000008_chat_train_vocabulary.php',
    'Modules/CatalogoPublico/database/migrations/2026_09_26_000009_chat_trace.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/ConocimientoPortal.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/TextoChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/ConversacionBasica.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/CorpusChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/ConsultaCatalogoPublico.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/RankingIntencionesChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/SenalesIntencionChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/DetectorEntidadesChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/ContextoChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/AnaliticaChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/EvaluadorCorpusChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/TransferenciaConocimientoChat.php',
    'Modules/CatalogoPublico/app/Application/UseCases/ConsultarChatBot/AsistentePortal.php',
    'Modules/CatalogoPublico/app/Presentation/Http/Controllers/ChatBotWidget.php',
    'Modules/CatalogoPublico/app/Presentation/Http/Controllers/AdministrarAsistente.php',
    'routes/console.php',
    'Modules/CatalogoPublico/resources/views/livewire/chat-bot-widget.blade.php',
    'Modules/CatalogoPublico/resources/views/livewire/administrar-asistente.blade.php',
    'config/chatbot.php',
    'deploy/oracle/scripts/verify-portal-chat.php',
    'deploy/oracle/scripts/verify-migration-classes.php'
)
foreach ($ruta in $requeridos) {
    if (-not (Test-Path -LiteralPath (Join-Path $Proyecto $ruta) -PathType Leaf)) { throw "Falta un archivo requerido para el paquete: $ruta" }
}

$headDespuesValidacion = (Get-SalidaGit -Argumentos @('rev-parse', 'HEAD') | Select-Object -First 1).Trim()
$huellasDespuesValidacion = @(Get-HuellasCodigo)
if ($headAntesValidacion -ne $headDespuesValidacion -or
    [string]::Join("`n", $huellasAntesValidacion) -ne [string]::Join("`n", $huellasDespuesValidacion)) {
    throw 'El codigo cambio durante las pruebas o compilaciones. main no se publica: vuelve a validar la version actual.'
}

if (-not $suitePhpUnitariaCompletada -or -not $solucionPdfComprobada) {
    throw 'No se completaron los controles unitarios PHP y PDF. main no se publica y no se crea el paquete.'
}

Invoke-Comando -Programa 'node.exe' -Argumentos @((Join-Path $directorioScript 'impacto-validacion.cjs'), 'acreditar', $Proyecto) -Descripcion 'Incorporando el cambio aprobado a la base local; sin Git ni VM'
if ($SoloValidacionLocal) {
    Write-Host 'VALIDACION LOCAL COMPLETA: cobertura ejecutada y reutilizada registrada; auditorias actualizadas aprobadas.' -ForegroundColor Green
    Write-Host 'Los cambios permanecen en la rama de trabajo. Sin commit, push ni paquete OCI.'
    exit 0
}

$estadoAntesCommit = @(Get-SalidaGit -Argumentos @('status', '--porcelain=v1', '--untracked-files=all'))
if ($estadoAntesCommit) {
    Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'add', '-A') -Descripcion 'Agregando cambios a Git'
    Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'diff', '--cached', '--check') -Descripcion 'Validando el contenido preparado para commit'
    Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'commit', '-m', $mensajeCommit) -Descripcion "Creando commit: $mensajeCommit"
} else {
    Write-Host "`n==> Git no tiene cambios nuevos; no se crea un commit vacio." -ForegroundColor Yellow
}

$estadoDespuesCommit = @(Get-SalidaGit -Argumentos @('status', '--porcelain=v1', '--untracked-files=all'))
if ($estadoDespuesCommit) { throw 'Quedaron cambios fuera del commit. Se detiene antes de publicar para no crear un paquete distinto de Git.' }

$commit = (Get-SalidaGit -Argumentos @('rev-parse', 'HEAD') | Select-Object -First 1).Trim()
Invoke-GitOficial -Argumentos @('-C', $Proyecto, 'push', $remoto, 'HEAD:refs/heads/main') -Descripcion "Publicando el trabajo validado en $upstream sin force"
Invoke-GitOficial -Argumentos @('-C', $Proyecto, 'fetch', $remoto, 'refs/heads/main:refs/remotes/origin/main') -Descripcion 'Verificando el commit publicado'
$commitRemoto = (Get-SalidaGit -Argumentos @('rev-parse', $upstream) | Select-Object -First 1).Trim()
if ($commit -ne $commitRemoto) { throw 'El commit local y el remoto no coinciden. No se crea el paquete.' }
if ($rama -ne 'main') {
    if ($mainExiste) {
        Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'update-ref', 'refs/heads/main', $commit, $mainAnterior) -Descripcion 'Avanzando main local conservando su historial'
    } else {
        Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'branch', 'main', $commit) -Descripcion 'Creando main local desde el trabajo publicado'
    }
}
Invoke-Comando -Programa 'git.exe' -Argumentos @('-C', $Proyecto, 'branch', '--set-upstream-to=origin/main', 'main') -Descripcion 'Vinculando main local al repositorio oficial'


New-Item -ItemType Directory -Path $raizSalidaPaquete -Force | Out-Null
$marcaTiempo = (Get-Date).ToString('yyyyMMdd-HHmmss')
$identificadorPaquete = "$nombreSeguro-$marcaTiempo"
$directorioPaquete = Join-Path $raizSalidaPaquete $identificadorPaquete
if (Test-Path -LiteralPath $directorioPaquete) {
    throw "Ya existe el directorio de salida del paquete: $directorioPaquete"
}
New-Item -ItemType Directory -Path $directorioPaquete | Out-Null

$nombre = "$identificadorPaquete-AMBOS.tar.gz"
$nombreScriptTransferencia = "$identificadorPaquete-DEV-cloudshell-vm.sh"
$nombreInstruccionesCloudShell = "$identificadorPaquete-INSTRUCCIONES-CLOUD-SHELL.txt"
$nombreScriptProduccion = "$identificadorPaquete-PROD-produccion-vm.sh"
$nombreEntornoOci = "$identificadorPaquete-DEV-hubdigital.env"
$paquete = Join-Path $directorioPaquete $nombre
$suma = Join-Path $directorioPaquete "$identificadorPaquete-DEV.sha256"
$scriptTransferencia = Join-Path $directorioPaquete $nombreScriptTransferencia
$instruccionesCloudShell = Join-Path $directorioPaquete $nombreInstruccionesCloudShell
$scriptProduccion = Join-Path $directorioPaquete $nombreScriptProduccion
$entornoOci = Join-Path $directorioPaquete $nombreEntornoOci
foreach ($salida in @($paquete, $suma, $scriptTransferencia, $instruccionesCloudShell, $scriptProduccion, $entornoOci)) {
    if (Test-Path -LiteralPath $salida) { throw "Ya existe un archivo de salida: $salida" }
}

$incluir = @(
    'app', 'config', 'database', 'lang', 'Modules', 'public', 'resources', 'routes', 'vendor', 'deploy',
    'scripts/depositos',
    'scripts/content/importar-fichas-avif.php', 'scripts/content/convertir-fichas-webp-avif.php',
    'bootstrap/app.php', 'bootstrap/providers.php', 'bootstrap/cache/.gitignore',
    'artisan', 'composer.json', 'composer.lock', 'modules_statuses.json'
)
$argumentosTar = @(
    '-czf', $paquete,
    '--exclude=.git', '--exclude=.env', '--exclude=.env.*', '--exclude=.*-*',
    '--exclude=.ai', '--exclude=.agents', '--exclude=.tools', '--exclude=.local',
    '--exclude=artifacts', '--exclude=docs', '--exclude=tests', '--exclude=postman', '--exclude=docker',
    '--exclude=node_modules', '--exclude=public/hot', '--exclude=public/storage',
    '--exclude=Modules/*/tests', '--exclude=Modules/*/tests/*',
    '--exclude=*.key', '--exclude=*.pem', '--exclude=*.p12', '--exclude=*.pfx', '--exclude=*.pass',
    '-C', $Proyecto
) + $incluir

# El bundle transporta la identidad de main incluso cuando OCI no tiene .git.
$fuenteManifest = Join-Path $Proyecto 'SOURCE-MANIFEST.sha256'
$fuenteMetadata = Join-Path $Proyecto 'SOURCE-METADATA.json'
$rutasFuente = @(Get-SalidaGit -Argumentos @('-c', 'core.quotepath=false', 'ls-files') | Where-Object {
    $ruta = $_
    $permitida = @($incluir | Where-Object { $ruta -eq $_ -or $ruta.StartsWith("$_/") }).Count -gt 0
    $permitida -and $ruta -notmatch '(^|/)(tests|docs|postman|docker|node_modules)(/|$)' -and
        $ruta -notmatch '(^|/)\.(git|ai|agents|tools|local)(/|$)' -and
        $ruta -notmatch '\.(key|pem|p12|pfx|pass)$'
} | Sort-Object)
# Los manifiestos compilados de modulos estan ignorados por Git, pero OCI
# tambien debe comprobarlos al preparar y activar la release.
$manifiestosModulos = @($requeridos | Where-Object { $_ -like 'public/build-*/manifest.json' })
$rutasFuente = @(($rutasFuente + $manifiestosModulos) | Sort-Object -Unique)
$lineasFuente = @($rutasFuente | ForEach-Object {
    $huella = (Get-FileHash -LiteralPath (Join-Path $Proyecto $_) -Algorithm SHA256).Hash.ToLowerInvariant()
    "$huella  $_"
})
[IO.File]::WriteAllText($fuenteManifest, (($lineasFuente -join "`n") + "`n"), [Text.UTF8Encoding]::new($false))
$metadataFuente = [ordered]@{
    format_version = 1
    repository = $repositorioGit
    git_branch = 'main'
    git_commit = $commit
    built_at_utc = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ')
    git_tree = (Get-SalidaGit -Argumentos @('rev-parse', ($commit + '^{tree}')) | Select-Object -First 1).Trim()
    source_manifest_sha256 = (Get-FileHash -LiteralPath $fuenteManifest -Algorithm SHA256).Hash.ToLowerInvariant()
    java_jar_sha256 = (Get-FileHash -LiteralPath $destinoJar -Algorithm SHA256).Hash.ToLowerInvariant()
    frontend_manifest_sha256 = (Get-FileHash -LiteralPath (Join-Path $Proyecto 'public/build/manifest.json') -Algorithm SHA256).Hash.ToLowerInvariant()
}
[IO.File]::WriteAllText($fuenteMetadata, (($metadataFuente | ConvertTo-Json -Depth 4) + "`n"), [Text.UTF8Encoding]::new($false))
$argumentosTar += @('SOURCE-METADATA.json', 'SOURCE-MANIFEST.sha256')
$requeridos += @('SOURCE-METADATA.json', 'SOURCE-MANIFEST.sha256')

$raizRuntimeTemporal = [IO.Path]::GetFullPath((Join-Path $Proyecto '.local\deployment'))
New-Item -ItemType Directory -Path $raizRuntimeTemporal -Force | Out-Null
$idRuntimeTemporal = [Guid]::NewGuid().ToString('N').Substring(0, 16)
$directorioRuntime = Join-Path $raizRuntimeTemporal ("runtime-oci-$idRuntimeTemporal")
$archivoRuntime = Join-Path $raizRuntimeTemporal ("source-oci-$idRuntimeTemporal.tar")
$archivosAutoloadLocal = @('vendor/autoload.php', 'vendor/composer/autoload_real.php', 'vendor/composer/autoload_files.php', 'vendor/composer/installed.json')
$huellasAutoloadLocal = @{}
foreach ($archivoAutoload in $archivosAutoloadLocal) {
    $huellasAutoloadLocal[$archivoAutoload] = (Get-FileHash -LiteralPath (Join-Path $Proyecto $archivoAutoload) -Algorithm SHA256).Hash
}
try {
    # Filtrar la copia con las mismas exclusiones del bundle. Nunca retirar
    # dependencias del servidor localhost para preparar el vendor de OCI.
    New-Item -ItemType Directory -Path $directorioRuntime | Out-Null
    [string[]]$argumentosCopia = @($argumentosTar)
    $argumentosCopia[0] = '-cf'
    $argumentosCopia[1] = $archivoRuntime
    Invoke-TarConProgreso -Argumentos $argumentosCopia -ArchivoSalida $archivoRuntime -Descripcion 'Copiando runtime filtrado a un archivo temporal sin compresion'
    Invoke-Comando -Programa 'tar.exe' -Argumentos @('-xf', $archivoRuntime, '-C', $directorioRuntime) -Descripcion 'Preparando copia aislada para produccion'
    Invoke-Comando -Programa $composerPrograma -Argumentos @(
        'install', '--no-dev', '--no-scripts', '--no-interaction', '--prefer-dist', '--no-progress'
    ) -Descripcion 'Preparando dependencias PHP exclusivas de produccion en copia aislada' -DirectorioTrabajo $directorioRuntime
    # El autoload se optimiza en Linux al construir la release, evitando el
    # recorrido lento de todas las clases en la copia NTFS de Windows.
    # Los hooks y caches de Laravel se preparan con el entorno protegido
    # durante el despliegue.
    foreach ($archivoAutoload in $archivosAutoloadLocal) {
        if ((Get-FileHash -LiteralPath (Join-Path $Proyecto $archivoAutoload) -Algorithm SHA256).Hash -ne $huellasAutoloadLocal[$archivoAutoload]) {
            throw "El autoload local cambio al preparar produccion: $archivoAutoload"
        }
    }
    $indiceOrigenTar = [Array]::IndexOf($argumentosTar, '-C')
    if ($indiceOrigenTar -lt 0) { throw 'El bundle no declara un directorio de origen.' }
    $argumentosTar[$indiceOrigenTar + 1] = $directorioRuntime

    $commitActual = (Get-SalidaGit -Argumentos @('rev-parse', 'HEAD') | Select-Object -First 1).Trim()
    if ($commitActual -ne $commit -or @(Get-SalidaGit -Argumentos @('status', '--porcelain=v1', '--untracked-files=all')).Count -gt 0) {
        throw 'El trabajo cambio durante el empaquetado. No se crea un paquete distinto del commit publicado.'
    }
    foreach ($linea in $lineasFuente) {
        $rutaFuente = $linea.Substring(66)
        if ((Get-FileHash -LiteralPath (Join-Path $Proyecto $rutaFuente) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $linea.Substring(0, 64)) {
            throw "El archivo cambio durante el empaquetado: $rutaFuente. No se crea el bundle."
        }
        if ((Get-FileHash -LiteralPath (Join-Path $directorioRuntime $rutaFuente) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $linea.Substring(0, 64)) {
            throw "La copia de produccion difiere del commit publicado: $rutaFuente"
        }
    }
    Invoke-TarConProgreso -Argumentos $argumentosTar -ArchivoSalida $paquete

    Write-Host "`n==> Validando contenido y exclusiones" -ForegroundColor Cyan
    $contenido = & tar.exe -tzf $paquete
    if ($LASTEXITCODE -ne 0 -or -not $contenido) { throw 'El paquete se creo, pero no pudo volver a leerse.' }
    $prohibidos = @($contenido | Where-Object {
        $_ -match '(^|/)\.git(/|$)' -or $_ -match '(^|/)\.env($|\.(?!example$))' -or
        $_ -match '(^|/)\.[^/]*-' -or $_ -match '(^|/)\.(ai|agents|tools|local)(/|$)' -or
        $_ -match '(^|/)(artifacts|docs|tests|postman|docker)(/|$)' -or
        $_ -match '\.(key|pem|p12|pfx|pass)$' -or
        $_ -match '(^|/)node_modules(/|$)' -or
        $_ -match '(^|/)vendor/(phpunit|pestphp)(/|$)'
    })
    if ($prohibidos) {
        Remove-Item -LiteralPath $paquete -Force
        throw "El paquete contenia rutas prohibidas: $($prohibidos -join ', ')"
    }
    $faltantesPaquete = @($requeridos | Where-Object { $contenido -notcontains $_ })
    if ($faltantesPaquete) {
        Remove-Item -LiteralPath $paquete -Force
        throw "El paquete no contiene archivos runtime obligatorios: $($faltantesPaquete -join ', ')"
    }

    $archivoEntornoLocal = Join-Path $Proyecto '.env'
    if (-not (Test-Path -LiteralPath $archivoEntornoLocal -PathType Leaf)) {
        throw 'Falta el .env local requerido para generar el entorno OCI completo.'
    }
    $valoresEntorno = @{}
    foreach ($linea in Get-Content -LiteralPath $archivoEntornoLocal) {
        if ($linea -match '^([^#=]+)=(.*)$') {
            $valoresEntorno[$matches[1].Trim()] = $matches[2].Trim()
        }
    }
    $clavesOciRequeridas = @(
        'APP_KEY', 'DEPOSIT_STORAGE_DRIVER', 'DEPOSIT_STORAGE_REQUIRE_REMOTE',
        'DEPOSIT_STORAGE_VERIFY_AFTER_WRITE', 'DEPOSIT_STORAGE_MAX_OBJECT_BYTES',
        'R2_ACCOUNT_ID', 'R2_BUCKET', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY',
        'R2_ENDPOINT', 'TURNSTILE_ENABLED', 'TURNSTILE_SITE_KEY', 'TURNSTILE_SECRET',
        'TURNSTILE_EXPECTED_HOSTNAME', 'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT',
        'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS',
        'SEED_BOOTSTRAP_DEPOSITANTE', 'BOOTSTRAP_DEPOSITANTE_EMAIL',
        'BOOTSTRAP_DEPOSITANTE_PASSWORD'
    )
    foreach ($clave in $clavesOciRequeridas) {
        if ([string]::IsNullOrWhiteSpace($valoresEntorno[$clave])) {
            throw "El .env local no tiene un valor para $clave; no se genero un entorno OCI incompleto."
        }
    }
    if ($valoresEntorno['DEPOSIT_STORAGE_DRIVER'] -ne 'r2' -or
        $valoresEntorno['DEPOSIT_STORAGE_REQUIRE_REMOTE'] -ne 'true' -or
        $valoresEntorno['DEPOSIT_STORAGE_VERIFY_AFTER_WRITE'] -ne 'true') {
        throw 'OCI exige R2 remoto y verificacion posterior a escritura.'
    }
    $endpointEsperado = "https://$($valoresEntorno['R2_ACCOUNT_ID']).r2.cloudflarestorage.com"
    if ($valoresEntorno['R2_ENDPOINT'].TrimEnd('/') -ne $endpointEsperado) {
        throw "R2_ENDPOINT no corresponde a R2_ACCOUNT_ID: se esperaba $endpointEsperado"
    }
    # Construir el entorno remoto no debe alterar el CAPTCHA del servidor localhost.
    # La plantilla OCI tiene un destino fijo; se adapta sólo la copia exportada.
    if ($valoresEntorno['TURNSTILE_EXPECTED_HOSTNAME'] -eq 'localhost' -and
        $valoresEntorno['APP_ENV'] -eq 'local' -and
        $valoresEntorno['APP_URL'] -match '^http://localhost:8000/?$') {
        $valoresEntorno['TURNSTILE_EXPECTED_HOSTNAME'] = 'dev.labinvepn.org'
    }
    if ($valoresEntorno['TURNSTILE_EXPECTED_HOSTNAME'] -ne 'dev.labinvepn.org') {
        throw 'TURNSTILE_EXPECTED_HOSTNAME debe ser dev.labinvepn.org para OCI.'
    }
    if ($valoresEntorno['MAIL_MAILER'] -ne 'smtp' -or
        $valoresEntorno['MAIL_HOST'] -ne 'smtp.zoho.com' -or
        $valoresEntorno['MAIL_PORT'] -ne '587' -or
        $valoresEntorno['MAIL_USERNAME'] -ne 'hubdigital.epn@kintiflow.com' -or
        $valoresEntorno['MAIL_FROM_ADDRESS'] -ne 'hubdigital.epn@kintiflow.com') {
        throw 'El correo OCI debe usar SMTP Zoho con hubdigital.epn@kintiflow.com y puerto 587.'
    }
    $bytesPassword = [byte[]]::new(36)
    $generadorAleatorio = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $generadorAleatorio.GetBytes($bytesPassword)
    }
    finally {
        $generadorAleatorio.Dispose()
    }
    $passwordPostgres = [Convert]::ToBase64String($bytesPassword).TrimEnd('=').Replace('+', '-').Replace('/', '_')

    $vapidPublica = $valoresEntorno['VAPID_PUBLIC_KEY']
    $vapidPrivada = $valoresEntorno['VAPID_PRIVATE_KEY']
    if ([string]::IsNullOrWhiteSpace($vapidPublica) -or [string]::IsNullOrWhiteSpace($vapidPrivada)) {
        $ecdsa = [Security.Cryptography.ECDsa]::Create([Security.Cryptography.ECCurve]::NamedCurves.nistP256)
        try {
            $parametros = $ecdsa.ExportParameters($true)
            $publicaBytes = [byte[]]::new(65)
            $publicaBytes[0] = 4
            [Array]::Copy($parametros.Q.X, 0, $publicaBytes, 1, 32)
            [Array]::Copy($parametros.Q.Y, 0, $publicaBytes, 33, 32)
            $vapidPublica = [Convert]::ToBase64String($publicaBytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')
            $vapidPrivada = [Convert]::ToBase64String($parametros.D).TrimEnd('=').Replace('+', '-').Replace('/', '_')
        }
        finally {
            $ecdsa.Dispose()
        }
    }

    $plantillaEntorno = Join-Path $Proyecto 'deploy\oracle\env\hubdigital.env.example'
    $contenidoEntornoOci = [IO.File]::ReadAllText($plantillaEntorno)
    $reemplazosEntorno = [ordered]@{
        '<APP_KEY_ORIGINAL>' = $valoresEntorno['APP_KEY']
        '<POSTGRES_PASSWORD>' = $passwordPostgres
        '<R2_ACCOUNT_ID>' = $valoresEntorno['R2_ACCOUNT_ID']
        '<R2_BUCKET>' = $valoresEntorno['R2_BUCKET']
        '<R2_ACCESS_KEY_ID>' = $valoresEntorno['R2_ACCESS_KEY_ID']
        '<R2_SECRET_ACCESS_KEY>' = $valoresEntorno['R2_SECRET_ACCESS_KEY']
        '<VAPID_PUBLIC_KEY>' = $vapidPublica
        '<VAPID_PRIVATE_KEY>' = $vapidPrivada
        '<turnstile-site-key>' = $valoresEntorno['TURNSTILE_SITE_KEY']
        '<turnstile-secret>' = $valoresEntorno['TURNSTILE_SECRET']
        '<CONTRASENA_DE_APLICACION_ZOHO>' = $valoresEntorno['MAIL_PASSWORD']
        '<CONTRASENA_DE_LA_CUENTA>' = $valoresEntorno['BOOTSTRAP_DEPOSITANTE_PASSWORD']
    }
    foreach ($marcador in $reemplazosEntorno.Keys) {
        $contenidoEntornoOci = $contenidoEntornoOci.Replace($marcador, $reemplazosEntorno[$marcador])
    }
    if ($contenidoEntornoOci -match '<[^>]+>') {
        throw "El entorno OCI conserva un marcador sin resolver: $($matches[0])"
    }
    [IO.File]::WriteAllText(
        $entornoOci,
        ($contenidoEntornoOci.TrimEnd() + "`n"),
        [Text.UTF8Encoding]::new($false)
    )

    $contenidoScript = Get-ScriptTransferenciaDev -ArchivoFuente $nombre -ArchivoChecksum ([IO.Path]::GetFileName($suma)) -ArchivoEntorno $nombreEntornoOci
    [IO.File]::WriteAllText($scriptTransferencia, $contenidoScript, [Text.UTF8Encoding]::new($false))

    $hash = (Get-FileHash -LiteralPath $paquete -Algorithm SHA256).Hash.ToLowerInvariant()
    $hashScript = (Get-FileHash -LiteralPath $scriptTransferencia -Algorithm SHA256).Hash.ToLowerInvariant()
    $hashEntorno = (Get-FileHash -LiteralPath $entornoOci -Algorithm SHA256).Hash.ToLowerInvariant()
    $contenidoChecksum = "$hash  $nombre`n$hashScript  $nombreScriptTransferencia`n$hashEntorno  $nombreEntornoOci`n"
    [IO.File]::WriteAllText($suma, $contenidoChecksum, [Text.UTF8Encoding]::new($false))

    $contenidoInstruccionesCloudShell = @"
MANUAL COMPLETO DE DESPLIEGUE OCI - HUBDIGITAL
==============================================

Paquete: $identificadorPaquete
Commit Git: $commit
Repositorio: $repositorioGit
Rama remota: $upstream
Identidad: SOURCE-METADATA.json registra el commit de main y las huellas de Java y Vite.
DEV: https://dev.labinvepn.org - ubuntu@129.153.23.57
PROD: https://labinvepn.org - ubuntu@150.136.219.112
Migraciones de base de datos: se aplican en la preparacion, antes de activar

Este manual corresponde a los archivos de ESTE paquete. No mezcle archivos de
paquetes diferentes ni cambie sus nombres: los scripts verifican su identidad.
La seccion PROD esta al final. Los comandos DEV no deben ejecutarse en PROD.

CREACION DEL PAQUETE EN WINDOWS (POWERSHELL)
------------------------------------------
crear-paquete-oci -DescripcionCambio "Descripcion del cambio"
Equivale a -Destino W: valida el cambio, publica y deja el paquete listo en Windows.

crear-paquete-oci -Destino LP -DescripcionCambio "Descripcion del cambio"
Valida el cambio, publica y copia directamente a PROD.

crear-paquete-oci -Destino W -DescripcionCambio "Descripcion del cambio"
Conserva los archivos en Windows para su transferencia manual por Cloud Shell.
Si desea desplegar exactamente el mismo bundle en DEV y PROD, use W y conserve
esa carpeta: suba el AMBOS y los archivos DEV para DEV, y despues el MISMO AMBOS
y el asistente PROD para PROD. LD/LP eligen un solo destino y sus copias son temporales.

La validacion reutiliza la ultima base aprobada y selecciona pruebas propias
del cambio. Si falta base compatible o cobertura mapeada, se detiene sin lanzar
una integral automaticamente. Las auditorias actuales y la integridad del
paquete siguen siendo obligatorias. El cambio aprobado se incorpora a la
nueva base local. .local/validation no va a Git, Cloud Shell ni las VM.
-SoloValidacionLocal comprueba en localhost, sin publicar, empaquetar ni copiar.
Estos comandos se ejecutan en Windows; no se ejecutan dentro de Cloud Shell.

DESTINO SELECCIONADO: $Destino
-----------------------------
W conserva los seis archivos en Windows, dentro de artifacts/oci/<paquete>.
LD (predeterminado) copia AMBOS + DEV a ubuntu@129.153.23.57.
LP copia AMBOS + PROD a ubuntu@150.136.219.112.
LD y LP usan /home/ubuntu/TEMP-BORRAR/$identificadorPaquete en la VM elegida;
no necesitan Cloud Shell. Tras verificar los hashes remotos se elimina la
copia temporal de Windows. Si la transferencia falla, se conserva para reintentar.
La guia TXT se conserva en Windows. La copia no aplica migraciones ni activa
la release. No vuelva a subir los archivos a Cloud Shell si ya uso LD o LP.
Los archivos y la carpeta del paquete en TEMP-BORRAR se eliminan solo al
finalizar correctamente TODA la activacion. TEMP-BORRAR se elimina si queda
vacia; los paquetes pendientes y respaldos se conservan.

RUTA DIRECTA LD - DEV
--------------------
Desde Cloud Shell, conectese usando la clave DEV:
ssh -i ~/equiframe/LD.key -o IdentitiesOnly=yes ubuntu@129.153.23.57
Ya dentro de DEV, ejecute:
cd /home/ubuntu/TEMP-BORRAR/$identificadorPaquete
sha256sum -c $([IO.Path]::GetFileName($suma))
bash ./$nombreScriptTransferencia
Espere "Candidato preparado correctamente". Continue con el PASO DEV 5 de
este manual: ejecute el comando de preparacion que acaba de mostrar la VM.
El comando mostrado calcula el candidato y su checksum y activa automaticamente
la misma release solo si toda la preparacion es correcta.

RUTA DIRECTA LP - PROD
---------------------
Desde Cloud Shell, conectese usando la clave PROD:
ssh -i ~/equiframe/LP.key -o IdentitiesOnly=yes ubuntu@150.136.219.112
Ya dentro de PROD, ejecute:
cd /home/ubuntu/TEMP-BORRAR/$identificadorPaquete
bash ./$nombreScriptProduccion
Continue con el PASO PROD 3 de la seccion PRODUCCION al final de este manual.
El asistente usa la configuracion y los datos propios de PROD. Conserva solo la
version activa y la anterior. No use el asistente DEV ni su entorno en PROD.

Si falla solamente la copia LD/LP, conserve la carpeta temporal local y use
el comando de reintento que imprime crear-paquete-oci. No vuelva a ejecutar
pruebas ni a publicar o empaquetar para repetir una transferencia.
Las claves de Windows para la copia directa siguen siendo las originales;
equiframe/LD.key y equiframe/LP.key son las copias usadas desde Cloud Shell.

ALTERNATIVA MANUAL W - CLOUD SHELL PARA DEV
-----------------------------------------
Los PASOS DEV 1 a 4 siguientes son SOLO para -Destino W. Si uso LD, ya puede
continuar con el PASO DEV 5. Para W en PROD use exclusivamente la seccion PROD.

OBJETIVO
--------
La alternativa W transfiere los archivos desde Windows a Cloud Shell y luego
a la VM elegida. DEV se activa en https://dev.labinvepn.org; PROD usa su propio
asistente y https://labinvepn.org, segun la seccion final de este manual.
El despliegue verifica checksums SHA-256 y aplica las migraciones pendientes
antes de activar la release.

ARCHIVOS GENERADOS EN WINDOWS
-----------------------------
Con -Destino W, la carpeta del paquete contiene seis archivos. LD y LP solo
transfieren los necesarios al entorno elegido y conservan la guia localmente.
Los nombres indican donde se copian: DEV, PROD o AMBOS.
El manual se conserva en Windows y no se copia a ninguna VM.

1. $nombre
   Es el paquete fuente de produccion del commit indicado de main. La preparacion Linux verifica su identidad antes de continuar.
2. $([IO.Path]::GetFileName($suma))
   Checksums SHA-256 del paquete, script y entorno de DEV. Exclusivo de DEV;
   PROD verifica el SHA-256 del paquete desde su propio asistente.
3. $nombreScriptTransferencia
   Automatiza Cloud Shell y el staging dentro de la VM.
4. $nombreEntornoOci
   Entorno privado exclusivo de DEV. Contiene secretos en texto plano; no lo
   comparta ni lo incluya en Git. En LD se conserva en TEMP-BORRAR hasta la
   activacion exitosa. En W se retira de Cloud Shell tras la copia verificada
   y de /tmp de DEV al completar el staging.
5. $nombreInstruccionesCloudShell
   Es este manual; no necesita subirlo.
6. $nombreScriptProduccion
   Asistente exclusivo de PROD. Se usa junto al bundle fuente segun el apartado
   de produccion al final de este manual. No utiliza el entorno DEV.

CLAVES DE CLOUD SHELL
--------------------
DEV:  ~/equiframe/LD.key
PROD: ~/equiframe/LP.key
La carpeta se llama equiframe y debe tener permisos 700; cada clave, 600.
Las claves ya copiadas permanecen alli entre sesiones. No vuelva a subirlas
por cada despliegue ni las incluya entre los archivos temporales a borrar.
Si falta alguna, suba solo la clave autorizada de ese entorno una vez y dejela
en la ruta indicada. No cree otra carpeta .ssh para estas copias.

Para revisar la clave DEV en Cloud Shell:
ls -l ~/equiframe/LD.key
chmod 700 ~/equiframe
chmod 600 ~/equiframe/LD.key

La VM debe responder por SSH. Si una primera conexion pide aceptar su huella,
compruebela contra la identidad conocida de la VM antes de continuar.

PASO DEV 1 - SUBIR LOS ARCHIVOS A CLOUD SHELL (SOLO W)
-----------------------------------
En OCI Cloud Shell use Menu > Upload y suba estos cuatro archivos al directorio
personal (~):

$nombre
$([IO.Path]::GetFileName($suma))
$nombreScriptTransferencia
$nombreEntornoOci

Se usa directamente el paquete fuente. No se genera ni se extrae un archivo
comprimido adicional para Cloud Shell. No suba el entorno DEV a PROD.

PASO DEV 2 - EJECUTAR EN CLOUD SHELL (SOLO W)
-------------------------------------------
Copie y ejecute este bloque completo en Cloud Shell:

cd ~
chmod 600 ./$nombreEntornoOci
bash ./$nombreScriptTransferencia

El script realiza estas acciones:
- Comprueba los checksums del paquete, entorno y del propio script.
- Aplica permisos 600 a la clave SSH.
- Copia paquete, checksum, entorno y script a /tmp de la VM mediante scp.
- Si scp termina correctamente, elimina de Cloud Shell los cuatro archivos
  transferidos. No elimina la clave SSH.
- Muestra "Limpieza Cloud Shell: OK" o explica que archivo no pudo eliminar.

Si aparece ERROR, FAILED, checksum distinto de OK o scp incompleto, detengase.
No continue con la VM hasta resolverlo.

PASO DEV 3 - CONECTARSE A LA VM (SOLO W)
---------------------------
Despues de la transferencia, el script mostrara este comando:

ssh -i ~/equiframe/LD.key -o IdentitiesOnly=yes ubuntu@129.153.23.57

Ejecutelo desde Cloud Shell. Sabra que entro en la VM cuando el prompt comience
con ubuntu@labinvepn-dev-vnic. No copie el texto del prompt como si fuera parte
de un comando.

PASO DEV 4 - VERIFICAR Y PREPARAR EL CANDIDATO (SOLO W)
----------------------------------------------------
El staging exige el runtime Java 17. Si ya esta disponible, reutilicelo;
no reinstale bibliotecas por cada despliegue. Solo si el preflight informa
que falta Java, resuelva ese requisito antes de reintentar el paso pendiente.

Dentro de la VM ejecute:

cd /tmp
sha256sum -c $([IO.Path]::GetFileName($suma))
bash ./$nombreScriptTransferencia

Que hace este paso:
- Vuelve a verificar SHA-256 dentro de la VM.
- Instala automaticamente el entorno completo como
  /etc/hubdigital/hubdigital.env con permisos 0600.
- Configura el rol y la base PostgreSQL con los valores de ese entorno.
- Extrae y construye un candidato Linux en /srv/hubdigital/staging.
- Comprueba PHP, extensiones, Composer y archivos runtime obligatorios.
- Verifica especificamente los recursos de Livewire Flux.
- No cambia current, no activa servicios y no aplica migraciones.
- Elimina de /tmp los cuatro archivos transferidos solo si el staging termina
  correctamente.

Los mensajes "Deprecated" de Composer son advertencias. El exito real se
confirma con "platform=ok" y "Candidato preparado correctamente".

PASO DEV 5 - PREPARAR Y ACTIVAR LA RELEASE (LD O W)
--------------------------------------------
Al terminar el staging aparecera un bloque titulado:

COPIE Y PEGUE ESTE COMANDO EN LA VM (CON MIGRACIONES)

Cree y verifique un respaldo PostgreSQL antes de este paso. Copie y ejecute
exactamente el comando sudo env APPLY_MIGRATIONS=1 mostrado.
El ID, candidato y checksum se calculan dentro de la VM y por eso no pueden
escribirse anticipadamente en este manual.

APPLY_MIGRATIONS=1 aplica las migraciones pendientes despues del preflight
de PostgreSQL, R2 y temporales y antes de sembrar usuarios u optimizar la
release. El proceso verifica que no quede ninguna migracion pendiente antes
de declarar el candidato listo para activar.

Este paso valida PostgreSQL, R2, correo, temporales, colas y caches. Detiene
worker y scheduler, aplica las migraciones y registra la preparacion aprobada.
Si todo termina correctamente, ejecuta automaticamente la activacion de esa
misma release. No hay que copiar ni ejecutar otro comando de activacion.
Si falla una comprobacion de preparacion, se detiene sin activar; conserve
la salida y los temporales para corregir la causa y reintentar el paso pendiente.

PASO DEV 6 - COMPROBACION FINAL AUTOMATICA
-------------------------------------
Forma parte del mismo comando de preparacion y activacion.

La activacion comprueba automaticamente:
- La identidad e integridad de la release.
- Que current apunte a la release esperada.
- https://dev.labinvepn.org/ con HTTP 200.
- https://dev.labinvepn.org/depositos con HTTP 200.
- Nginx, PHP-FPM y el worker en estado active.
- Scheduler y Tunnel detenidos durante la validacion.
- El JAR Java de esta release: firma autentica, alterada y ausente; PDF
  con contenido activo o danado rechazado.
- El flujo PHP de depositos: numero magico y estructura PDF comprobados,
  contenido activo rechazado; PDF falso rechazado; firma sintetica valida aceptada,
  alterada rechazada y PDF sin firma detectado por el adaptador PHP/Java.

Cada comprobacion muestra OK o NO OK con la causa. Si alguna falla, el script
detiene el worker, devuelve Laravel a mantenimiento y termina con error.
El despliegue solo esta activo cuando aparece:

Verificacion final OK: release, URLs publicas, servicios, Java y admision PDF de depositos en el estado esperado.
Release activa en el origen directo: ID.

PASO DEV 7 - VERIFICACION EN EL NAVEGADOR
-------------------------------------
Abra https://dev.labinvepn.org y haga una recarga completa con Ctrl+F5.
Compruebe visualmente los cambios incluidos en este paquete.
En las pruebas de Codex use Opera Neon QA con zoom inicial 75 %. Revise /version
y confirme que el commit publicado coincide con $commit.

SCHEDULER Y TUNNEL
------------------
El Scheduler ejecuta tareas Laravel programadas, como limpiar borradores y
evaluar plazos de devolucion. Permanece detenido hasta revisar sus efectos y
autorizarlo expresamente; no debe activarse como parte automatica de este flujo.

Cloudflare Tunnel es una via alternativa de entrada. Esta arquitectura publica
el origen directamente mediante Nginx y HTTPS, por lo que el servicio Tunnel
permanece detenido. El proxy DNS de Cloudflare no es lo mismo que Tunnel.

LIMPIEZA Y CONSERVACION
-----------------------
- LD/LP: al terminar TODA la activacion, se retiran los archivos y la carpeta
  /home/ubuntu/TEMP-BORRAR/$identificadorPaquete. Se retira tambien TEMP-BORRAR
  si queda vacia. Si falla una etapa, se conservan para resolverla.
- W por Cloud Shell: se eliminan las copias transferidas al terminar scp.
  ~/equiframe, LD.key y LP.key se conservan.
- W en DEV: los cuatro archivos de /tmp se retiran tras un staging correcto.
  W en PROD: la seccion PROD indica como retirar sus dos archivos de /tmp
  despues de PRODUCCION_COMPLETA_OK. Nunca borre /tmp completo.
- Despues de una activacion exitosa, la VM conserva automaticamente current y
  la release activada valida inmediatamente anterior. Elimina otras releases,
  candidatos fallidos y todo el staging antiguo.
- W conserva la carpeta del paquete en artifacts/oci. LD/LP eliminan solo la
  copia temporal local tras verificar todos los hashes recibidos; la guia TXT
  permanece en artifacts/oci. Conserve el paquete aprobado si necesita volver
  a transferirlo; no vuelva a generarlo solo por una copia fallida.
- La release activa dentro de /srv/hubdigital/releases NO debe eliminarse.

La limpieza automatica no toca PostgreSQL, R2, respaldos ni secretos. Para
revisar manualmente la politica sin borrar nada:

sudo /srv/hubdigital/current/deploy/oracle/scripts/cleanup-old-releases.sh --dry-run

DIAGNOSTICO SI FALLA LA ACTIVACION
----------------------------------
No use chmod 777 ni cambie current manualmente. Las migraciones se aplican
solo en el paso de preparacion indicado.
Consulte estos registros y conserve la salida:

sudo tail -n 150 /var/log/php8.4-fpm.log
sudo tail -n 150 /var/log/nginx/error.log
sudo journalctl -u php8.4-fpm.service --since "15 minutes ago" --no-pager -n 150

REGLAS IMPORTANTES
-------------------
- Copie solamente comandos, nunca los textos del prompt.
- Revise las migraciones y verifique un respaldo PostgreSQL antes del paso DEV 5.
- En DEV, Scheduler y Tunnel quedan detenidos. En PROD se recupera el estado
  previo del scheduler como parte del retorno completo; no active Tunnel.
- No borre la clave SSH ni la release activa.
- Ante cualquier NO OK, detengase y revise la causa antes de reintentar.
"@
    $archivosProduccion = Get-ArchivosProduccionOci -Identificador $identificadorPaquete -ArchivoFuente $nombre -CommitFuente $commit -ShaFuente $hash -NombreScript $nombreScriptProduccion
    [IO.File]::WriteAllText($scriptProduccion, $archivosProduccion.Script, [Text.UTF8Encoding]::new($false))
    $contenidoInstruccionesCloudShell = $contenidoInstruccionesCloudShell.TrimEnd() + "`r`n`r`n" + $archivosProduccion.Instrucciones.Trim()
    [IO.File]::WriteAllText(
        $instruccionesCloudShell,
        ($contenidoInstruccionesCloudShell.Trim() + "`r`n"),
        [Text.UTF8Encoding]::new($false)
    )
    $tamanoMiB = [Math]::Round((Get-Item -LiteralPath $paquete).Length / 1MB, 2)
}
finally {
    foreach ($temporalRuntime in @($directorioRuntime, $archivoRuntime)) {
        if (Test-Path -LiteralPath $temporalRuntime) {
            $rutaRuntimeResuelta = [IO.Path]::GetFullPath((Get-Item -LiteralPath $temporalRuntime).FullName)
            if (-not $rutaRuntimeResuelta.StartsWith($raizRuntimeTemporal.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase)) {
                throw 'El temporal de produccion esta fuera del directorio autorizado; no se elimina.'
            }
            $itemRuntime = Get-Item -LiteralPath $rutaRuntimeResuelta
            if (($itemRuntime.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or
                ($itemRuntime.PSIsContainer -and @(Get-ChildItem -LiteralPath $rutaRuntimeResuelta -Recurse -Force -Attributes ReparsePoint).Count -gt 0)) {
                throw 'El temporal de produccion contiene enlaces; no se elimina recursivamente.'
            }
            Remove-Item -LiteralPath $rutaRuntimeResuelta -Recurse -Force
        }
    }
}

Write-Host "`nPaquete generado correctamente." -ForegroundColor Green
Write-Host "Commit:    $commit"
Write-Host "Mensaje:   $mensajeCommit"
Write-Host "Git:       $repositorioGit/tree/main"
Write-Host "Main:      $upstream sincronizado"
Write-Host "Identidad: $commit (incluida y verificada en el paquete)"
Write-Host "Destino:   $Destino"
Write-Host "Directorio de preparacion: $directorioPaquete"
Write-Host 'Destino por nombre: DEV = solo desarrollo; PROD = solo produccion; AMBOS = compartido. La guia queda en Windows.'
Write-Host "Paquete:   $paquete"
Write-Host "Checksum:  $suma"
Write-Host "Script:    $scriptTransferencia"
Write-Host "Script PROD: $scriptProduccion"
Write-Host "Entorno DEV: $entornoOci (privado; no compartir ni usar en PROD)"
Write-Host "Guia:      $instruccionesCloudShell"
Write-Host "Produccion: siga el apartado PROD de la guia; usa el bundle fuente y $nombreScriptProduccion."
Write-Host "SHA-256:   $hash"
Write-Host "Tamano:    $tamanoMiB MiB"
Write-Host 'Cobertura: ejecucion integral o por impacto, con reutilizacion desde bases integrales o de sector aprobadas y compatibles.'
Write-Host "Detalle: $planImpactoRuta y .local/validation/ultima-validacion.json"
if ($suitePhpUnitariaCompletada) {
    Write-Host 'PHP: controles unitarios seleccionados y evidencia compatible.'
} else {
    Write-Host 'PHP: pruebas unitarias pendientes.' -ForegroundColor Yellow
}
if ($solucionPdfComprobada) {
    Write-Host 'Solucion PDF: cobertura de estructura, contenido activo y firmas por ejecucion o evidencia integral vigente; detalle en el plan.'
} else {
    Write-Host 'Solucion PDF: comprobacion integrada local omitida; se exigira al activar la release en OCI.' -ForegroundColor Yellow
}
if ($Destino -eq 'W') {
    Write-Host "`nArchivos conservados en Windows: $directorioPaquete"
    Write-Host 'Para una transferencia manual use los archivos marcados DEV o PROD, junto al paquete AMBOS.'
    Write-Host "Guia y comandos: $nombreInstruccionesCloudShell"
}
if ($Destino -ne 'W') {
    # La guia no se transfiere: conservarla localmente antes de retirar los temporales.
    $directorioGuias = Join-Path $Proyecto 'artifacts\oci'
    New-Item -ItemType Directory -Path $directorioGuias -Force | Out-Null
    Copy-Item -LiteralPath $instruccionesCloudShell -Destination (Join-Path $directorioGuias $nombreInstruccionesCloudShell)
    Write-Host "`nCopiando directamente a la VM seleccionada ($Destino), dentro de TEMP-BORRAR..." -ForegroundColor Cyan
    try {
        Invoke-Comando -Programa 'node.exe' -Argumentos @((Join-Path $directorioScript 'destino-paquete.cjs'), 'copiar', $Proyecto, $Destino, $directorioPaquete) -Descripcion "Transferencia verificada a $Destino"
    } catch {
        Write-Host "Los archivos se conservan en: $directorioPaquete" -ForegroundColor Yellow
        Write-Host 'Reintente SOLO la transferencia, sin volver a validar, publicar ni empaquetar:'
        Write-Host ('node "{0}" copiar "{1}" {2} "{3}"' -f (Join-Path $directorioScript 'destino-paquete.cjs'), $Proyecto, $Destino, $directorioPaquete)
        throw
    }
}
Write-Host "`nProceso completo." -ForegroundColor Green
# Las sondas nativas admiten códigos informativos; solo se llega aquí después
# de todas las puertas obligatorias y de verificar el artefacto publicado.
exit 0
