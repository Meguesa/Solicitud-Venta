<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_documentos-expediente.php';
define('SV_COMPARAR',true);
require_once __DIR__ . '/_integridad-financiera.php';
require_once __DIR__ . '/folio.php';
require_once __DIR__ . '/evidencias-venta.php';
require_once __DIR__ . '/notificaciones-flujo.php';
require_once __DIR__ . '/pdf-final-lib.php';
require_once __DIR__ . '/pdf-branding.php';
require_once __DIR__ . '/pdf-final-layout.php';
require_once __DIR__ . '/pdf-final-layout-v2.php';
require_once __DIR__ . '/pdf-final-layout-v3.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    svResponderError(405, 'METHOD_NOT_ALLOWED', 'Metodo no permitido.');
}

$config = svConfig();
$claims = svUsuarioAutenticado($config['tenantId'], $config['clientId']);
$correoUsuario = strtolower(trim((string) ($claims['preferred_username'] ?? $claims['upn'] ?? '')));
if ($correoUsuario === '') {
    svResponderError(403, 'USER_EMAIL_REQUIRED', 'No fue posible identificar el correo del usuario.');
}

$rawBody = file_get_contents('php://input');
$payload = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($payload)) {
    svResponderError(400, 'INVALID_JSON', 'El cuerpo debe ser JSON valido.');
}

$folio = strtoupper(trim((string) ($payload['folio'] ?? '')));
if (!preg_match('/^SV-(\d{4})-(\d{6,})$/', $folio, $folioMatch)) {
    svResponderError(400, 'INVALID_FOLIO', 'El folio de la solicitud no es valido.');
}

$estatusDestino = 'PENDIENTE VOBO';

