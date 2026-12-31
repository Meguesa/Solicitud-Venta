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

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responderError(405, 'METHOD_NOT_ALLOWED', 'Metodo no permitido.');
}

$configPath = '/home/juanpab1/portal-config/config.php';
if (!is_file($configPath)) {
    responderError(500, 'CONFIG_NOT_FOUND', 'No se encontro la configuracion privada del portal.');
}

/** @var array<string,mixed> $config */
$config = require $configPath;
$tenantId = (string) ($config['solicitud_backend_tenant_id'] ?? '');
$clientId = (string) ($config['solicitud_backend_client_id'] ?? '');
$clientSecret = (string) ($config['solicitud_backend_client_secret'] ?? '');
$siteId = (string) ($config['solicitud_sharepoint_site_id'] ?? '');
$listId = (string) ($config['solicitud_sharepoint_list_id'] ?? '');

if ($tenantId === '' || $clientId === '' || $clientSecret === '' || $siteId === '' || $listId === '') {
    responderError(500, 'CONFIG_INCOMPLETE', 'La configuracion del backend esta incompleta.');
}

$claims = svUsuarioAutenticado($tenantId, $clientId);

$correoUsuario = strtolower(trim((string) ($claims['preferred_username'] ?? $claims['upn'] ?? '')));
$folio = strtoupper(trim((string) ($_POST['folio'] ?? '')));
$tipoDocumento = strtoupper(trim((string) ($_POST['tipoDocumento'] ?? '')));
$revisionEsperada = trim((string) ($_POST['revision'] ?? ''));
if ($revisionEsperada !== '' && (strlen($revisionEsperada) > 180 || str_contains($revisionEsperada, "\r") || str_contains($revisionEsperada, "\n"))) {
    responderError(400, 'INVALID_DRAFT_REVISION', 'La version del borrador no es valida.');
}
if ($tipoDocumento === 'FIRMA_CLIENTE') {
    $aceptacion = ['aceptaCondicionesEnganche' => ($_POST['aceptaCondicionesEnganche'] ?? '') === 'true',
        'condicionesEngancheVersion' => (string) ($_POST['condicionesEngancheVersion'] ?? '')];
    if (!svAceptaCondicionesEnganche($aceptacion, svCondicionesEnganche())) {
        responderError(409, 'ENGANCHE_CONSENT_REQUIRED', 'El cliente debe aceptar las condiciones del enganche vigentes antes de guardar su firma.');
    }
}
if ($tipoDocumento === 'FIRMA_VENDEDOR') {
    responderError(409, 'SELLER_ELECTRONIC_AUTHORIZATION', 'La autorización del vendedor se registra al enviar la solicitud.');
}

if (!preg_match('/^SV-(\d{4})-(\d{6,})$/', $folio, $folioMatch)) {
    responderError(400, 'INVALID_FOLIO', 'El folio no es valido.');
}

$tiposPermitidos = [
    'ID_TITULAR', 'ID_SUSTITUTO', 'COMPROBANTE_DOMICILIO', 'COMPROBANTE_PAGO',
    'OTRO', 'FIRMA_CLIENTE', 'FIRMA_VENDEDOR', 'CORRIDA_FINANCIERA'
];
if (!in_array($tipoDocumento, $tiposPermitidos, true)) {
    responderError(400, 'INVALID_DOCUMENT_TYPE', 'El tipo de documento no esta permitido.');
}

