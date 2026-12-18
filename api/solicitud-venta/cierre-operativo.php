<?php
declare(strict_types=1);
require_once __DIR__ . '/consulta-aprobadas.php';

/** Seguimiento posterior a la aprobación. El registro se guarda únicamente en
 * el principal del grupo; no modifica estatus, importes, contratos ni Vo.Bo. */
const SV_CIERRE_COLUMNA = 'Cierre_Operativo';
const SV_CIERRE_PASOS = ['impreso'=>'Contrato impreso','procap'=>'Capturado en ProcaP','entregado'=>'Contrato entregado'];

function svCierreCorreo(mixed $value): string {
    return is_string($value) ? strtolower(trim($value)) : '';
}
function svCierreRol(array $ctx,string $rol): bool {
    return !empty($ctx['resolved']) && in_array($rol,is_array($ctx['roles']??null)?$ctx['roles']:[],true);
}
function svCierreGlobal(array $user,array $ctx): bool {
    return svConsultaAprobadasPermitida($user,$ctx);
}
function svCierreConfigura(array $user): bool {
    return in_array(svCierreCorreo($user['email']??''),['sistemas@juanpablo.com.mx','gabriel.guerra@juanpablo.com.mx'],true);
}
/** El vendedor es el correo registrado en la solicitud, nunca un parámetro del cliente. */
function svCierrePropietario(array $rows,array $user): bool {
    $email=svCierreCorreo($user['email']??'');
    if($email==='' || !$rows || svCierreCorreo($rows[1]['Vendedor_Correo']??'')!==$email)return false;
    foreach($rows as $f)if(svCierreCorreo($f['Vendedor_Correo']??'')!==$email)return false;
    return true;
}
function svCierrePermisos(array $user,array $ctx,array $rows): array {
    $email=svCierreCorreo($user['email']??'');
    $operador=$email!=='' && ($email==='ventas.us@juanpablo.com.mx'||svCierreRol($ctx,'COBRANZA'));
    $propietario=svCierrePropietario($rows,$user);
    return [
        'ver'=>$email!=='' && (svCierreGlobal($user,$ctx)||$propietario),
        'impreso'=>$operador,'procap'=>$operador,
        'entregado'=>$email!=='' && ($propietario||svCierreRol($ctx,'GERENCIA_COMERCIAL')),
    ];
}
function svCierreBase(array $cfg): string {
    return 'https://graph.microsoft.com/v1.0/sites/'.rawurlencode($cfg['siteId']).'/lists/'.rawurlencode($cfg['listId']);
}
/** Diferenciar ausencia de columna de un fallo de lectura (no simular pendientes). */
function svCierreEsquema(string $token,array $cfg): string {
    $base=svCierreBase($cfg);
    foreach(svHistPages($base.'/columns?$select=name,displayName,text,readOnly&$top=200',$token,20) as $c){
        if(($c['name']??'')!==SV_CIERRE_COLUMNA)continue;
        return is_array($c['text']??null)&&!empty($c['text']['allowMultipleLines'])&&empty($c['text']['appendChangesToExistingText'])
            &&($c['text']['textType']??'plain')==='plain'&&empty($c['readOnly'])?'listo':'incompatible';
    }
    return 'faltante';
}
function svCierreCrearColumna(string $token,array $cfg,array $user): void {
    if(!svCierreConfigura($user))throw new DomainException('PERMISO');
    $schema=svCierreEsquema($token,$cfg);
    if($schema==='listo')return;
    if($schema!=='faltante')throw new DomainException('ESQUEMA');
    $body=['name'=>SV_CIERRE_COLUMNA,'displayName'=>SV_CIERRE_COLUMNA,
        'description'=>'Validaciones operativas del folio aprobado (JSON; modificar solo desde Solicitud de Venta).',
        'text'=>['allowMultipleLines'=>true,'appendChangesToExistingText'=>false,'linesForEditing'=>6,'textType'=>'plain']];
    try{svCurlJson(svCierreBase($cfg).'/columns','POST',array_merge(svHistHeaders($token),['Content-Type: application/json']),json_encode($body,JSON_THROW_ON_ERROR));}
    catch(Throwable $e){if(svCierreEsquema($token,$cfg)!=='listo')throw $e;}
    if(svCierreEsquema($token,$cfg)!=='listo')throw new DomainException('ESQUEMA');
}
function svCierreListarGrupos(string $token,array $cfg): array {
    $campos=implode(',',[
        'Title','Solicitud_Grupo','Componente_Numero','Componente_Total','Es_Principal','field_1',
        'VoBo_Estatus','Cobranza_Estatus','Cobranza_Fecha','field_2','field_8','field_9','Vendedor_Nombre',
        'Vendedor_Correo','Tipo_Componente','Tipo_Solicitud','field_47','field_48','field_49','Promocion_Nombre',SV_CIERRE_COLUMNA
    ]);
    $url=svCierreBase($cfg).'/items?$select=id,eTag,lastModifiedDateTime&$expand=fields($select='.$campos.')&$top=200';
    $groups=[];
    foreach(svHistPages($url,$token,50) as $item){
        $folio=svConsultaAprobadasFolio($item['fields']??[]);
        if($folio!=='')$groups[$folio][]=$item;
    }
    return $groups;
}
function svCierrePrincipal(array $group): array {
    $matches=[];
    foreach($group as $item)if((int)($item['fields']['Componente_Numero']??1)===1)$matches[]=$item;
    if(count($matches)!==1)throw new DomainException('NO_APROBADA');
    return $matches[0];
}
/** Vincular a la aprobación completa, no al eTag que cambia al validar el cierre.
 * Si un expediente se reabre/reaprueba, nunca heredar automáticamente los checks. */
