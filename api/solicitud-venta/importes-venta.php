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
function svImporteVentaTexto(?float $value): string
{
    return $value === null ? 'No disponible' : '$' . number_format($value, 2, '.', ',');
}
function svImportesVentaCorreo(array $fields): array
{
    $i = svImportesVenta($fields);
    return [
        'precioLista' => $i['contado'] ? 'No aplica (contado)' : svImporteVentaTexto($i['precioLista']),
        'valorTotalConIntereses' => svImporteVentaTexto($i['valorTotalConIntereses'])
            . ($i['contado'] && $i['valorTotalConIntereses'] !== null ? ' (sin intereses)' : ''),
    ];
}