$op04=(string)($_POST['operacion04']??'');
if ($op04!=='' && !preg_match('/^[a-f0-9]{32}$/D',$op04)) responderError(400,'QA04_ID','Operación inválida.');
if (isset($_POST['consultar04'])) {
    if (!$op04 || !$revisionEsperada) responderError(400,'QA04_ID','Faltan datos de la operación.');
    try {
        $t=obtenerGraphAppToken($tenantId,$clientId,$clientSecret);
        $row=svResolverPrincipalPorFolio($t,$siteId,$listId,$folio,trim((string)($_POST['itemId']??'')));
        $id=(string)$row['id'];
        $rev=verificarBorradorUsuario($t,$siteId,$listId,$id,$folio,$correoUsuario);
        $guard=d04Lock($folio);
        if (!$guard) responderError(409,'QA04_BUSY','Carga todavía en curso.');
        $ctx=p04Datos($t,obtenerDriveExpedientes($t,$siteId),$folio);
        $m=$ctx['recibo']??null;
        if (!$m) throw new RuntimeException();
        $r=d04Read($t,$ctx['base'],$m,$folio);
        $f=$ctx['files'][strtoupper($r['nombre'])]??null;
        if ($r['id']!==$op04 || $r['antes']!==$revisionEsperada || $r['revision']!==$rev ||
            $r['tipo']!==$tipoDocumento || $r['campo']!==($_POST['campoDocumento']??'') ||
            !$f || $r['archivo']!==$f['id'] || !hash_equals($r['sha256'],p04Hash($t,$ctx,$f)) ||
            verificarBorradorUsuario($t,$siteId,$listId,$id,$folio,$correoUsuario)!==$rev) throw new RuntimeException();
        echo json_encode(['ok'=>true,'folio'=>$folio,'tipoDocumento'=>$tipoDocumento,'revision'=>$rev,
            'operacion04'=>$op04,'estadoCarga'=>'RECONCILIADO','pdf2D'=>null,
            'archivo'=>['id'=>$f['id'],'name'=>$f['name'],'webUrl'=>$f['webUrl']??'']],JSON_THROW_ON_ERROR);
        exit;
    } catch (Throwable $e) { responderError(409,'QA04_UNCONFIRMED','No se confirmó la carga. Reabre el borrador para verificarla.'); }
}
if (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
    responderError(400, 'FILE_REQUIRED', 'No se recibio ningun archivo.');
}

$archivo = $_FILES['archivo'];
$errorUpload = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
if ($errorUpload !== UPLOAD_ERR_OK) {
    responderError(400, 'UPLOAD_ERROR', describirErrorUpload($errorUpload));
}