try {
    $graphToken = svGraphToken($config['tenantId'], $config['clientId'], $config['clientSecret']);
    $principal = svResolverPrincipalPorFolio($graphToken, $config['siteId'], $config['listId'], $folio, trim((string) ($payload['itemId'] ?? '')));
    $itemIdPrincipal = (string) $principal['id'];

    $principalFields = is_array($principal['fields'] ?? null) ? $principal['fields'] : [];
    validarPrincipal($principalFields, $folio, $correoUsuario);
    // Una captura provisional no constituye una solicitud lista para Vo.Bo.
    if (!empty($payload['revision2D']) || !empty($payload['resolver2D'])) qaDenegar();
    qaVerificarAntes($graphToken,$config['siteId'],$principalFields,$folio,$itemIdPrincipal,$correoUsuario);
    svValidarIdentificacionPrincipal($principalFields);
    p04Exigir($graphToken,svPdfDriveExpedientes($graphToken,$config['siteId']),$folio,$principalFields);

    $solicitudGrupo = strtoupper(trim((string) ($principalFields['Solicitud_Grupo'] ?? '')));
    if ($solicitudGrupo === '') $solicitudGrupo = $folio;

    $firmaCliente = strtoupper(trim((string) ($principalFields['field_102'] ?? '')));
    if ($firmaCliente !== 'FIRMADO') {
        svResponderError(409, 'SIGNATURES_REQUIRED', 'La firma del cliente debe estar guardada antes de enviar a Vo.Bo.');
    }

    $items = obtenerItemsGrupo(
        $graphToken,
        $config['siteId'],
        $config['listId'],
        $solicitudGrupo,
        $principal
    );

    if (!$items) {
        svResponderError(409, 'GROUP_EMPTY', 'No se encontraron componentes para la solicitud.');
    }

    $totalEsperado = (int) ($principalFields['Componente_Total'] ?? 0);
    // Graph puede tardar brevemente en reflejar los componentes recién
    // guardados. Reconsultar antes de informar una inconsistencia, pero NUNCA
    // omitir la validación ni autorizar con datos incompletos.
    if ($totalEsperado > 0 && count($items) !== $totalEsperado) {
        for ($reintento = 0; $reintento < 3 && count($items) !== $totalEsperado; $reintento++) {
            usleep(350000);
            $items = obtenerItemsGrupo(
                $graphToken, $config['siteId'], $config['listId'], $solicitudGrupo, $principal
            );
        }
    }
    if ($totalEsperado < 1 || count($items) !== $totalEsperado) {
        error_log(
            'Solicitud Venta COMPONENT_COUNT_MISMATCH folio=' . $folio
            . ' esperado=' . $totalEsperado . ' encontrado=' . count($items)
        );
        svResponderError(
            409,
            'COMPONENT_COUNT_MISMATCH',
            'La solicitud contiene ' . count($items) . ' componente(s) en SharePoint, pero espera '
                . $totalEsperado . '. Guarda todos los componentes y vuelve a validar.'
        );
    }

    $indices = [];
    $ids = [];
    foreach ($items as $item) {
        $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
        $numero = (int) ($fields['Componente_Numero'] ?? 0);
        $id = (string) ($item['id'] ?? '');
        if ($numero < 1 || $numero > $totalEsperado || $id === ''
            || isset($indices[$numero]) || isset($ids[$id])) {
            svResponderError(
                409,
                'COMPONENT_GROUP_INVALID',
                'Hay componentes duplicados o sin numeración válida. Guarda el borrador antes de validar.'
            );
        }
        $indices[$numero] = true;
        $ids[$id] = true;
        if ($numero === 1 && $id !== $itemIdPrincipal) {
            svResponderError(409, 'COMPONENT_PRINCIPAL_INVALID', 'El componente principal no coincide con la solicitud.');
        }
    }
    for ($numero = 1; $numero <= $totalEsperado; $numero++) {
        if (!isset($indices[$numero])) {
            svResponderError(409, 'COMPONENT_MISSING', 'Falta el componente ' . $numero . ' en SharePoint.');
        }
    }

    foreach ($items as $item) {
        $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
        $estado = strtoupper(trim((string) ($fields['field_1'] ?? '')));
        $correo = strtolower(trim((string) ($fields['Vendedor_Correo'] ?? '')));
        $grupo = strtoupper(trim((string) ($fields['Solicitud_Grupo'] ?? '')));

        if ($estado !== 'BORRADOR') {
            svResponderError(409, 'GROUP_NOT_DRAFT', 'Todos los componentes deben permanecer en BORRADOR antes de enviar a Vo.Bo.');
        }
        if ($correo === '' || !hash_equals($correo, $correoUsuario)) {
            svResponderError(403, 'GROUP_FORBIDDEN', 'Uno de los componentes no pertenece al vendedor autenticado.');
        }
        if ($grupo !== '' && $grupo !== $solicitudGrupo) {
            svResponderError(409, 'GROUP_MISMATCH', 'Uno de los componentes no pertenece al mismo grupo de solicitud.');
        }
    }

    usort($items, static function (array $a, array $b): int {
        $fa = is_array($a['fields'] ?? null) ? $a['fields'] : [];
        $fb = is_array($b['fields'] ?? null) ? $b['fields'] : [];
        return ((int) ($fa['Componente_Numero'] ?? 0)) <=> ((int) ($fb['Componente_Numero'] ?? 0));
    });


    // field_2 conserva la fecha/hora efectiva en la que el vendedor envia la
    // solicitud al flujo de Vo.Bo. Antes solo recibia la fecha del formulario,
    // por lo que el PDF terminaba mostrando 00:00.
    $fechaEnvioUtc = gmdate('Y-m-d\TH:i:s\Z');
    $driveFirma = svPdfDriveExpedientes($graphToken, $config['siteId']);
    svPdfAsegurarCarpeta($graphToken, $driveFirma, $folio);
    // El indicador de SharePoint no demuestra por sí solo la aceptación.
    $firmaClientePng = svPdfDescargarFirma($graphToken, $driveFirma, $folio, 'FIRMA_CLIENTE');
    $condicionesAceptadas = svEvidenciaLeer($graphToken, $driveFirma, $folio, '_CONDICIONES_ENGANCHE.json');
    if (!svCondicionesFirmaValidas($condicionesAceptadas, $firmaClientePng)) {
        // Conservar las solicitudes históricas que ya tenían ambas firmas
        // manuscritas. No usar este camino cuando existe evidencia nueva.
        $autorizacionPrevia = svEvidenciaLeer($graphToken, $driveFirma, $folio, '_AUTORIZACION_VENDEDOR.json');
        $firmaVendedorLegada = $condicionesAceptadas || $autorizacionPrevia ? null
            : svPdfDescargarFirma($graphToken, $driveFirma, $folio, 'FIRMA_VENDEDOR');
        if (!$firmaClientePng || !$firmaVendedorLegada || strtoupper(trim((string)($principalFields['field_103'] ?? ''))) !== 'FIRMADO') {
            svResponderError(409, 'ENGANCHE_CONSENT_REQUIRED', 'No existe evidencia válida de aceptación del enganche. El cliente debe leer las condiciones vigentes y firmar nuevamente.');
        }
    }
    svAutorizacionVendedorRegistrar($graphToken, $config, $driveFirma, $folio, $itemIdPrincipal, $items, $claims, 'ENVIO_A_VOBO');

    $actualizados = [];
    try {
        foreach ($items as $item) {
            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') throw new RuntimeException('Un componente no contiene ID de SharePoint.');
            actualizarEstatus(
                $graphToken,
                $config['siteId'],
                $config['listId'],
                $id,
                $estatusDestino,
                $fechaEnvioUtc
            );
            $actualizados[] = $id;
        }
    } catch (Throwable $updateError) {
        foreach ($actualizados as $idActualizado) {
            try {
                actualizarEstatus(
                    $graphToken,
                    $config['siteId'],
                    $config['listId'],
                    $idActualizado,
                    'BORRADOR'
                );
            } catch (Throwable $rollbackError) {
                error_log('Solicitud Venta rollback VoBo: ' . $rollbackError->getMessage());
            }
        }
        throw $updateError;
    }

    $componentes = [];
    foreach ($items as $item) {
        $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
        $componentes[] = [
            'itemId' => (string) ($item['id'] ?? ''),
            'title' => (string) ($fields['Title'] ?? ''),
            'componenteNumero' => (int) ($fields['Componente_Numero'] ?? 0),
        ];
    }

    // El PDF preliminar se genera inmediatamente despues de que la solicitud
    // entra a Vo.Bo. Comercial. Su falla no revierte el envio: la solicitud ya
    // quedo formalmente en revision y el PDF puede regenerarse desde su endpoint.
    $pdfPreliminar = [
        'generado' => false,
        'nombre' => 'SOLICITUD_PRELIMINAR_' . $folio . '.pdf',
        'url' => '/api/solicitud-venta/pdf-preliminar.php?folio=' . rawurlencode($folio),
        'message' => '',
    ];
    try {
        // La consulta usada para validar el grupo solo trae unas cuantas columnas.
        // Para el PDF volvemos a leer el grupo completo, igual que en el PDF final.
        $grupoPdfPreliminar = svPdfObtenerGrupo(
            $graphToken,
            $config['siteId'],
            $config['listId'],
            $folio
        );
        if (!$grupoPdfPreliminar) {
            throw new RuntimeException('No se pudo recuperar el grupo completo para el PDF preliminar.');
        }

        $resultadoPdfPreliminar = svPdfGenerarYGuardarPreliminarFisicoV3(
            $folio,
            $grupoPdfPreliminar,
            $graphToken,
            $config
        );
        $pdfPreliminar['generado'] = true;
        $pdfPreliminar['nombre'] = (string) ($resultadoPdfPreliminar['nombre'] ?? $pdfPreliminar['nombre']);
        $pdfPreliminar['message'] = 'PDF preliminar generado correctamente.';
    } catch (Throwable $pdfError) {
        $pdfPreliminar['message'] = 'La solicitud entro a Vo.Bo., pero el PDF preliminar debera regenerarse al abrirlo.';
        error_log('Solicitud Venta PDF preliminar al entrar a VoBo ' . $folio . ': ' . $pdfError->getMessage());
    }

    $notificacionComercial = [
        'enviado' => false,
        'grupo' => 'Solicitud Venta - Notificaciones Comercial',
        'destinatarios' => 0,
    ];
    try {
        $resultadoNotificacion = svNotificarEntradaVoboComercial(
            $graphToken,
            $config,
            $folio,
            $principalFields,
            count($items)
        );
        $notificacionComercial['enviado'] = (bool) ($resultadoNotificacion['enviado'] ?? false);
        $notificacionComercial['grupo'] = (string) ($resultadoNotificacion['grupo'] ?? $notificacionComercial['grupo']);
        $notificacionComercial['destinatarios'] = count($resultadoNotificacion['destinatarios'] ?? []);
    } catch (Throwable $notificationError) {
        error_log('Solicitud Venta notificacion VoBo Comercial ' . $folio . ': ' . $notificationError->getMessage());
    }

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'folio' => $folio,
        'solicitudGrupo' => $solicitudGrupo,
        'estatus' => $estatusDestino,
        'fechaEnvio' => $fechaEnvioUtc,
        'componentesActualizados' => count($componentes),
        'componentes' => $componentes,
        'pdfPreliminar' => $pdfPreliminar,
        'notificacionComercial' => $notificacionComercial,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('Solicitud Venta validar VoBo: ' . $error->getMessage());
    svResponderError(502, 'VALIDATION_TRANSITION_FAILED', 'No fue posible enviar la solicitud al flujo de Vo.Bo.');
}