function svCierreHuella(string $folio,array $group): string {
    $piezas=[];
    foreach($group as $item){
        $f=$item['fields'];$num=(int)($f['Componente_Numero']??1);
        $piezas[$num]=[(string)($item['id']??''),(string)($f['Cobranza_Fecha']??''),(string)($f['VoBo_Estatus']??''),(string)($f['Cobranza_Estatus']??''),svCierreCorreo($f['Vendedor_Correo']??'')];
    }
    ksort($piezas,SORT_NUMERIC);
    return hash('sha256',json_encode([$folio,$piezas],JSON_THROW_ON_ERROR));
}
function svCierreEstado(string $folio,array $group): array {
    svConsultaAprobadasValidar($folio,$group);
    $principal=svCierrePrincipal($group);
    $raw=$principal['fields'][SV_CIERRE_COLUMNA]??'';
    $huella=svCierreHuella($folio,$group);
    $vacio=['version'=>1,'aprobacion'=>$huella,'pasos'=>[]];
    if($raw===null||$raw==='')return $vacio;
    if(!is_string($raw)||strlen($raw)>12000)throw new DomainException('ESTADO');
    $data=json_decode($raw,true);
    if(!is_array($data)||($data['version']??null)!==1||($data['aprobacion']??'')!==$huella||!is_array($data['pasos']??null))throw new DomainException('ESTADO');
    foreach($data['pasos'] as $key=>$value){
        if(!isset(SV_CIERRE_PASOS[$key])||!is_array($value)||svCierreCorreo($value['correo']??'')===''||
            !is_string($value['fecha']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$value['fecha']))throw new DomainException('ESTADO');
    }
    if(isset($data['pasos']['entregado'])&&(!isset($data['pasos']['impreso'])||!isset($data['pasos']['procap'])))throw new DomainException('ESTADO');
    return $data;
}
/** Estado de solo lectura para la bandeja aprobada; nunca escribe ni modifica Vo.Bo.
 * No presentar datos ilegibles, antiguos o de un esquema no verificado como pendientes reales. */
function svCierreEstatusConsulta(string $folio,array $group,string $schema): array {
    if($schema!=='listo'){
        $detail=match($schema){
            'faltante'=>'Seguimiento de cierre sin configurar.',
            'incompatible'=>'El almacenamiento del cierre requiere revisión.',
            default=>'No fue posible verificar el seguimiento de cierre.',
        };
        return ['label'=>'CIERRE NO VERIFICADO','detail'=>$detail,'tone'=>'unknown'];
    }
    try{$pasos=svCierreEstado($folio,$group)['pasos'];}
    catch(Throwable $e){return ['label'=>'REVISAR CIERRE','detail'=>'Validaciones no verificables para la aprobación vigente.','tone'=>'unknown'];}
    $impreso=isset($pasos['impreso']);$procap=isset($pasos['procap']);$entregado=isset($pasos['entregado']);
    if($impreso&&$procap&&$entregado)
        return ['label'=>'CERRADA','detail'=>'Impresión, ProcaP y entrega confirmados.','tone'=>'closed'];
    if($impreso&&$procap)
        return ['label'=>'LISTA PARA ENTREGA','detail'=>'Contrato impreso y capturado en ProcaP.','tone'=>'ready'];
    if($impreso)
        return ['label'=>'IMPRESA','detail'=>'Pendiente captura en ProcaP y entrega.','tone'=>'partial'];
    if($procap)
        return ['label'=>'CAPTURADA EN PROCAP','detail'=>'Pendiente impresión y entrega.','tone'=>'partial'];
    return ['label'=>'APROBADA','detail'=>'Pendiente impresión, ProcaP y entrega.','tone'=>'pending'];
}

