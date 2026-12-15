<?php
declare(strict_types=1);
require_once __DIR__.'/contratos-procap.php';
require_once __DIR__.'/historial-correcciones.php';

/** Permisos exclusivos de esta bandeja; no otorgan Vo.Bo. ni otros roles. */
function svConsultaAprobadasPermisos(array $usuario,?array $ctx=null): array {
    $email=strtolower(trim((string)($usuario['email']??'')));
    $deny=['consulta'=>false,'documentos'=>false,'sobreimpresion'=>false];
    $all=['consulta'=>true,'documentos'=>true,'sobreimpresion'=>true];
    if($email==='')return $deny;
    if(in_array($email,['sistemas@juanpablo.com.mx','gabriel.guerra@juanpablo.com.mx'],true))return $all;
    $ctx=$ctx??svSolicitudAuthorizationContext();
    if(!empty($ctx['resolved'])){
        $roles=is_array($ctx['roles']??null)?$ctx['roles']:[];
        // Los mismos roles efectivos de Vo.Bo. Comercial/Cobranza más Dirección.
        if(array_intersect(['GERENCIA_COMERCIAL','COORDINADOR','COBRANZA','ADMINISTRADOR','DIRECCION'],$roles))return $all;
    }
    if(hash_equals('ventas.us@juanpablo.com.mx',$email))return ['consulta'=>true,'documentos'=>false,'sobreimpresion'=>true];
    return $deny;
}
function svConsultaAprobadasPermitida(array $usuario,?array $ctx=null): bool {
    return svConsultaAprobadasPermisos($usuario,$ctx)['consulta'];
}
function svConsultaAprobadasFolio(array $f): string {
    $g=strtoupper(trim((string)($f['Solicitud_Grupo']??'')));
    if($g!=='')return svHistFolio($g)?$g:'';
    $t=strtoupper(trim((string)($f['Title']??'')));
    $t=preg_replace('/^(SV-\d{4}-\d{6,})-\d{2,}$/D','$1',$t)??'';
    return svHistFolio($t)?$t:'';
}
/** APROBADA es el estado final canónico; un VoBo explícito incompatible,
 * componente faltante, principal ambiguo o duplicado bloquea la consulta.
 * Coincide con el criterio del expediente final para registros legados.
 */
function svConsultaAprobadasValidar(string $folio,array $grupo): array {
    try{
        $rows=svContratoGrupoAprobado($folio,$grupo);
        if(svContratoTexto($rows[1],'Title')!==$folio)throw new RuntimeException('Principal inválido.');
        foreach($rows as $n=>$f){
            if(isset($f['Es_Principal'])&&filter_var($f['Es_Principal'],FILTER_VALIDATE_BOOLEAN)!==($n===1))
                throw new RuntimeException('Principal ambiguo.');
        }
        return $rows;
    }catch(RuntimeException $e){throw new DomainException('NO_APROBADA');}
}
function svConsultaAprobadasListarGrupos(string $token,array $cfg): array {
    $campos=implode(',',[
        'Title','Solicitud_Grupo','Componente_Numero','Componente_Total','Es_Principal',
        'field_1','VoBo_Estatus','Cobranza_Estatus','Cobranza_Fecha','field_2','field_8','field_9',
        'Vendedor_Nombre','Tipo_Componente','Tipo_Solicitud','field_47','field_48','field_49',
        'Promocion_Nombre',
    ]);
    $url='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($cfg['siteId'])
        .'/lists/'.rawurlencode($cfg['listId']).'/items?$select=id,eTag,lastModifiedDateTime&$expand=fields($select='.$campos.')&$top=200';
    $groups=[];
    foreach(svHistPages($url,$token,50) as $item){
        $folio=svConsultaAprobadasFolio($item['fields']??[]);
        if($folio!=='')$groups[$folio][]=$item;
    }
    return $groups;
}
function svConsultaAprobadasResumen(string $folio,array $rows): array {
    $f=$rows[1];$tipos=[];
    foreach($rows as $r)$tipos[]=svContratoEtiquetaPlantilla(svContratoPlantilla($r));
    if(in_array(svContratoNorm(svContratoTexto($f,'Promocion_Nombre')),['TOTAL SERVICE','TOTAL SERVICE JDJP'],true))$tipos=['Total Service'];
    return ['folio'=>$folio,'cliente'=>trim(svContratoTexto($f,'field_8').' '.svContratoTexto($f,'field_9')),
        'vendedor'=>svContratoTexto($f,'Vendedor_Nombre'),'fecha'=>svContratoTexto($f,'field_2'),
        'tipos'=>implode(' / ',array_unique($tipos))];
}
function svConsultaAprobadasBandeja(array $groups,string $buscar): array {
    $result=[];
    foreach($groups as $folio=>$grupo){
        try{$rows=svConsultaAprobadasValidar($folio,$grupo);}
        catch(DomainException $e){continue;}
        $r=svConsultaAprobadasResumen($folio,$rows);
        $haystack=implode(' ',$r);
        if($buscar!==''&&mb_stripos($haystack,$buscar,0,'UTF-8')===false)continue;
        $result[]=$r;
    }
    usort($result,static fn($a,$b)=>strcmp($b['fecha'],$a['fecha'])?:strcmp($b['folio'],$a['folio']));
    return $result;
}
function svConsultaAprobadasLeerGrupo(string $token,array $cfg,string $folio,array $groups): array {
    if(!isset($groups[$folio]))throw new DomainException('NO_APROBADA');
    $grupo=$groups[$folio];svConsultaAprobadasValidar($folio,$grupo);
    $full=[];$url='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($cfg['siteId']).'/lists/'.rawurlencode($cfg['listId']).'/items/';
    foreach($grupo as $item){
        $id=(string)($item['id']??'');
        if(!preg_match('/^[1-9]\d*$/D',$id))throw new RuntimeException('Identificador inválido.');
        $now=svCurlJson($url.rawurlencode($id).'?$expand=fields','GET',svHistHeaders($token));
        if((string)($now['id']??'')!==$id||svConsultaAprobadasFolio($now['fields']??[])!==$folio)
            throw new DomainException('NO_APROBADA');
        $expected=(string)($item['eTag']??$item['@odata.etag']??'');
        $actual=(string)($now['eTag']??$now['@odata.etag']??'');
        if($expected===''||$actual===''||!hash_equals($expected,$actual))throw new DomainException('CAMBIO');
        $full[]=$now;
    }
    svConsultaAprobadasValidar($folio,$full);
    return $full;
}
function svConsultaAprobadasDrive(string $token,array $cfg): string {
    $matches=[];
    foreach(svHistPages('https://graph.microsoft.com/v1.0/sites/'.rawurlencode($cfg['siteId']).'/drives?$select=id,name&$top=200',$token) as $d){
        if(in_array(strtolower(trim((string)($d['name']??''))),['expedientes_ventas','expedientes ventas'],true)&&!empty($d['id']))$matches[]=(string)$d['id'];
    }
    if(count($matches)!==1)throw new RuntimeException('Biblioteca de expedientes no confirmada.');
    return $matches[0];
}
/** Documentos entregados al expediente final. No exponer JSON internos,
 * tokens, firmas aisladas, carpetas ni contenido activo. */