$tmpName = (string) ($archivo['tmp_name'] ?? '');
$originalName = (string) ($archivo['name'] ?? 'archivo');
$size = (int) ($archivo['size'] ?? 0);
if ($tmpName === '' || !is_uploaded_file($tmpName)) {
    responderError(400, 'INVALID_UPLOAD', 'El archivo recibido no es valido.');
}
if ($size <= 0 || $size > 12 * 1024 * 1024) {
    responderError(400, 'FILE_SIZE', 'El archivo debe pesar entre 1 byte y 12 MB.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($tmpName);
$mimePermitidos = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',
];
if (!isset($mimePermitidos[$mime])) {
    responderError(400, 'FILE_TYPE', 'Solo se permiten archivos JPG, PNG, WEBP o PDF.');
}
if ($tipoDocumento === 'FIRMA_CLIENTE' && ($mime !== 'image/png' || $size < 500 || @getimagesize($tmpName) === false)) {
    responderError(400, 'INVALID_SIGNATURE', 'La firma del cliente debe ser una imagen PNG válida.');
}
if ($tipoDocumento === 'CORRIDA_FINANCIERA' && $mime !== 'application/pdf') {
    responderError(400, 'FINANCING_PDF_REQUIRED', 'La corrida financiera debe guardarse como archivo PDF.');
}

try {
    $graphToken = obtenerGraphAppToken($tenantId, $clientId, $clientSecret);
    $principal = svResolverPrincipalPorFolio($graphToken, $siteId, $listId, $folio, trim((string) ($_POST['itemId'] ?? '')));
    $itemId = (string) $principal['id'];
    $lock04=d04Lock($folio);
    if (!$lock04) responderError(409,'QA04_BUSY','Otra carga está en curso. Reintenta en unos segundos.');
    $revisionAnterior = verificarBorradorUsuario($graphToken, $siteId, $listId, $itemId, $folio, $correoUsuario);
    if ($revisionEsperada !== '' && !hash_equals($revisionAnterior, $revisionEsperada)) {
        responderError(409, 'DRAFT_CONFLICT', 'El borrador cambio en otra sesion. Reabre la solicitud antes de cargar documentos.');
    }
    $driveId = obtenerDriveExpedientes($graphToken, $siteId);
    $doc2D=null;
    if ($tipoDocumento==='CORRIDA_FINANCIERA') {
        if (isset($_POST['revision2D'])) {
            $doc2D=qaLeer($graphToken,$driveId,$folio);
            qa2Validar($clientSecret,$doc2D,$folio,$itemId,$correoUsuario,$_POST['revision2D']);
            if (!$revisionEsperada || !qa2Apto($principal['fields'],$doc2D)) qaDenegar();
        } else qaVerificarAntes($graphToken,$siteId,$principal['fields'],$folio,$itemId,$correoUsuario,$driveId);
    }
    asegurarCarpetaFolio($graphToken, $driveId, $folio);

    $extension = $mimePermitidos[$mime];
    $baseOriginal = pathinfo($originalName, PATHINFO_FILENAME);
    $baseOriginal = sanitizarNombreArchivo($baseOriginal);
    if ($baseOriginal === '') $baseOriginal = strtolower($tipoDocumento);

    if (str_starts_with($tipoDocumento, 'FIRMA_')) {
        $nombreFinal = $tipoDocumento . '.png';
    } elseif ($tipoDocumento === 'CORRIDA_FINANCIERA') {
        // Nombre determinista: una nueva corrida sustituye la anterior del mismo folio.
        $nombreFinal = 'CORRIDA_FINANCIERA_' . $folio . '.pdf';
    } else {
        $campo = trim((string) ($_POST['campoDocumento'] ?? ''));
        if ($campo === '') responderError(400,'QA04_FIELD','Actualiza la página antes de cargar.');
        $nombreFinal = '';
    }

    $contenido = file_get_contents($tmpName);
    if (!is_string($contenido)) throw new RuntimeException('No fue posible leer el archivo recibido.');

    $estadoCarga = 'GUARDADO';
    if ($nombreFinal === '') {
        if (!$revisionEsperada) responderError(409,'DRAFT_CONFLICT','Reabre el borrador para actualizar la revisión.');
        try {
            $ahora04 = verificarBorradorUsuario($graphToken,$siteId,$listId,$itemId,$folio,$correoUsuario);
            if ($revisionAnterior === '' || !hash_equals($revisionAnterior,$ahora04)) {
                responderError(409,'DRAFT_CONFLICT','Cambio el borrador. Reabre antes de cargar.');
            }
            [$driveItem, $estadoCarga, $ctx04] = p04Registrar($graphToken, $driveId, $folio,
                $tipoDocumento, $campo, $extension, $mime, $contenido);
        } catch (DomainException | InvalidArgumentException $e) {
            responderError(409,'QA04_REVIEW',$e->getMessage());
        } catch (Throwable $e) {
            error_log('Documentos 04: '.$e->getMessage());
            responderError(502,'QA04_VERIFY','No se pudo confirmar el documento. Revisa el expediente y reintenta.');
        }
    } else {
        $driveItem = subirArchivoGraph($graphToken, $driveId, $folio, $nombreFinal, $mime, $contenido);
        if ($mime==='application/pdf') {
            $base='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId);
            if (!hash_equals(hash('sha256',$contenido),p04Hash($graphToken,['base'=>$base],$driveItem)))
                responderError(409,'QA04_PDF','No se confirmó la integridad del PDF. Solicita revisión a Sistemas.');
        }
    }
    if ($tipoDocumento === 'FIRMA_CLIENTE') {
        svGuardarCondicionesEnganche($graphToken, $driveId, $folio, svCondicionesEnganche(), $contenido, 'PRESENCIAL');
    }
    $revisionNueva = actualizarIndicadoresDocumento($graphToken, $siteId, $listId, $itemId, $tipoDocumento, $revisionEsperada);
    if ($revisionEsperada !== '' && $revisionNueva === '') {
        throw new RuntimeException('No fue posible recuperar la version despues de cargar el documento.');
    }
    if ($nombreFinal==='' && $op04!=='') {
        $receipt=['folio'=>$folio,'id'=>$op04,'tipo'=>$tipoDocumento,'campo'=>$campo,'antes'=>$revisionEsperada,
            'revision'=>$revisionNueva,'nombre'=>$driveItem['name'],'archivo'=>$driveItem['id'],
            'sha256'=>hash('sha256',$contenido),'fecha'=>gmdate('c')];
        d04Receipt($graphToken,$ctx04,$receipt);
    }
} catch (Throwable $error) {
    error_log('Solicitud Venta archivo: ' . $error->getMessage());
    if (str_contains($error->getMessage(), 'HTTP 412')) {
        responderError(409, 'DRAFT_CONFLICT', 'El borrador cambio durante la carga. Reabre la solicitud y verifica su expediente antes de continuar.');
    }
    responderError(502, 'FILE_SAVE_FAILED', 'No fue posible guardar el archivo en el expediente: ' . $error->getMessage());
}

http_response_code(201);
echo json_encode([
    'ok' => true,
    'folio' => $folio,
    'tipoDocumento' => $tipoDocumento,
    'operacion04'=>$op04,
    'revision' => $revisionNueva,
    'estadoCarga' => $estadoCarga,
        'pdf2D'=>$doc2D ? qa2Firma($clientSecret,'pdf',$doc2D,$revisionNueva) : null,
    'archivo' => [
        'name' => (string) ($driveItem['name'] ?? $nombreFinal),
        'id' => (string) ($driveItem['id'] ?? ''),
        'webUrl' => (string) ($driveItem['webUrl'] ?? ''),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;

function responderError(int $status, string $code, string $message): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $code, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function describirErrorUpload(int $error): string
{
    return match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el limite permitido por el servidor.',
        UPLOAD_ERR_PARTIAL => 'El archivo se recibio de forma incompleta.',
        UPLOAD_ERR_NO_FILE => 'No se recibio ningun archivo.',
        default => 'Ocurrio un error al recibir el archivo.',
    };
}

function sanitizarNombreArchivo(string $nombre): string
{
    $nombre = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($nombre));
    $nombre = is_string($nombre) ? trim($nombre, '_') : '';
    return substr($nombre, 0, 80);
}

function obtenerAuthorizationHeader(): string
{
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) return trim((string) $_SERVER['HTTP_AUTHORIZATION']);
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) return trim((string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) return trim((string) $value);
        }
    }
    return '';
}

