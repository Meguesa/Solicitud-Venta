<?php
declare(strict_types=1);
ob_start();
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
function svUiReply(int $status, array $payload): never {
    if (ob_get_level()>0) ob_clean();
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (basename(__DIR__) !== 'solicitud-venta-qa' || !is_file(__DIR__.'/_qa_guard.php')) svUiReply(404,['ok'=>false]);
if (($_SERVER['REQUEST_METHOD']??'') !== 'POST') svUiReply(405,['ok'=>false,'message'=>'Método no permitido.']);
if (stripos((string)($_SERVER['CONTENT_TYPE']??''),'application/json') !== 0 ||
    (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') ||
    (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'https://portal.juanpablo.com.mx')) {
    svUiReply(403,['ok'=>false,'message'=>'Origen no permitido.']);
}
try {
    require_once __DIR__.'/_common.php';
    require_once __DIR__.'/registro-ui-consulta-lib.php';
    if (!function_exists('svQaAllowedEmail')) svUiReply(404,['ok'=>false]);
    $cfg = svConfig();
    $claims = svUsuarioAutenticado($cfg['tenantId'],$cfg['clientId']);
    if (!svQaAllowedEmail((string)($claims['preferred_username']??$claims['upn']??''))) svUiReply(403,['ok'=>false,'message'=>'Acceso exclusivo QA.']);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $raw = file_get_contents('php://input',false,null,0,1025);
    $input = is_string($raw) && strlen($raw)<=1024 ? json_decode($raw,true) : null;
    if (!is_array($input) || !is_string($input['area']??null) || !is_string($input['referencia']??null)) svUiReply(400,['ok'=>false,'message'=>'Referencia inválida.']);
    $area = $input['area'];
    $reference = svUiReference($area,$input['referencia']);
    if ($reference==='') svUiReply(400,['ok'=>false,'message'=>'Referencia inválida para el origen seleccionado.']);
    // Reutilizar exclusivamente el cliente certificado actualmente publicado de Operaciones.
    // No copiar secretos a QA ni ampliar permisos ni invocar endpoints de escritura.
    $helper = rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/registro-servicios/includes/registro-sharepoint.php';
    if (!is_file($helper) || !is_readable($helper)) throw new RuntimeException('OPERATIONS_HELPER_UNAVAILABLE');
    require_once $helper;
    $token = rs_sharepoint_token(rs_sharepoint_config(),'meguesajdjp.sharepoint.com');
    $result = svUiRecord($area,$reference,svUiReadOnly(svUiQuery($area,$reference),$token));
    if ($result['status']!==200) svUiReply($result['status'],['ok'=>false,'message'=>$result['message']]);
    svUiReply(200,['ok'=>true,'record'=>$result['record']]);
} catch (Throwable $error) {
    // No registrar nombres, referencias, tokens ni respuestas de SharePoint.
    error_log('QA Registro UI: consulta de Operaciones no disponible.');
    svUiReply(503,['ok'=>false,'message'=>'No fue posible consultar SharePoint. Verifica la conexión y permisos de Operaciones con Sistemas.']);
}