function svCierreDisponible(string $paso,array $permisos,array $estado): bool {
    if(empty($permisos['ver'])||empty($permisos[$paso])||!isset(SV_CIERRE_PASOS[$paso])||isset($estado['pasos'][$paso]))return false;
    return $paso!=='entregado'||(isset($estado['pasos']['impreso'])&&isset($estado['pasos']['procap']));
}
/** Operación pura: autorización, idempotencia, entrega al final. */
function svCierreAvanzar(string $paso,array $permisos,array $estado,array $user,string $fecha): array {
    if(!isset(SV_CIERRE_PASOS[$paso])||empty($permisos['ver'])||empty($permisos[$paso]))throw new DomainException('PERMISO');
    if(isset($estado['pasos'][$paso]))return $estado;
    if(!svCierreDisponible($paso,$permisos,$estado))throw new DomainException('ORDEN');
    $correo=svCierreCorreo($user['email']??'');
    if($correo==='')throw new DomainException('PERMISO');
    $estado['pasos'][$paso]=['correo'=>$correo,'fecha'=>$fecha];
    return $estado;
}
function svCierreRevision(array $item): string {
    $etag=(string)($item['eTag']??$item['@odata.etag']??'');
    return $etag!==''&&strlen($etag)<500&&!preg_match('/[\r\n]/',$etag)?$etag:'';
}
/** Releer todos los componentes; hacer PATCH condicionado del principal, nunca
 * del listado completo. Si dos personas validan a la vez, una debe reintentar. */
function svCierreConfirmar(string $token,array $cfg,string $folio,string $paso,string $revision,array $groups,array $user,array $ctx): bool {
    if(!svHistFolio($folio)||!isset($groups[$folio]))throw new DomainException('NO_APROBADA');
    $rows=svConsultaAprobadasValidar($folio,$groups[$folio]);
    $inicial=svCierrePermisos($user,$ctx,$rows);
    if(empty($inicial['ver'])||!isset(SV_CIERRE_PASOS[$paso])||empty($inicial[$paso]))throw new DomainException('PERMISO');
    $group=svConsultaAprobadasLeerGrupo($token,$cfg,$folio,$groups);
    $rows=svConsultaAprobadasValidar($folio,$group);
    $perm=svCierrePermisos($user,$ctx,$rows);
    $estado=svCierreEstado($folio,$group);
    $nuevo=svCierreAvanzar($paso,$perm,$estado,$user,gmdate('Y-m-d\TH:i:s\Z'));
    if($nuevo===$estado)return false;
    $principal=svCierrePrincipal($group);$etag=svCierreRevision($principal);$id=(string)($principal['id']??'');
    if($etag===''||$revision===''||!hash_equals($etag,$revision)||!preg_match('/^[1-9]\d*$/D',$id))throw new DomainException('CAMBIO');
    $url=svCierreBase($cfg).'/items/'.rawurlencode($id);
    $payload=[SV_CIERRE_COLUMNA=>json_encode($nuevo,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
    try{svCurlJson($url.'/fields','PATCH',array_merge(svHistHeaders($token),['Content-Type: application/json','If-Match: '.$etag]),json_encode($payload,JSON_THROW_ON_ERROR));}
    catch(Throwable $e){if(str_contains($e->getMessage(),'HTTP 412'))throw new DomainException('CAMBIO');throw $e;}
    $actual=svCurlJson($url.'?$expand=fields','GET',svHistHeaders($token));
    if((string)($actual['id']??'')!==$id)throw new RuntimeException('Confirmación de cierre no verificable.');
    $group=array_map(static fn($item)=>(string)($item['id']??'')===$id?$actual:$item,$group);
    $guardado=svCierreEstado($folio,$group);
    if(($guardado['pasos'][$paso]??null)!==$nuevo['pasos'][$paso])throw new RuntimeException('Confirmación de cierre no verificable.');
    return true;
}
function svCierreBandeja(array $groups,array $user,array $ctx): array {
    $result=[];
    foreach($groups as $folio=>$group){
        try{$rows=svConsultaAprobadasValidar($folio,$group);}catch(DomainException $e){continue;}
        $perm=svCierrePermisos($user,$ctx,$rows);
        if(!$perm['ver'])continue;
        $r=svConsultaAprobadasResumen($folio,$rows);
        $r['componentes']=count($rows);$r['permisos']=$perm;
        $r['revision']=svCierreRevision(svCierrePrincipal($group));$r['error']=false;
        try{$r['estado']=svCierreEstado($folio,$group);}catch(DomainException $e){$r['estado']=['pasos'=>[]];$r['error']=true;}
        $result[]=$r;
    }
    usort($result,static fn($a,$b)=>strcmp($b['fecha'],$a['fecha'])?:strcmp($b['folio'],$a['folio']));
    return $result;
}
