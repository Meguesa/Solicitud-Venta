<?php
declare(strict_types=1);
// Diagnóstico temporal autenticado. No acepta folios, IDs ni rutas externas.
// La única escritura es en dos carpetas ficticias de las bibliotecas exactas.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
ini_set('display_errors','0');
const PROBE_UNTIL=__PROBE_UNTIL__;
if(time()>PROBE_UNTIL){http_response_code(410);exit('Diagnóstico temporal concluido.');}
require_once __DIR__.'/autorizacion.php';
svSolicitudRequireAuthentication();
$ctx=svSolicitudAuthorizationContext(true);
if(empty($ctx['resolved'])||!svSolicitudTieneRol('ADMINISTRADOR',$ctx)||session_status()!==PHP_SESSION_ACTIVE){
    http_response_code(403);exit('Acceso exclusivo de administradores.');
}
function probeEsc(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function probeHead():void{
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prueba integral de historial | Solicitud de Venta</title><style>body{margin:0;padding:24px;background:#f5f2ee;color:#30221b;font:16px system-ui}main{max-width:800px;margin:auto;background:#fff;padding:24px;border-radius:14px;border:1px solid #ddd5cb}h1{font-size:24px}p{line-height:1.5}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:11px;border-bottom:1px solid #eee}button{padding:12px 18px;border:0;border-radius:8px;background:#3a1109;color:white;font:inherit;cursor:pointer}.ok{color:#196b40}.bad{color:#985322}</style><main><h1>Prueba integral de historial de correcciones</h1><p>Verifica versiones, documentos originales y comparación utilizando las bibliotecas existentes de Centro de Control Dirección. Solo datos ficticios; no se modifica ninguna solicitud de venta.</p>';
}
$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET'){
    $_SESSION['sv_hist_integral_csrf']=bin2hex(random_bytes(32));
    $csrf=$_SESSION['sv_hist_integral_csrf'];
    probeHead();
    echo '<p>La prueba crea dos carpetas ficticias, guarda y verifica dos revisiones y retira solamente esas carpetas a la papelera. No crea bibliotecas ni envía correos.</p><form method="post"><input type="hidden" name="csrf" value="'.probeEsc($csrf).'"><button type="submit">Ejecutar prueba integral</button></form></main></html>';
    exit;
}
if($method!=='POST'){http_response_code(405);exit;}
$expected=(string)($_SESSION['sv_hist_integral_csrf']??'');
$provided=$_POST['csrf']??'';
if($expected===''||!is_string($provided)||!hash_equals($expected,$provided)){
    http_response_code(403);exit('Sesión de prueba inválida. Abre nuevamente la página.');
}
unset($_SESSION['sv_hist_integral_csrf']);
if((int)($_SESSION['sv_hist_integral_last']??0)>time()-300){http_response_code(429);exit('Ya hay una prueba reciente. Revisa el resultado antes de volver a ejecutarla.');}
$_SESSION['sv_hist_integral_last']=time();
session_write_close();
@set_time_limit(240);
ignore_user_abort(true);

const SVHP_SITE='meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10';
const SVHP_SOURCE='b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BCIt6tmrvqAQ7wewWWE8DSF';
const SVHP_ARCHIVE='b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BAh1GlW7eczRaJC1qqGh1mM';

/*__HELPER__*/

function probeAssert(bool $ok):void {if(!$ok)throw new RuntimeException('ASSERTION_FAILED');}
function probePng(int $red,int $green,int $blue):string {
    $chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0)).
        $chunk('IDAT',gzcompress("\0".chr($red).chr($green).chr($blue))).$chunk('IEND','');
}
function probeCleanup(string $token,string $drive,string $id,string $folio):bool{
    $url=svHistDriveUrl($drive).'/items/'.rawurlencode($id);
    $item=svCurlJson($url.'?$select=id,name,eTag,parentReference,folder','GET',svHistHeaders($token));
    probeAssert(($item['id']??'')===$id&&($item['name']??'')===$folio&&isset($item['folder'])&&
        ($item['parentReference']['driveId']??'')===$drive&&!empty($item['eTag'])&&preg_match('/^SV-9999-\d{20}$/D',$folio)===1);
    svCurlJson($url,'DELETE',array_merge(svHistHeaders($token),['If-Match: '.$item['eTag']]));
    return svHistGetFolder($token,$drive,[$folio])===null;
}