/** @return array<string,mixed> */
function obtenerItemPrincipal(string $token, string $siteId, string $listId, string $itemId): array
{
    $campos = implode(',', [
        'Title', 'field_1', 'field_2', 'field_8', 'field_9', 'field_48', 'field_62', 'field_63', 'field_64', 'field_76', 'field_82',
        'Vendedor_Nombre', 'Vendedor_Correo', 'Solicitud_Grupo', 'Componente_Numero',
        'Componente_Total', 'field_102', 'field_103',
        'field_5', 'field_6', 'field_7', 'Cliente_Tipo_ID'
    ]);
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
        . '/lists/' . rawurlencode($listId)
        . '/items/' . rawurlencode($itemId)
        . '?$expand=fields($select=' . $campos . ')';

    return svCurlJson($url, 'GET', [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ]);
}

/** @param array<string,mixed> $fields */
/** La solicitud debe tener por lo menos una identificación del cliente. */
function svValidarIdentificacionPrincipal(array $fields): void
{
    $validacion = svIdentificacionClienteValida($fields);
    if ($validacion['ok']) return;

    if ($validacion['error'] === 'CLIENT_ID_TYPE_REQUIRED') {
        svResponderError(409, 'CLIENT_ID_TYPE_REQUIRED',
            'Selecciona el tipo de identificacion del numero capturado.');
    }
    svResponderError(409, 'CLIENT_IDENTIFICATION_REQUIRED',
        'Captura al menos uno: numero de identificacion, RFC o CURP antes de enviar.');
}