/** @return array<string,mixed> */
function validarAccessTokenEntra(string $jwt, string $tenantId, string $clientId): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('JWT con formato invalido.');
    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $header = json_decode(base64UrlDecode($encodedHeader), true);
    $claims = json_decode(base64UrlDecode($encodedPayload), true);
    if (!is_array($header) || !is_array($claims)) throw new RuntimeException('JWT no decodificable.');
    if (($header['alg'] ?? '') !== 'RS256' || (string) ($claims['ver'] ?? '') !== '2.0') throw new RuntimeException('JWT no soportado.');

    $metadata = obtenerJsonRemoto('https://login.microsoftonline.com/' . rawurlencode($tenantId) . '/v2.0/.well-known/openid-configuration');
    if (!hash_equals((string) ($metadata['issuer'] ?? ''), (string) ($claims['iss'] ?? ''))) throw new RuntimeException('Issuer invalido.');
    if (!hash_equals(strtolower($clientId), strtolower((string) ($claims['aud'] ?? '')))) throw new RuntimeException('Audience invalido.');
    if (!hash_equals(strtolower($tenantId), strtolower((string) ($claims['tid'] ?? '')))) throw new RuntimeException('Tenant invalido.');

    $now = time();
    if ((int) ($claims['exp'] ?? 0) <= $now) throw new RuntimeException('Token expirado.');
    if ((int) ($claims['nbf'] ?? 0) > ($now + 60)) throw new RuntimeException('Token aun no valido.');

    $kid = (string) ($header['kid'] ?? '');
    $jwks = obtenerJsonRemoto((string) ($metadata['jwks_uri'] ?? ''));
    $signingKey = null;
    foreach (($jwks['keys'] ?? []) as $key) {
        if (is_array($key) && (string) ($key['kid'] ?? '') === $kid) {
            $signingKey = $key;
            break;
        }
    }
    if (!is_array($signingKey) || empty($signingKey['x5c'][0])) throw new RuntimeException('Signing key no encontrada.');

    $body = preg_replace('/\s+/', '', (string) $signingKey['x5c'][0]);
    $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split((string) $body, 64, "\n") . "-----END CERTIFICATE-----\n";
    $publicKey = openssl_pkey_get_public($pem);
    if ($publicKey === false) throw new RuntimeException('Clave publica invalida.');
    if (openssl_verify($encodedHeader . '.' . $encodedPayload, base64UrlDecode($encodedSignature), $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('Firma JWT invalida.');
    }
    return $claims;
}

