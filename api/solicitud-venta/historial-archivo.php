<?php
declare(strict_types=1);
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
require_once __DIR__.'/autorizacion.php';
require_once __DIR__.'/historial-correcciones.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
if(!svSolicitudEstaAutenticado()){http_response_code(401);exit;}
if(!svSolicitudCanVobo()&&!svSolicitudCanCobranzaVobo()){http_response_code(403);exit;}
$folio=strtoupper(trim((string)($_GET['folio']??'')));
$revision=(string)($_GET['revision']??'');$numero=filter_var($_GET['numero']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
if(!svHistFolio($folio)||!svHistRevision($revision)||$numero===false){http_response_code(400);exit;}
try{
    $cfg=svConfig();$token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $d=svHistAbrirDocumento($token,$cfg,$folio,$revision,$numero);
    // Siempre descarga, nunca ejecuta contenido de archivos históricos en el portal.
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($d['nombre']));
    header('Content-Length: '.strlen($d['bytes']));
    echo $d['bytes'];
}catch(Throwable $e){
    error_log('SV historial: documento no disponible');
    http_response_code(404);echo 'Documento histórico no disponible o no verificado.';
}