$result=['ok'=>false,'alcance'=>'Graph real: dos bibliotecas existentes y funciones reales de historial. Componentes ficticios en memoria; ninguna fila de Solicitudes_Venta ni correo se modifica.','pruebas'=>[],'limpieza'=>[]];
$stage='Autenticación y bibliotecas exactas';$token='';$created=[];$folio='';
try{
    $cfg=svConfig();probeAssert(strcasecmp($cfg['siteId'],SVHP_SITE)===0);
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $drives=svHistDrives($token,$cfg);
    probeAssert($drives['source']===SVHP_SOURCE&&$drives['archive']===SVHP_ARCHIVE);
    $result['pruebas'][$stage]='APROBADA';

    $stage='Aislamiento de datos ficticios';
    $folio='SV-9999-'.sprintf('%010d%010d',random_int(0,9999999999),random_int(0,9999999999));
    // Nunca usar folios existentes. No consulta ni escribe la lista productiva.
    probeAssert(svHistGetFolder($token,SVHP_SOURCE,[$folio])===null&&svHistGetFolder($token,SVHP_ARCHIVE,[$folio])===null);
    $source=svHistCreateFolder($token,SVHP_SOURCE,$folio);
    $created[]=['drive'=>SVHP_SOURCE,'id'=>(string)$source['id'],'nombre'=>'Expedientes de prueba'];
    $archive=svHistCreateFolder($token,SVHP_ARCHIVE,$folio);
    $created[]=['drive'=>SVHP_ARCHIVE,'id'=>(string)$archive['id'],'nombre'=>'Historial de prueba'];
    $result['pruebas'][$stage]='APROBADA';

    $stage='Documento original y exclusión de secretos de sesión';
    $original=probePng(17,82,149);$corrected=probePng(40,140,68);
    $filename='COMPROBANTE_FICTICIO.png';
    $doc=svHistSaveFile($token,SVHP_SOURCE,[$folio,$filename],$source['id'],$original,'image/png');
    svHistJson($token,SVHP_SOURCE,[$folio,'_FIRMA_REMOTA.json'],$source['id'],['token'=>'VALOR_FICTICIO_EXCLUIDO']);
    $f=svHistFiles($token,SVHP_SOURCE,$folio);
    probeAssert(count($f)===1&&($f[$doc['id']]['name']??'')===$filename);
    $result['pruebas'][$stage]='APROBADA';

    $fields=['Title'=>$folio,'Solicitud_Grupo'=>$folio,'Componente_Numero'=>1,'Componente_Total'=>2,'Es_Principal'=>true,
        'Tipo_Componente'=>'SERVICIO','field_1'=>'PENDIENTE VOBO','field_8'=>'FICTICIO','field_64'=>20000,'field_63'=>100000];
    $other=array_replace($fields,['Title'=>$folio.'-02','Componente_Numero'=>2,'Es_Principal'=>false,'Tipo_Componente'=>'NICHO']);
    $GLOBALS['probeGroup']=[['id'=>'ficticio-1','eTag'=>'ficticio-v1-1','fields'=>$fields],['id'=>'ficticio-2','eTag'=>'ficticio-v1-2','fields'=>$other]];
    $GLOBALS['probeLabels']=['field_64'=>'Enganche','field_63'=>'Precio de lista'];
    $stage='Primera devolución: respaldo exacto antes de confirmar';
    $one=svHistGuardar($token,$cfg,$folio,'comercial','Comprobante ficticio incorrecto','REVISOR FICTICIO',gmdate('Y-m-d\TH:i:s\Z'),$GLOBALS['probeGroup'],$GLOBALS['probeLabels']);
    $pending=svHistListar($token,$cfg,$folio,$GLOBALS['probeGroup'],$GLOBALS['probeLabels']);
    probeAssert(count($pending)===1&&$pending[0]['confirmada']===false&&count($pending[0]['documentos'])===1);
    svHistConfirmar($token,$one,gmdate('Y-m-d\TH:i:s\Z'));
    $result['pruebas'][$stage]='APROBADA';

    $stage='Cambiar únicamente el documento y los campos ficticios';
    $docUrl=svHistDriveUrl(SVHP_SOURCE).'/items/'.rawurlencode($doc['id']);
    $meta=svCurlJson($docUrl.'?$select=id,name,eTag,parentReference','GET',svHistHeaders($token));
    probeAssert(($meta['id']??'')===$doc['id']&&($meta['name']??'')===$filename&&($meta['parentReference']['id']??'')===$source['id']&&!empty($meta['eTag']));
    $updated=svCurlJson($docUrl.'/content','PUT',array_merge(svHistHeaders($token),['Content-Type: image/png','If-Match: '.$meta['eTag']]),$corrected);
    probeAssert(($updated['id']??'')===$doc['id']&&hash_equals(hash('sha256',$corrected),hash('sha256',svHistBytes($token,SVHP_SOURCE,$doc['id'],strlen($corrected)))));
    foreach($GLOBALS['probeGroup'] as &$r){$r['fields']['field_1']='PENDIENTE COBRANZA';$r['fields']['field_64']=30000;$r['eTag'].='-corregido';}unset($r);
    $result['pruebas'][$stage]='APROBADA';

    $stage='Segunda devolución: motivo y versión independientes';
    $two=svHistGuardar($token,$cfg,$folio,'cobranza','Segundo motivo ficticio','COBRANZA FICTICIA',gmdate('Y-m-d\TH:i:s\Z'),$GLOBALS['probeGroup'],$GLOBALS['probeLabels']);
    probeAssert($one['revision']!==$two['revision']);
    svHistConfirmar($token,$two,gmdate('Y-m-d\TH:i:s\Z'));
    $result['pruebas'][$stage]='APROBADA';

    $stage='Comparación y consulta después de aprobación ficticia';
    foreach($GLOBALS['probeGroup'] as &$r){$r['fields']['field_1']='APROBADA';$r['eTag'].='-aprobado';}unset($r);
    $rows=svHistListar($token,$cfg,$folio,$GLOBALS['probeGroup'],$GLOBALS['probeLabels']);
    probeAssert(count($rows)===2);
    $by=[];foreach($rows as $row){probeAssert($row['confirmada']===true&&count($row['documentos'])===1&&count($row['componentes'])===2);$by[$row['revision']]=$row;}
    $r1=$by[$one['revision']];$r2=$by[$two['revision']];
    probeAssert($r1['motivo']==='Comprobante ficticio incorrecto'&&$r1['etapa']==='comercial'&&$r2['motivo']==='Segundo motivo ficticio'&&$r2['etapa']==='cobranza');
    foreach($r1['componentes'] as $component){
        $match=array_values(array_filter($component['campos'],static fn($c)=>$c['campo']==='field_64'));
        probeAssert(count($match)===1&&$match[0]['antes']===20000&&$match[0]['actual']===30000&&$match[0]['cambio']===true);
    }
    $result['pruebas'][$stage]='APROBADA';

    $stage='Recuperación y SHA-256 de ambos documentos originales';
    $a=svHistAbrirDocumento($token,$cfg,$folio,$one['revision'],1);
    $b=svHistAbrirDocumento($token,$cfg,$folio,$two['revision'],1);
    probeAssert($a['nombre']===$filename&&$b['nombre']===$filename&&$a['bytes']===$original&&$b['bytes']===$corrected&&$a['bytes']!==$b['bytes']);
    $result['pruebas'][$stage]='APROBADA';
}catch(Throwable $e){
    $reason=$e->getMessage();
    $result['pruebas'][$stage]='FALLIDA';
    error_log('SV historial integral: etapa fallida '.$stage);
    // No volcar URLs, respuestas de Graph, tokens, datos ni trazas.
    $result['error']=preg_match('/^HISTORY_[A-Z0-9_]+$/D',$reason)?$reason:(preg_match('/HTTP [45][0-9]{2}/',$reason,$m)?$m[0]:'PROBE_ASSERTION_OR_TRANSPORT');
}finally{
    foreach(array_reverse($created) as $f){
        try{$result['limpieza'][$f['nombre']]=probeCleanup($token,$f['drive'],$f['id'],$folio)?'APROBADA':'NO CONFIRMADA';}
        catch(Throwable $e){$result['limpieza'][$f['nombre']]='NO CONFIRMADA';}
    }
    if(count($created)!==2||in_array('NO CONFIRMADA',$result['limpieza'],true))$result['folio_ficticio_para_verificar']=$folio;
    $result['ok']=count($result['pruebas'])===8&&!in_array('FALLIDA',$result['pruebas'],true)&&count($result['limpieza'])===2&&!in_array('NO CONFIRMADA',$result['limpieza'],true);
    probeHead();
    echo '<table><thead><tr><th>Verificación</th><th>Resultado</th></tr></thead><tbody>';
    foreach($result['pruebas'] as $k=>$v)echo '<tr><td>'.probeEsc($k).'</td><td class="'.($v==='APROBADA'?'ok':'bad').'">'.probeEsc($v).'</td></tr>';
    foreach($result['limpieza'] as $k=>$v)echo '<tr><td>Retiro: '.probeEsc($k).'</td><td class="'.($v==='APROBADA'?'ok':'bad').'">'.probeEsc($v).'</td></tr>';
    echo '</tbody></table><p><strong class="'.($result['ok']?'ok':'bad').'">'.($result['ok']?'PRUEBA INTEGRAL APROBADA: 8 verificaciones y 2 retiros confirmados.':'PRUEBA INTEGRAL NO CONFIRMADA.').'</strong></p>';
    if(isset($result['error']))echo '<p>Detalle técnico: '.probeEsc($result['error']).'</p>';
    if(isset($result['folio_ficticio_para_verificar'])&&$folio!=='')echo '<p>Folio ficticio para comprobar el retiro: '.probeEsc($folio).'</p>';
    echo '<p>'.probeEsc($result['alcance']).'</p><p>El resultado valida el almacenamiento real y el código de historial con componentes ficticios. No certifica por sí solo una transición real en la lista ni la vista gerencial en producción.</p></main></html>';
}
