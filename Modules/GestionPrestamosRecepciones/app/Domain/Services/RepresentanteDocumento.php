<?php

declare(strict_types=1);

namespace Modules\GestionPrestamosRecepciones\Domain\Services;

/** Identifica a la persona que solicita, nunca al emisor del permiso ni al transportista. */
final class RepresentanteDocumento
{
    /** @return array{nombre: string, cargo: string}|null */
    public static function leer(string $texto): ?array
    {
        $texto = str_replace(["\r\n", "\r", '–', '—'], ["\n", "\n", '-', '-'], $texto);
        $texto = preg_replace('/\h+/u', ' ', $texto) ?? $texto;
        $nombre = "(?<nombre>[\p{L}\p{M}][\p{L}\p{M}.'’\-]*(?: [\p{L}\p{M}][\p{L}\p{M}.'’\-]*){1,8}?)";
        $rol = 'representante legal|responsable(?: t[eé]cnic[oa]| del proyecto)?|gerente(?: general)?|director[a]?(?: general| ejecutiv[oa]| del proyecto)?|procurador[a]? com[uú]n';
        $etiqueta = '(?:nombres?(?: y apellidos)? (?:del|de la) )?(?:'.$rol.'|solicitante|titular|depositante|investigador[a]?)|nombres?(?: completo| y apellidos)?|solicitud de|autoriza a';
        $inicio = '(?:\b(?:'.$etiqueta.') *[:#-]\s*|\bYo *,\s*|\bSe[ñn]or(?:a)?\s+(?:(?:ingenier[oa]|licenciad[oa])\s+)?|^ *Atentamente,?\s+)';
        $separador = '(?: *[,;-]\s*| *\R\s*| +)';
        $cargo = '(?<cargo>[\p{L}][^,;:\r\n]{1,119}?)(?= *(?:[,;.]? *$|[,;]| (?:instituci[oó]n|correo|proyecto|RUC|c[eé]dula) *:))';

        // Primero se vincula un cargo declarado con su nombre en el mismo bloque.
        // La etiqueta por sí sola solo se usa si identifica una función concreta.
        foreach ([
            $inicio.$nombre.$separador.'(?:cargo|puesto|posici[oó]n|funci[oó]n) *[:#-]\s*'.$cargo,
            $inicio.$nombre.' *,\s*(?:con [^,;]{1,100},\s*)?en (?:mi |su )?calidad de\s+'.$cargo,
            $inicio.$nombre.$separador.'(?<cargo>'.$rol.')(?! zonal| de(?:l| la)? (?:movilizaci[oó]n|transporte|traslado|muestras))(?= *(?:$|[,;.]| de(?:l)? | para | en | con | (?-i:\p{Lu}{2,})))',
            '^ *'.$nombre.'(?: *,\s*| *\R *)(?<cargo>representante legal|gerente general|director[a]? (?:general|ejecutiv[oa])|procurador[a]? com[uú]n)\b',
            '\b(?<cargo>'.$rol.') *[:#-]\s*'.$nombre.'(?= *(?:$|[,;]| (?:con |RUC|c[eé]dula|instituci[oó]n)))',
        ] as $patron) {
            if (! preg_match_all('~'.$patron.'~imu', $texto, $coincidencias, PREG_SET_ORDER)) {
                continue;
            }
            $candidatos = [];
            foreach ($coincidencias as $item) {
                $persona = trim($item['nombre']);
                $puesto = trim($item['cargo'], " \t\n\r.,;");
                if (! self::esNombre($persona) || preg_match('/\b(?:movilizaci[oó]n|transporte|emisi[oó]n|director[a]? zonal)\b/iu', $puesto)) {
                    continue;
                }
                $candidatos[mb_strtolower($persona.'|'.$puesto)] = ['nombre' => $persona, 'cargo' => $puesto];
            }
            if ($candidatos !== []) {
                return count($candidatos) === 1 ? reset($candidatos) : null;
            }
        }

        return null;
    }

    public static function esNombre(string $valor): bool
    {
        return mb_strlen($valor) <= 200 && str_contains($valor, ' ')
            && preg_match('/^[\p{L}\p{M}][\p{L}\p{M}.\x{2019}\x27 -]+$/uD', $valor)
            && ! preg_match('/\b(?:ruc|c[eé]dula|ministerio|instituci[oó]n|cargo|autorizaci[oó]n|movilizaci[oó]n|transporte|espec[ií]menes|proyecto|empresa|compa[ñn][ií]a|consorcio|S\.A\.?|LTDA|universidad|gerente|director[a]?|representante|responsable|atentamente)\b/iu', $valor);
    }
}
