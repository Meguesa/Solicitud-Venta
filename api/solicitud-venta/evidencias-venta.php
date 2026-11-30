<?php
declare(strict_types=1);

function svCondicionesEnganche(): array
{
    return ['version' => 'enganche-2026-11-30-v1', 'texto' => 'El solicitante reconoce que el enganche se aplicará al precio de los bienes y/o servicios solicitados. En servicios funerarios a futuro, podrá rescindir el contrato dentro de los cinco días hábiles siguientes a su firma y recibir la devolución íntegra de lo pagado dentro de los cinco días hábiles siguientes a la notificación escrita de cancelación. Transcurridos los plazos legales aplicables, el enganche podrá ser no reembolsable por cancelación imputable al solicitante, únicamente en la medida permitida por el contrato de adhesión correspondiente y la legislación aplicable. Esta condición no implica renuncia a los derechos del consumidor.'];
}

function svAceptaCondicionesEnganche(array $payload, array $condiciones): bool
{
    return ($payload['aceptaCondicionesEnganche'] ?? false) === true
        && is_string($payload['condicionesEngancheVersion'] ?? null)
        && hash_equals((string) ($condiciones['version'] ?? ''), $payload['condicionesEngancheVersion']);
}

function svEvidenciaUrl(string $driveId, string $folio, string $nombre): string
{
    return 'https://graph.microsoft.com/v1.0/drives/' . rawurlencode($driveId)
        . '/root:/' . rawurlencode($folio) . '/' . rawurlencode($nombre) . ':/content';
}

function svEvidenciaGuardar(string $token, string $driveId, string $folio, string $nombre, array $data): void
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    svCurlJson(svEvidenciaUrl($driveId, $folio, $nombre), 'PUT', [
        'Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json',
    ], $body);
}

function svEvidenciaLeer(string $token, string $driveId, string $folio, string $nombre): array
{
    try {
        $data = svCurlJson(svEvidenciaUrl($driveId, $folio, $nombre), 'GET', [
            'Authorization: Bearer ' . $token, 'Accept: application/json',
        ]);
        return ($data['folio'] ?? '') === $folio ? $data : [];
    } catch (Throwable $error) {
        if (!str_contains($error->getMessage(), 'HTTP 404')) throw $error;
        return [];
    }
}

function svGuardarCondicionesEnganche(string $token, string $driveId, string $folio, array $condiciones, string $firma, string $metodo, string $snapshotHash = ''): void
{
    if (empty($condiciones['version']) || empty($condiciones['texto'])) throw new RuntimeException('Condiciones de enganche no disponibles.');
    svEvidenciaGuardar($token, $driveId, $folio, '_CONDICIONES_ENGANCHE.json', [
        'folio' => $folio, 'aceptado' => true, 'aceptadoUtc' => gmdate('c'), 'metodo' => $metodo,
        'version' => $condiciones['version'], 'texto' => $condiciones['texto'],
        'textoSha256' => hash('sha256', (string) $condiciones['texto']),
        'firmaClienteSha256' => hash('sha256', $firma), 'snapshotSha256' => $snapshotHash,
    ]);
}

function svCondicionesFirmaValidas(array $evidencia, ?string $firma): bool
{
    return $firma !== null && $firma !== '' && ($evidencia['aceptado'] ?? false) === true
        && is_string($evidencia['texto'] ?? null) && is_string($evidencia['textoSha256'] ?? null)
        && is_string($evidencia['firmaClienteSha256'] ?? null)
        && hash_equals($evidencia['textoSha256'], hash('sha256', $evidencia['texto']))
        && hash_equals($evidencia['firmaClienteSha256'], hash('sha256', $firma));
}