function validarPrincipal(array $fields, string $folio, string $correoUsuario): void
{
    $title = strtoupper(trim((string) ($fields['Title'] ?? '')));
    $grupo = strtoupper(trim((string) ($fields['Solicitud_Grupo'] ?? '')));
    $estado = strtoupper(trim((string) ($fields['field_1'] ?? '')));
    $correo = strtolower(trim((string) ($fields['Vendedor_Correo'] ?? '')));

    if ($title !== $folio && $grupo !== $folio) {
        svResponderError(409, 'DRAFT_MISMATCH', 'El registro principal no corresponde al folio solicitado.');
    }
    if ($estado !== 'BORRADOR') {
        svResponderError(409, 'DRAFT_NOT_EDITABLE', 'La solicitud ya no se encuentra en estado BORRADOR.');
    }
    if ($correo === '' || !hash_equals($correo, $correoUsuario)) {
        svResponderError(403, 'DRAFT_FORBIDDEN', 'La solicitud no pertenece al vendedor autenticado.');
    }
}

/** @param array<string,mixed> $principal
 *  @return array<int,array<string,mixed>>
 */
function obtenerItemsGrupo(
    string $token,
    string $siteId,
    string $listId,
    string $grupo,
    array $principal
): array {
    $campos = 'Title,field_1,Vendedor_Correo,Solicitud_Grupo,Componente_Numero,Componente_Total';

    // Lectura determinista. La consulta anterior intentaba primero un filtro
    // sobre Solicitud_Grupo con HonorNonIndexedQueriesWarningMayFailRandomly.
    // SharePoint puede tardar demasiado o fallar de forma intermitente con ese
    // patrón, dejando al navegador con "Failed to fetch". Para el volumen de
    // Solicitudes_Venta es más estable recorrer las páginas y filtrar en PHP.
    $items = [];
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
        . '/lists/' . rawurlencode($listId)
        . '/items?$expand=fields($select=' . $campos . ')&$top=200';

    while ($url !== '') {
        $respuesta = svCurlJson($url, 'GET', [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ]);

        foreach (($respuesta['value'] ?? []) as $item) {
            if (!is_array($item)) continue;
            $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
            $itemGrupo = strtoupper(trim((string) ($fields['Solicitud_Grupo'] ?? '')));
            $title = strtoupper(trim((string) ($fields['Title'] ?? '')));

            if ($itemGrupo === $grupo || ($itemGrupo === '' && $title === $grupo)) {
                $items[] = $item;
            }
        }

        $url = trim((string) ($respuesta['@odata.nextLink'] ?? ''));
    }

    if ($items) return $items;

    $principalFields = is_array($principal['fields'] ?? null) ? $principal['fields'] : [];
    $principalGrupo = strtoupper(trim((string) ($principalFields['Solicitud_Grupo'] ?? '')));
    $principalTitle = strtoupper(trim((string) ($principalFields['Title'] ?? '')));
    if ($principalGrupo === '' || $principalGrupo === $grupo || $principalTitle === $grupo) {
        return [$principal];
    }

    return [];
}

function actualizarEstatus(
    string $token,
    string $siteId,
    string $listId,
    string $itemId,
    string $estatus,
    string $fechaEnvio = ''
): void {
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId)
        . '/lists/' . rawurlencode($listId)
        . '/items/' . rawurlencode($itemId) . '/fields';

    $current=svCurlJson(substr($url,0,-strlen('/fields')).'?$expand=fields','GET',['Authorization: Bearer '.$token,'Accept: application/json']);
    $actual=strtoupper(trim((string)($current['fields']['field_1']??'')));
    $esperado=$estatus==='BORRADOR'?'PENDIENTE VOBO':'BORRADOR';
    $revision=(string)($current['eTag']??$current['@odata.etag']??'');
    if($actual!==$esperado||$revision==='')throw new RuntimeException('El estado cambió durante el envío.');
    $fields = ['field_1' => $estatus];
    if ($fechaEnvio !== '') $fields['field_2'] = $fechaEnvio;

    $body = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) throw new RuntimeException('No fue posible serializar el cambio de estatus.');

    svCurlJson($url, 'PATCH', [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
        'Content-Type: application/json',
        'If-Match: '.$revision,
    ], $body);
}
