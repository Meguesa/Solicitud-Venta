<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/correcciones-seguimiento.php';
function check($x,$label){if(!$x)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
function svNormalizarDestinatarios($a){return array_values(array_filter($a,fn($v)=>filter_var($v,FILTER_VALIDATE_EMAIL)));}
function svNotificacionesConfig(){return ['sender'=>'qa@example.invalid'];}
function svEnviarCorreoGraph($token,$sender,$to,$subject,$html){$GLOBALS['send'][]=[$to,$subject,$html];if(!empty($GLOBALS['fail']))throw new RuntimeException('timeout');}
function svEstadoResultadoEnvio($sent,$message){return $sent?'SIN_CONFIRMACION':'NO_ENVIADO';}
function svGuardarEvidenciaNotificacion($token,$site,$folio,$file,$data){$GLOBALS['audit'][]=[$file,$data];}
$f=['field_1'=>'CORRECCION','VoBo_Estatus'=>'CORRECCION','Cobranza_Estatus'=>'CORRECCION','VoBo_Observaciones'=>'<div>Actualizar comprobante</div>','Vendedor_Correo'=>'seller@example.invalid'];
check(svCorreccionActiva($f),'corrección activa');
check(svCorreccionActiva(array_replace($f,['field_1'=>'BORRADOR'])),'borrador reabierto sigue visible');
check(!svCorreccionActiva(array_replace($f,['field_1'=>'PENDIENTE VOBO'])),'reenvío regresa a bandeja autorizable');
check(!svCorreccionActiva(array_replace($f,['field_1'=>'APROBADA'])),'aprobadas fuera del seguimiento');
check(svCorreccionOrigen($f)==='Cobranza'&&svCorreccionMotivo($f)==='Actualizar comprobante','motivo en columna real');
check(svCorreccionMotivo(array_replace($f,['Cobranza_Motivo_Correccion'=>'Nuevo']))==='Nuevo','columna dedicada prioritaria');
$r=svNotificarCorreccionVendedor('fake',['siteId'=>'fake'],'SV-2026-999999',$f,'cobranza','<img> prueba','2026-12-10T18:00:00Z');
check($r['estado']==='ACEPTADO_POR_GRAPH'&&count($GLOBALS['send'])===1&&$GLOBALS['send'][0][0]===['seller@example.invalid'],'notificación única al vendedor');
check(str_contains($GLOBALS['send'][0][2],'&lt;img&gt;')&&str_contains($GLOBALS['send'][0][2],'Mis solicitudes'),'motivo escapado y liga');
$GLOBALS['fail']=true;
$r=svNotificarCorreccionVendedor('fake',['siteId'=>'fake'],'SV-2026-999999',$f,'cobranza','prueba','2026-12-10T18:00:01Z');
check($r['estado']==='SIN_CONFIRMACION'&&count($GLOBALS['send'])===2,'timeout no se reintenta');
check(count($GLOBALS['audit'])===2&&$GLOBALS['audit'][0][0]==='_NOTIFICACION_CORRECCION_COBRANZA.json','evidencia separada');
$api=file_get_contents(__DIR__.'/../../api/solicitud-venta/vobo.php');
check(strpos($api,'$avisoCorreccion = svNotificarCorreccionVendedor')>strpos($api,'voboActualizarCampos($graphToken'),'aviso después de guardar todos los estados');
