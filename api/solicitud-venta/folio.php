<?php

declare(strict_types=1);

/**
 * Calcula el siguiente folio visible de Solicitud de Venta a partir de los
 * folios ya asignados en SharePoint. El numero se reinicia automaticamente al
 * cambiar de anio porque solo se consideran titulos SV-AAAA-NNNNNN del anio
 * actual.
 */
function svSiguienteFolioAnual(string $graphToken, string $siteId, string $listId): string
{
    $zona = new DateTimeZone('America/Monterrey');
    $anio = (int) (new DateTimeImmutable('now', $zona))->format('Y');
    $prefijo = sprintf('SV-%04d-', $anio);
    $maximo = 0;

    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
        . '/lists/' . rawurlencode($listId)
        . '/items?$select=id&$expand=fields($select=Title,Es_Principal)&$top=200';

    while ($url !== '') {
        $respuesta = ejecutarCurlJson($url, 'GET', [
            'Authorization: Bearer ' . $graphToken,
            'Accept: application/json',
        ]);

        foreach (($respuesta['value'] ?? []) as $item) {
            if (!is_array($item)) continue;
            $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
            $title = strtoupper(trim((string) ($fields['Title'] ?? '')));
            if (!str_starts_with($title, $prefijo)) continue;

            // Componentes secundarios comparten grupo/folio y no deben consumir
            // otro consecutivo. Si Es_Principal no existe en registros antiguos,
            // el titulo exacto sigue siendo suficiente para detectar el maximo.
            if (array_key_exists('Es_Principal', $fields) && !(bool) $fields['Es_Principal']) continue;

            if (!preg_match('/^SV-' . preg_quote((string) $anio, '/') . '-(\d{6})$/', $title, $match)) continue;
            $maximo = max($maximo, (int) $match[1]);
        }

        $url = trim((string) ($respuesta['@odata.nextLink'] ?? ''));
    }

    $siguiente = $maximo + 1;
    if ($siguiente > 999999) {
        throw new RuntimeException('Se alcanzo el limite anual de 999999 solicitudes.');
    }

    return sprintf('SV-%04d-%06d', $anio, $siguiente);
}


/**
 * El folio anual es un identificador comercial, NO el ID numerico de Graph.
 * Un ID recibido del cliente es solo una pista: verificar siempre el titulo
 * exacto y que corresponda al registro principal. No devolver secundarios.
 * Las comprobaciones de propietario, estado y token de cada endpoint siguen
 * siendo obligatorias antes de leer datos protegidos o modificar el registro.
 */
function svEsPrincipalDelFolio(array $item, string $folio): bool
{
    $id = trim((string) ($item['id'] ?? ''));
    $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
    if (!preg_match('/^[1-9]\d*$/D', $id)) return false;
    if (strtoupper(trim((string) ($fields['Title'] ?? ''))) !== $folio) return false;
    $grupo = strtoupper(trim((string) ($fields['Solicitud_Grupo'] ?? '')));
    if ($grupo !== '' && $grupo !== $folio) return false;
    if (isset($fields['Es_Principal']) && !filter_var($fields['Es_Principal'], FILTER_VALIDATE_BOOLEAN)) return false;
    if (isset($fields['Componente_Numero']) && (int) $fields['Componente_Numero'] !== 1) return false;
    return true;
}

function svResolverPrincipalPorFolio(string $token, string $siteId, string $listId, string $folio, string $idSugerido = ''): array
{
    $folio = strtoupper(trim($folio));
    if (!preg_match('/^SV-\d{4}-\d{6,}$/D', $folio)) throw new RuntimeException('Folio invalido.');
    $base = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
        . '/lists/' . rawurlencode($listId) . '/items';
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];

    if (preg_match('/^[1-9]\d*$/D', $idSugerido)) {
        try {
            $item = svCurlJson($base . '/' . rawurlencode($idSugerido) . '?$expand=fields', 'GET', $headers);
            if (svEsPrincipalDelFolio($item, $folio)) return $item;
        } catch (RuntimeException $e) {
            // Solo una referencia inexistente puede requerir resolver de nuevo.
            if (!str_contains($e->getMessage(), 'HTTP 404')) throw $e;
        }
    }

    // Filtrar por el titulo exacto cuando el sitio lo admite; si Graph rechaza
    // la columna no indexada, usar la misma consulta paginada que el modulo
    // de componentes. Nunca sustituir el folio por su consecutivo numerico.
    $buscar = static function (string $url, array $headersConsulta) use ($folio): array {
        $coincidencias = [];
        $paginas = 0;
        while ($url !== '') {
            if (++$paginas > 100) throw new RuntimeException('Limite de busqueda del folio; no se modificaron registros.');
            $data = svCurlJson($url, 'GET', $headersConsulta);
            foreach (($data['value'] ?? []) as $item) {
                if (is_array($item) && svEsPrincipalDelFolio($item, $folio)) {
                    $coincidencias[(string) $item['id']] = $item;
                }
            }
            $url = trim((string) ($data['@odata.nextLink'] ?? ''));
        }
        return $coincidencias;
    };
    $consulta = '?$expand=fields&$top=200';
    try {
        $coincidencias = $buscar($base . $consulta . '&$filter=' . rawurlencode("fields/Title eq '" . $folio . "'"),
            array_merge($headers, ['Prefer: HonorNonIndexedQueriesWarningMayFailRandomly']));
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), 'HTTP 400')) throw $e;
        $coincidencias = $buscar($base . $consulta, $headers);
    }
    // Un indice puede tardar en reflejar una creacion: consultar las paginas
    // antes de declarar que el registro no existe.
    if (!$coincidencias) $coincidencias = $buscar($base . $consulta, $headers);
    if (count($coincidencias) !== 1) {
        throw new RuntimeException(count($coincidencias) > 1
            ? 'Folio duplicado en SharePoint; no se modificaron registros.'
            : 'No se encontro el registro principal del folio en SharePoint.');
    }
    return reset($coincidencias);
}
