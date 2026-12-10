<?php
declare(strict_types=1);

/** Never replace an existing application with a partial fallback. */
function rcEstadoCompleto(array $documento,array $principal,array $componentes,string $folio,string $itemId,string $usuario,array $archivos): array
{
    $estado=$documento['estado']??null;
    $controles=$estado['controles']??null;
    if(($documento['folio']??'')!==$folio || (string)($documento['itemId']??'')!==$itemId ||
       !hash_equals($usuario,strtolower(trim((string)($documento['usuario']??'')))) ||
       !is_array($estado)||!is_array($controles)||!is_array($estado['componentes']??null)||
       !is_array($estado['expediente']??null)||count($estado['componentes'])!==count($componentes)) {
        throw new RuntimeException('El respaldo completo no coincide con el folio o sus componentes.');
    }
    // SharePoint is authoritative for committed identity and sale amounts.
    foreach(['clienteNombres'=>'field_8','clienteDomicilio'=>'field_15','clienteMunicipio'=>'field_18',
             'formaPago'=>'field_62','precioTotal'=>'field_63','enganche'=>'field_64'] as $id=>$col) {
        $saved=trim((string)($controles[$id]['valor']??''));
        $actual=trim(html_entity_decode(strip_tags((string)($principal[$col]??'')),ENT_QUOTES|ENT_HTML5,'UTF-8'));
        $same=is_numeric($saved)&&is_numeric($actual)&&in_array($id,['precioTotal','enganche'],true)
            ? round((float)$saved*100)===round((float)$actual*100)
            : mb_strtoupper($saved,'UTF-8')===mb_strtoupper($actual,'UTF-8');
        if($actual!==''&&!$same)throw new RuntimeException('El respaldo difiere de los datos guardados ('.$id.').');
    }
    if(strtoupper((string)($principal['field_62']??''))==='CREDITO'){
        foreach(['precioLista'=>'field_76','totalPagar'=>'field_82','montoFinanciar'=>'field_78'] as $id=>$col){
            $a=$principal[$col]??null;$b=$controles[$id]['valor']??null;
            if(!is_numeric($a)||!is_numeric($b)||round((float)$a*100)!==round((float)$b*100))
                throw new RuntimeException('Los importes de la corrida financiera no coinciden.');
        }
        if(($controles['financiamientoIntegrado']['valor']??'')!=='CALCULADO'||
           !in_array('CORRIDA_FINANCIERA_'.$folio.'.pdf',$archivos,true))
            throw new RuntimeException('No se confirmó la corrida financiera original.');
    }
    $estado['componentes']=$componentes;
    $estado['distribucion']=['tipo'=>(string)($principal['Distribucion_Tipo']??'AUTOMATICA')?:'AUTOMATICA',
        'promocionNombre'=>(string)($principal['Promocion_Nombre']??'')];
    // Keep all snapshot flags, including the two sides of each ID. Reconcile
    // documented uploads that may have finished after the last snapshot.
    $docs=is_array($estado['expediente']['documentos']??null)?$estado['expediente']['documentos']:[];
    foreach(['ID_TITULAR','ID_SUSTITUTO','COMPROBANTE_DOMICILIO','COMPROBANTE_PAGO','OTRO'] as $tipo){
        $n=0;
        foreach($archivos as $nombre)if(str_starts_with($nombre,$tipo.'_'))$n++;
        if($n>0)$docs[$tipo]=true;
        if(in_array($tipo,['ID_TITULAR','ID_SUSTITUTO'],true)){
            foreach(['FRENTE','REVERSO'] as $lado){
                foreach($archivos as $nombre)if(str_starts_with($nombre,$tipo.'_')&&str_contains(strtoupper($nombre),$tipo.'_'.$lado))$docs[$tipo.'_'.$lado]=true;
            }
        }
    }
    $estado['expediente']['documentos']=$docs;
    $firmas=is_array($estado['expediente']['firmas']??null)?$estado['expediente']['firmas']:[];
    if(in_array('FIRMA_CLIENTE.png',$archivos,true))$firmas['FIRMA_CLIENTE']=true;
    if(in_array('_AUTORIZACION_VENDEDOR.json',$archivos,true)||in_array('FIRMA_VENDEDOR.png',$archivos,true))$firmas['FIRMA_VENDEDOR']=true;
    $estado['expediente']['firmas']=$firmas;
    return $estado;
}

function rcArchivosOriginales(string $token,string $driveId,string $folio): array
{
    $url='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId).'/root:/'.rawurlencode($folio).':/children?$select=name,file,size&$top=200';
    $nombres=[];
    do {
        $data=svCurlJson($url,'GET',['Authorization: Bearer '.$token,'Accept: application/json']);
        foreach(($data['value']??[]) as $item)if(isset($item['file'])&&(int)($item['size']??0)>0)$nombres[]=(string)($item['name']??'');
        $url=(string)($data['@odata.nextLink']??'');
    } while($url!=='');
    return $nombres;
}

function rcLeerEstadoOriginal(string $token,string $driveId,string $folio): array
{
    $url='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($driveId).'/root:/'.rawurlencode($folio).'/_ESTADO_BORRADOR.json:/content';
    return svCurlJson($url,'GET',['Authorization: Bearer '.$token,'Accept: application/json']);
}
