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
[$id,$size,$hash,$pages]=$manifest[$tipo];
$page=filter_var($_GET['pagina']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>count($pages)]]);
if($page===false){http_response_code(404);exit;}
[$offset,$length,$imageHash]=$pages[$page-1];
try{
    $cfg=svConfig();
    if(strcasecmp($cfg['siteId'],'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10')!==0)throw new RuntimeException('SITE');
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $bytes=svHistBytes($token,'b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BDXY4RKYQLtRYANEO3r0ysO',$id,$size);
    if(strlen($bytes)!==$size||!hash_equals($hash,hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('HASH');
    // Los PDF normalizados contienen una única imagen JPEG de página completa.
    // El manifiesto se obtuvo de los archivos exactos verificados por SHA-256.
    if($offset<0||$length<4||$offset+$length>$size)throw new RuntimeException('RANGE');
    $jpeg=substr($bytes,$offset,$length);
    if(strlen($jpeg)!==$length||!str_starts_with($jpeg,"\xff\xd8\xff")||!str_ends_with($jpeg,"\xff\xd9")||!hash_equals($imageHash,hash('sha256',$jpeg)))throw new RuntimeException('IMAGE_HASH');
    header('Content-Type: image/jpeg');header('Content-Disposition: inline; filename="'.$tipo.'_P'.$page.'_QA.jpg"');header('Content-Length: '.$length);echo $jpeg;
}catch(Throwable $e){http_response_code(502);echo 'Fondo no disponible o no verificado.';}