function obtenerGraphAppToken(string $tenantId, string $clientId, string $clientSecret): string
{
    $url = 'https://login.microsoftonline.com/' . rawurlencode($tenantId) . '/oauth2/v2.0/token';
    $body = http_build_query([
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'scope' => 'https://graph.microsoft.com/.default',
        'grant_type' => 'client_credentials',
    ], '', '&', PHP_QUERY_RFC3986);
    $json = ejecutarCurlJson($url, 'POST', ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], $body);
    $token = (string) ($json['access_token'] ?? '');
    if ($token === '') throw new RuntimeException('Entra ID no devolvio access_token para Graph.');
    return $token;
}

function verificarBorradorUsuario(string $graphToken, string $siteId, string $listId, string $itemId, string $folio, string $correoUsuario): string
{
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/lists/' . rawurlencode($listId) . '/items/' . rawurlencode($itemId) . '?$expand=fields($select=Title,field_1,Vendedor_Correo)';
    $item = ejecutarCurlJson($url, 'GET', ['Authorization: Bearer ' . $graphToken, 'Accept: application/json']);
    $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
    if (strtoupper(trim((string) ($fields['field_1'] ?? ''))) !== 'BORRADOR') throw new RuntimeException('La solicitud ya no esta en BORRADOR.');
    if (!hash_equals(strtoupper(trim((string) ($fields['Title'] ?? ''))), $folio)) throw new RuntimeException('El folio no corresponde al item solicitado.');
    $correoBorrador = strtolower(trim((string) ($fields['Vendedor_Correo'] ?? '')));
    if ($correoBorrador === '' || $correoUsuario === '' || !hash_equals($correoBorrador, $correoUsuario)) throw new RuntimeException('El borrador no pertenece al usuario autenticado.');
    return trim((string) ($item['eTag'] ?? $item['@odata.etag'] ?? ''));
}

function obtenerDriveExpedientes(string $graphToken, string $siteId): string
{
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/drives?$select=id,name,webUrl';
    $drives = ejecutarCurlJson($url, 'GET', ['Authorization: Bearer ' . $graphToken, 'Accept: application/json']);
    foreach (($drives['value'] ?? []) as $drive) {
        if (!is_array($drive)) continue;
        $nombre = strtolower(trim((string) ($drive['name'] ?? '')));
        if (in_array($nombre, ['expedientes_ventas', 'expedientes ventas'], true)) {
            $id = (string) ($drive['id'] ?? '');
            if ($id !== '') return $id;
        }
    }
    throw new RuntimeException('No se encontro la biblioteca Expedientes_Ventas.');
}

