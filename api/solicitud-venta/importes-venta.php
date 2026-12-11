<?php
declare(strict_types=1);

/**
 * Importes de presentación. No modifica las columnas de SharePoint.
 * field_82 = suma de pagos de la corrida, sin enganche; field_64 = enganche.
 * No se presenta un cero inventado si faltan los importes de una corrida.
 */
function svImportesVenta(array $fields): array
{
    $numero = static function ($value): ?float {
        if ($value === null || $value === '' || !is_numeric($value)) return null;
        $n = (float) $value;
        return is_finite($n) && $n >= 0 ? $n : null;
    };
    $forma = strtoupper(trim((string) ($fields['field_62'] ?? '')));
    $credito = in_array($forma, ['CREDITO', 'CRÉDITO'], true);
    $contado = $forma === 'CONTADO';
    $precioVenta = $numero($fields['field_63'] ?? null);
    $lista = $credito ? $numero($fields['field_76'] ?? null) : null;
    $enganche = $numero($fields['field_64'] ?? null);
    $pagos = $numero($fields['field_82'] ?? null);
    $total = null;
    if ($credito && $enganche !== null && $pagos !== null && $lista !== null
        && ($pagos > 0 || ($precioVenta !== null && $enganche >= $precioVenta))) {
        $total = (round($enganche * 100) + round($pagos * 100)) / 100;
    } elseif ($contado) {
        $total = $precioVenta;
    }
    return ['credito' => $credito, 'contado' => $contado, 'precioVenta' => $precioVenta,
        'precioLista' => $lista, 'valorTotalConIntereses' => $total];
}
/** Modalidad de presentacion; no cambiar field_62 ni los importes firmados. */
function svFinanciamientoSinIntereses(array $fields): bool
{
    $i = svImportesVenta($fields);
    $tasa = $fields['field_79'] ?? null;
    return $i['credito'] && $i['valorTotalConIntereses'] !== null
        && is_numeric($tasa) && is_finite((float)$tasa) && (float)$tasa === 0.0;
}
function svFinanciamientoModalidad(array $fields): string
{
    if (!svImportesVenta($fields)['credito']) return '';
    $tasa = $fields['field_79'] ?? null;
    if (!is_numeric($tasa) || !is_finite((float)$tasa) || (float)$tasa < 0) return 'Tasa no disponible';
    if (svFinanciamientoSinIntereses($fields)) {
        $meses = $fields['field_66'] ?? $fields['field_73'] ?? null;
        $plazo = is_numeric($meses) && is_finite((float)$meses) && (float)$meses > 0 && (float)$meses === floor((float)$meses)
            ? ((int)$meses) . ((int)$meses === 1 ? ' mes ' : ' meses ') : '';
        return $plazo . 'sin intereses (0%)';
    }
    return (float)$tasa > 0 ? 'Con intereses' : 'Tasa 0%; corrida incompleta';
}
function svFormaPagoPresentacion(array $fields): string
{
    if (svFinanciamientoSinIntereses($fields)) return 'CRÉDITO — ' . svFinanciamientoModalidad($fields);
    $forma = trim((string)($fields['field_62'] ?? ''));
    return $forma !== '' ? $forma : 'No disponible';
}
function svImporteVentaTexto(?float $value): string
{
    return $value === null ? 'No disponible' : '$' . number_format($value, 2, '.', ',');
}
function svImportesVentaCorreo(array $fields): array
{
    $i = svImportesVenta($fields);
    return [
        'formaPagoPresentacion' => svFormaPagoPresentacion($fields),
        'precioLista' => $i['contado'] ? 'No aplica (contado)' : svImporteVentaTexto($i['precioLista']),
        'valorTotalConIntereses' => svImporteVentaTexto($i['valorTotalConIntereses'])
            . ($i['contado'] && $i['valorTotalConIntereses'] !== null ? ' (sin intereses)' : ''),
    ];
}
