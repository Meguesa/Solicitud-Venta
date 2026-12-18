<?php
declare(strict_types=1);
require_once __DIR__.'/../../api/solicitud-venta/cierre-operativo.php';
function check(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException('FAIL CIERRE: '.$msg);echo "PASS CIERRE | $msg\n";}
function rejects(callable $fn,string $code):bool {try{$fn();}catch(DomainException $e){return $e->getMessage()===$code;}return false;}
$folio='SV-2026-000084';
$f=['Title'=>$folio,'Solicitud_Grupo'=>$folio,'field_1'=>'APROBADA','VoBo_Estatus'=>'APROBADO','Cobranza_Estatus'=>'APROBADO','Cobranza_Fecha'=>'2026-12-18T15:00:00Z','Componente_Numero'=>1,'Componente_Total'=>2,'Es_Principal'=>true,'Vendedor_Correo'=>'vendedor@example.invalid','Vendedor_Nombre'=>'Vendedor de prueba','field_8'=>'CLIENTE QA','field_2'=>'2026-12-18','Tipo_Componente'=>'SERVICIO','field_47'=>'PREVISION','field_49'=>'CHURUBUSCO','Monto_Componente'=>10000];
$items=['73'=>['id'=>'73','eTag'=>'rev-1','fields'=>$f],'74'=>['id'=>'74','eTag'=>'rev-2','fields'=>array_replace($f,['Title'=>$folio.'-02','Componente_Numero'=>2,'Es_Principal'=>false,'Monto_Componente'=>20000])]];
$orig=$items;$schema=false;$patches=0;$conflict=false;$reads=0;
$cfg=['siteId'=>'site-fixture','listId'=>'list-fixture'];
function svCurlJson(string $url,string $method,array $headers,?string $body=null):array {
    global $items,$schema,$patches,$conflict,$reads;
    $p=parse_url($url,PHP_URL_PATH);
    if(str_ends_with($p,'/columns')){
        if($method==='GET')return ['value'=>$schema?[['name'=>SV_CIERRE_COLUMNA,'text'=>['allowMultipleLines'=>true,'appendChangesToExistingText'=>false,'textType'=>'plain'],'readOnly'=>false]]:[]];
        if($method==='POST'){$col=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);if($col['name']!==SV_CIERRE_COLUMNA||$schema)throw new RuntimeException('Unexpected schema change');$schema=true;return $col;}
    }
    if(str_ends_with($p,'/items')&&$method==='GET')return ['value'=>array_values($items)];
    if(preg_match('~/items/(73|74)(/fields)?$~',$p,$m)){
        $id=$m[1];
        if($method==='GET'){$reads++;return $items[$id];}
        if($method==='PATCH'){
            if($conflict||!in_array('If-Match: '.$items[$id]['eTag'],$headers,true))throw new RuntimeException('HTTP 412');
            $payload=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
            if($id!=='73'||array_keys($payload)!==[SV_CIERRE_COLUMNA])throw new RuntimeException('Unexpected field/row change');
            $items[$id]['fields']=array_replace($items[$id]['fields'],$payload);
            $items[$id]['eTag']='rev-patch-'.(++$patches);return $items[$id]['fields'];
        }
    }
    throw new RuntimeException('Unexpected fake Graph action '.$method.' '.$p);
}
$groups=fn()=>svCierreListarGrupos('token',$cfg);
$user=fn($email)=>['email'=>$email];
$ctx=fn($roles,$resolved=true)=>['resolved'=>$resolved,'roles'=>$roles];
$owner=$user('vendedor@example.invalid');$other=$user('otro@example.invalid');$ventas=$user('ventas.us@juanpablo.com.mx');$sistemas=$user('sistemas@juanpablo.com.mx');$gabriel=$user('gabriel.guerra@juanpablo.com.mx');$cobranza=$user('cobranza@example.invalid');$gerencia=$user('gerencia@example.invalid');
$empty=$ctx([]);$sellerRole=$ctx(['VENDEDOR']);$cobRole=$ctx(['COBRANZA']);$gerRole=$ctx(['GERENCIA_COMERCIAL']);
$rows=svConsultaAprobadasValidar($folio,array_values($items));
foreach([
    [$owner,$sellerRole,[true,false,false,true]],[$other,$sellerRole,[false,false,false,false]],
    [$ventas,$empty,[true,true,true,false]],[$cobranza,$cobRole,[true,true,true,false]],
    [$gerencia,$gerRole,[true,false,false,true]],[$sistemas,$empty,[true,false,false,false]],
    [$gabriel,$empty,[true,false,false,false]],[$other,$ctx(['COORDINADOR']),[true,false,false,false]],
    [$other,$ctx(['DIRECCION']),[true,false,false,false]],[$other,$ctx(['ADMINISTRADOR']),[true,false,false,false]],
    [$cobranza,$ctx(['COBRANZA'],false),[false,false,false,false]]
] as [$u,$c,$expected])check(array_values(svCierrePermisos($u,$c,$rows))===$expected,'Permisos '.$u['email'].' '.implode(',',$c['roles']).($c['resolved']?'':' no resuelto'));
check(svCierreEsquema('token',$cfg)==='faltante','Detectar esquema faltante');
check(svCierreEstatusConsulta($folio,array_values($items),'faltante')['label']==='CIERRE NO VERIFICADO','Esquema faltante no simula pendientes');
check(svCierreEstatusConsulta($folio,array_values($items),'incompatible')['label']==='CIERRE NO VERIFICADO','Esquema incompatible no simula pendientes');
check(rejects(fn()=>svCierreCrearColumna('token',$cfg,$ventas),'PERMISO'),'Solo Sistemas/Gabriel activan esquema');
svCierreCrearColumna('token',$cfg,$sistemas);svCierreCrearColumna('token',$cfg,$sistemas);
check(svCierreEsquema('token',$cfg)==='listo','Creación aislada e idempotente');
$display=fn()=>svCierreEstatusConsulta($folio,array_values($GLOBALS['items']),'listo');
check($display()['label']==='APROBADA','Estatus aprobado sin validaciones');
$soloImpreso=$items;
$imp=svCierreAvanzar('impreso',svCierrePermisos($ventas,$empty,$rows),svCierreEstado($folio,array_values($items)),$ventas,'2026-12-18T15:30:00Z');
$soloImpreso['73']['fields'][SV_CIERRE_COLUMNA]=json_encode($imp,JSON_THROW_ON_ERROR);
check(svCierreEstatusConsulta($folio,array_values($soloImpreso),'listo')['label']==='IMPRESA','Estatus impresa sin captura ProcaP');
$confirm=fn($step,$u,$c,$rev)=>svCierreConfirmar('token',$cfg,$folio,$step,$rev,$groups(),$u,$c);
check(count(svCierreBandeja($groups(),$owner,$sellerRole))===1&&svCierreBandeja($groups(),$other,$sellerRole)===[],'Vendedor ve únicamente folios propios');
check(rejects(fn()=>$confirm('impreso',$other,$sellerRole,'rev-1'),'PERMISO')&&$reads===0,'Petición no autorizada no relee ni escribe datos');
check(rejects(fn()=>$confirm('entregado',$owner,$sellerRole,'rev-1'),'ORDEN')&&$patches===0,'No entregar sin impresión y captura');
check($confirm('procap',$cobranza,$cobRole,'rev-1'),'Captura puede preceder impresión');
check($display()['label']==='CAPTURADA EN PROCAP','Estatus captura ProcaP sin impresión');
check(rejects(fn()=>$confirm('impreso',$ventas,$empty,'rev-1'),'CAMBIO')&&$patches===1,'Revisión obsoleta no sobrescribe');
$conflict=true;check(rejects(fn()=>$confirm('impreso',$ventas,$empty,'rev-patch-1'),'CAMBIO')&&$patches===1,'Conflicto SharePoint 412 protegido');$conflict=false;
check($confirm('impreso',$ventas,$empty,'rev-patch-1'),'Ventas US registra impresión');
check($display()['label']==='LISTA PARA ENTREGA','Estatus impresión y ProcaP confirmados, entrega pendiente');
check(!$confirm('impreso',$cobranza,$cobRole,'rev-patch-1')&&$patches===2,'Doble confirmación conserva autor original');
check(rejects(fn()=>$confirm('entregado',$ventas,$empty,'rev-patch-2'),'PERMISO'),'Ventas US no puede entregar por otro vendedor');
check($confirm('entregado',$gerencia,$gerRole,'rev-patch-2'),'Gerencia Comercial confirma entrega');
check($display()['label']==='CERRADA','Estatus cerrado solo tras confirmar las tres validaciones');
$estado=svCierreEstado($folio,array_values($items));
check(count($estado['pasos'])===3&&$estado['pasos']['impreso']['correo']===$ventas['email']&&$estado['pasos']['entregado']['correo']===$gerencia['email'],'Cierre completo con auditoría');
$preserved=$items;unset($preserved['73']['fields'][SV_CIERRE_COLUMNA]);$preserved['73']['eTag']=$orig['73']['eTag'];
check($preserved===$orig,'No cambian importes, VoBo, estado APROBADA ni otro componente');
$items['74']['fields']['field_1']='PENDIENTE COBRANZA';
check(svCierreBandeja($groups(),$ventas,$empty)===[]&&rejects(fn()=>$confirm('impreso',$ventas,$empty,'rev-patch-3'),'NO_APROBADA'),'No cerrar grupos parcialmente aprobados');
$items['74']['fields']['field_1']='APROBADA';
$items['74']['fields']['Cobranza_Fecha']='2026-12-19T15:00:00Z';
check(svCierreBandeja($groups(),$ventas,$empty)[0]['error']===true,'Reaprobación no hereda validaciones anteriores');
check($display()['label']==='REVISAR CIERRE','Reaprobación no aparece como cerrada');
$items['73']['fields'][SV_CIERRE_COLUMNA]='{malformed';
check(rejects(fn()=>svCierreEstado($folio,array_values($items)),'ESTADO'),'Estado corrupto no se sobreescribe');
check($display()['label']==='REVISAR CIERRE','Estado corrupto no aparece como cerrado ni pendiente real');
echo "CIERRE OPERATIVO: TODAS LAS PRUEBAS APROBADAS\n";
