<?php
declare(strict_types=1);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
require_once __DIR__.'/lib/consulta-aprobadas.php';
svSolicitudRequireAuthentication();
if(!svSolicitudEstaAutenticado()||!svConsultaAprobadasPermisos(svSolicitudUsuario())['sobreimpresion']){http_response_code(403);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
$tipo=$_GET['tipo']??'';
$manifest=json_decode(file_get_contents(__DIR__.'/lib/fondos.json'),true,512,JSON_THROW_ON_ERROR);
if(!is_string($tipo)||!isset($manifest[$tipo])){http_response_code(404);exit;}
[$id,$size,$hash]=$manifest[$tipo];
try{
    $cfg=svConfig();
    if(strcasecmp($cfg['siteId'],'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10')!==0)throw new RuntimeException('SITE');
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $bytes=svHistBytes($token,'b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BDXY4RKYQLtRYANEO3r0ysO',$id,$size);
    if(strlen($bytes)!==$size||!hash_equals($hash,hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('HASH');
    header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="'.$tipo.'_FONDO_QA.pdf"');header('Content-Length: '.strlen($bytes));echo $bytes;
}catch(Throwable $e){http_response_code(502);echo 'Fondo no disponible o no verificado.';}
