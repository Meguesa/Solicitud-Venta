<?php
declare(strict_types=1);
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
svSolicitudRequireAuthentication();
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
require_once __DIR__.'/catalogo.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit;}
$id=$_GET['v']??'';
if(!is_string($id)){http_response_code(404);exit;}
$match=null;
foreach(svAyudaVideos() as $parts)foreach($parts as $part)if($part['id']===$id)$match=$part;
if(!$match){http_response_code(404);exit;}
$size=$match['bytes'];
if(!is_int($size)||$size<=0){http_response_code(404);exit;}
$range=(string)($_SERVER['HTTP_RANGE']??'');$bounds=svAyudaRange($range,$size);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');header('Accept-Ranges: bytes');
if($bounds===null){http_response_code(416);header('Content-Range: bytes */'.$size);exit;}
[$start,$end]=$bounds;$fp=fopen($match['path'],'rb');
if(!$fp||fseek($fp,$match['offset']+$start)!==0){http_response_code(500);exit;}
while(ob_get_level()>0){if(!@ob_end_clean())break;}
@ini_set('zlib.output_compression','0');
header('Content-Type: video/mp4');header('Content-Disposition: inline; filename="'.$id.'.mp4"');
header('Content-Length: '.($end-$start+1));
if($range!==''){http_response_code(206);header("Content-Range: bytes $start-$end/$size");}
if($method==='HEAD'){fclose($fp);exit;}
$left=$end-$start+1;
while($left>0&&!feof($fp)&&!connection_aborted()){
    $chunk=fread($fp,min(262144,$left));if(!is_string($chunk)||$chunk==='')break;
    echo $chunk;$left-=strlen($chunk);flush();
}
fclose($fp);