function asegurarCarpetaFolio(string $graphToken, string $driveId, string $folio): void
{
    $url = 'https://graph.microsoft.com/v1.0/drives/' . rawurlencode($driveId) . '/root/children';
    $body = json_encode([
        'name' => $folio,
        'folder' => new stdClass(),
        '@microsoft.graph.conflictBehavior' => 'fail',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    [$status, $response] = ejecutarCurlRaw($url, 'POST', [
        'Authorization: Bearer ' . $graphToken,
        'Accept: application/json',
        'Content-Type: application/json',
    ], (string) $body);

    if ($status >= 200 && $status < 300) return;
    if ($status === 409) return;
    $decoded = json_decode($response, true);
    $detalle = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : '';
    throw new RuntimeException('No fue posible preparar la carpeta del folio' . ($detalle !== '' ? ': ' . $detalle : '.'));
}

/** @return array<string,mixed> */
function subirArchivoGraph(string $graphToken, string $driveId, string $folio, string $nombre, string $mime, string $contenido): array
{
    $path = rawurlencode($folio) . '/' . rawurlencode($nombre);
    $url = 'https://graph.microsoft.com/v1.0/drives/' . rawurlencode($driveId) . '/root:/' . $path . ':/content';
    return ejecutarCurlJson($url, 'PUT', [
        'Authorization: Bearer ' . $graphToken,
        'Accept: application/json',
        'Content-Type: ' . $mime,
    ], $contenido, 30);
}

function actualizarIndicadoresDocumento(string $graphToken, string $siteId, string $listId, string $itemId, string $tipo, string $revision = ''): string
{
    $fields = [];
    if ($tipo === 'FIRMA_CLIENTE') $fields['field_102'] = 'FIRMADO';
    if ($tipo === 'FIRMA_VENDEDOR') $fields['field_103'] = 'FIRMADO';

    $booleanTargets = [
        'ID_TITULAR' => 'Documento_ID_Titular',
        'ID_SUSTITUTO' => 'Documento_ID_Sustituto',
        'COMPROBANTE_DOMICILIO' => 'Documento_Comprobante_Domicilio',
        'COMPROBANTE_PAGO' => 'Documento_Comprobante_Pago',
    ];

    if (isset($booleanTargets[$tipo])) {
        $columnsUrl = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/lists/' . rawurlencode($listId) . '/columns?$select=name,displayName';
        $columns = ejecutarCurlJson($columnsUrl, 'GET', ['Authorization: Bearer ' . $graphToken, 'Accept: application/json']);
        $target = normalizar((string) $booleanTargets[$tipo]);
        foreach (($columns['value'] ?? []) as $column) {
            if (!is_array($column)) continue;
            $name = (string) ($column['name'] ?? '');
            $display = (string) ($column['displayName'] ?? '');
            if (normalizar($name) === $target || normalizar($display) === $target) {
                $fields[$name] = true;
                break;
            }
        }
    }

    if (!$fields) return $revision;
    $base = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/lists/' . rawurlencode($listId) . '/items/' . rawurlencode($itemId);
    $body = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = ['Authorization: Bearer ' . $graphToken, 'Accept: application/json', 'Content-Type: application/json'];
    if ($revision !== '') $headers[] = 'If-Match: ' . $revision;
    $resultado = ejecutarCurlJson($base . '/fields', 'PATCH', $headers, (string) $body);
    if ($revision === '') return '';
    $nueva = trim((string) ($resultado['@odata.etag'] ?? $resultado['eTag'] ?? ''));
    if ($nueva !== '') return $nueva;
    $item = ejecutarCurlJson($base . '?$select=id,eTag', 'GET', ['Authorization: Bearer ' . $graphToken, 'Accept: application/json', 'Cache-Control: no-store']);
    return trim((string) ($item['eTag'] ?? $item['@odata.etag'] ?? ''));
}

function normalizar(string $value): string
{
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '', $value);
    return is_string($value) ? $value : '';
}

/** @return array{0:int,1:string} */
function ejecutarCurlRaw(string $url, string $method, array $headers, ?string $body = null, int $timeout = 15): array
{
    $curl = curl_init($url);
    if ($curl === false) throw new RuntimeException('No fue posible inicializar cURL.');
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($response === false) throw new RuntimeException('La solicitud remota fallo: ' . $error);
    return [$status, (string) $response];
}

/** @return array<string,mixed> */
function ejecutarCurlJson(string $url, string $method, array $headers, ?string $body = null, int $timeout = 15): array
{
    [$status, $response] = ejecutarCurlRaw($url, $method, $headers, $body, $timeout);
    $decoded = json_decode($response, true);
    if ($status < 200 || $status >= 300) {
        $detalle = is_array($decoded) ? (string) ($decoded['error']['message'] ?? $decoded['error_description'] ?? '') : '';
        throw new RuntimeException('Servicio remoto respondio HTTP ' . $status . ($detalle !== '' ? ': ' . $detalle : '.'));
    }
    if (!is_array($decoded)) throw new RuntimeException('El servicio remoto no devolvio JSON valido.');
    return $decoded;
}

/** @return array<string,mixed> */
function obtenerJsonRemoto(string $url): array
{
    return ejecutarCurlJson($url, 'GET', ['Accept: application/json', 'User-Agent: Portal-JJP-Solicitud-Venta/1.0']);
}

function base64UrlDecode(string $value): string
{
    $remainder = strlen($value) % 4;
    if ($remainder > 0) $value .= str_repeat('=', 4 - $remainder);
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if ($decoded === false) throw new RuntimeException('Base64Url invalido.');
    return $decoded;
}