/** Registro interno de autorización simple, no e.firma ni firma electrónica avanzada. */
function svAutorizacionVendedorDatos(array $claims, string $folio, string $etapa, array $documento, string $fechaUtc): array
{
    $correo = strtolower(trim((string) ($claims['preferred_username'] ?? $claims['upn'] ?? '')));
    $oid = trim((string) ($claims['oid'] ?? ''));
    if ($correo === '' || $oid === '') throw new RuntimeException('No se pudo identificar de forma completa al vendedor autenticado.');
    if (!in_array($etapa, ['ENVIO_A_FIRMA', 'ENVIO_A_VOBO'], true)) throw new RuntimeException('Etapa de autorización inválida.');
    $json = json_encode($documento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return [
        'version' => 1, 'tipo' => 'AUTORIZACION_ELECTRONICA_INTERNA', 'folio' => $folio,
        'etapa' => $etapa, 'autorizadoUtc' => $fechaUtc,
        'usuarioId' => $oid, 'correo' => $correo, 'nombre' => trim((string) ($claims['name'] ?? $correo)),
        'tenantId' => (string) ($claims['tid'] ?? ''),
        'metodo' => (string) ($claims['auth_mode'] ?? 'ENTRA_ACCESS_TOKEN'),
        'declaracion' => 'Al enviar la solicitud, el vendedor confirma que revisó y autoriza la información capturada.',
        'documentoSha256' => hash('sha256', $json),
    ];
}

/** Solo se invoca después de validar la sesión y propiedad de todos los componentes. */
function svAutorizacionVendedorRegistrar(string $token, array $config, string $driveId, string $folio, string $itemId, array $items, array $claims, string $etapa, array $snapshot = []): array
{
    $correo = strtolower(trim((string) ($claims['preferred_username'] ?? $claims['upn'] ?? '')));
    $base = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($config['siteId'])
        . '/lists/' . rawurlencode($config['listId']) . '/items/';
    $registros = [];
    foreach ($items as $item) {
        $id = (string) ($item['id'] ?? '');
        if (!ctype_digit($id) || (int) $id < 1) throw new RuntimeException('Componente sin identificador.');
        $registro = svCurlJson($base . rawurlencode($id) . '?$expand=fields', 'GET', [
            'Authorization: Bearer ' . $token, 'Accept: application/json',
        ]);
        $fields = $registro['fields'] ?? [];
        $owner = strtolower(trim((string) ($fields['Vendedor_Correo'] ?? '')));
        $grupo = strtoupper(trim((string) ($fields['Solicitud_Grupo'] ?? $fields['Title'] ?? '')));
        if ($owner === '' || !hash_equals($correo, $owner) || $grupo !== $folio
            || strtoupper(trim((string) ($fields['field_1'] ?? ''))) !== 'BORRADOR') {
            throw new RuntimeException('No se puede autorizar un componente ajeno o fuera de borrador.');
        }
        ksort($fields);
        $registros[$id] = $fields;
    }
    if (!isset($registros[$itemId])) throw new RuntimeException('No se encontró el componente principal.');
    ksort($registros);
    $documento = ['componentes' => $registros, 'snapshotFirmaRemota' => $snapshot];
    $evidencia = svAutorizacionVendedorDatos($claims, $folio, $etapa, $documento, gmdate('c'));
    // Evidencia independiente del indicador histórico de SharePoint.
    svEvidenciaGuardar($token, $driveId, $folio, '_AUTORIZACION_VENDEDOR.json', $evidencia);
    svCurlJson($base . rawurlencode($itemId) . '/fields', 'PATCH', [
        'Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json',
    ], '{"field_103":"FIRMADO"}');
    return $evidencia;
}

function svAutorizacionVendedorValida(array $evidencia, string $folio, string $correo): bool
{
    return ($evidencia['tipo'] ?? '') === 'AUTORIZACION_ELECTRONICA_INTERNA'
        && ($evidencia['folio'] ?? '') === $folio
        && $correo !== '' && hash_equals(strtolower(trim($correo)), (string) ($evidencia['correo'] ?? ''))
        && !empty($evidencia['usuarioId']) && !empty($evidencia['autorizadoUtc'])
        && preg_match('/^[a-f0-9]{64}$/D', (string) ($evidencia['documentoSha256'] ?? '')) === 1;
}