function svConsultaAprobadasArchivoVisible(array $item): bool {
    $name=(string)($item['name']??'');
    if($name===''||str_starts_with($name,'_')||str_starts_with(strtoupper($name),'FIRMA_')||!is_array($item['file']??null)||empty($item['id']))return false;
    $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    return in_array($ext,['pdf','png','jpg','jpeg','webp'],true);
}
function svConsultaAprobadasArchivos(string $token,string $drive,string $folio): array {
    $files=[];
    try{$rows=svHistPages(svHistPath($drive,[$folio]).'/children?$select=id,name,size,file,eTag&$top=200',$token,10);}
    catch(Throwable $e){if(str_contains($e->getMessage(),'HTTP 404'))return [];throw $e;}
    foreach($rows as $r)if(svConsultaAprobadasArchivoVisible($r))$files[]=$r;
    usort($files,static fn($a,$b)=>strnatcasecmp((string)$a['name'],(string)$b['name']));
    return $files;
}
function svConsultaAprobadasContenido(string $token,string $drive,array $archivo): array {
    $size=(int)($archivo['size']??-1);
    if($size<1||$size>25*1024*1024||!svConsultaAprobadasArchivoVisible($archivo))throw new RuntimeException('Documento no compatible.');
    $bytes=svHistBytes($token,$drive,(string)$archivo['id'],$size);
    if(strlen($bytes)!==$size)throw new RuntimeException('Documento cambió.');
    $ext=strtolower(pathinfo((string)$archivo['name'],PATHINFO_EXTENSION));$mime='';
    if($ext==='pdf'&&str_starts_with($bytes,'%PDF-'))$mime='application/pdf';
    if($ext==='png'&&str_starts_with($bytes,"\x89PNG\r\n\x1a\n"))$mime='image/png';
    if(in_array($ext,['jpg','jpeg'],true)&&str_starts_with($bytes,"\xff\xd8\xff"))$mime='image/jpeg';
    if($ext==='webp'&&str_starts_with($bytes,'RIFF')&&substr($bytes,8,4)==='WEBP')$mime='image/webp';
    if($mime==='')throw new RuntimeException('Contenido del documento no verificado.');
    return ['bytes'=>$bytes,'mime'=>$mime,'name'=>(string)$archivo['name']];
}
function svConsultaAprobadasContratos(string $token,string $drive,string $folio,array $grupo,array $files,bool $prueba=false,bool $incluirVista=false): array {
    $rows=svConsultaAprobadasValidar($folio,$grupo);
    $corrida=null;$aviso='';
    if(svImportesVenta($rows[1])['credito']){
        $candidates=array_values(array_filter($files,static fn($a)=>strcasecmp((string)$a['name'],'CORRIDA_FINANCIERA_'.$folio.'.pdf')===0));
        if(count($candidates)===1){
            try{$corrida=svConsultaAprobadasContenido($token,$drive,$candidates[0])['bytes'];}
            catch(Throwable $e){$aviso='No fue posible leer la corrida autorizada; revisar el PDF y completar solo importes confirmados.';}
        }else $aviso='No se encontró una única corrida financiera autorizada.';
    }
    $grupoContrato=svContratoGrupoConEstado($token,$drive,$folio,$grupo);
    $r=svContratoPrepararCorreo($folio,$grupoContrato,$corrida,$prueba,$incluirVista);
    if($aviso!=='')array_unshift($r['avisos'],$aviso);
    return $r;
}
