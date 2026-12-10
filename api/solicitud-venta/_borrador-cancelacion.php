<?php
declare(strict_types=1);
const SV_BORRADOR_CANCELADO='CANCELADA';
function svBorradorGrupo(array $f): string {
    $g=strtoupper(trim((string)($f['Solicitud_Grupo']??'')));
    if($g!=='')return $g;
    $t=strtoupper(trim((string)($f['Title']??'')));
    return preg_replace('/^(SV-\d{4}-\d{6,})-\d{2,}$/D','$1',$t)??$t;
}
function svBorradorEstado(array $f): string{return strtoupper(trim((string)($f['field_1']??'')));}
function svBorradorPlanCancelar(array $items,string $folio,string $idPrincipal,string $correo): array {
    $rows=[];$esperados=null;
    foreach($items as $item){
        $f=$item['fields']??[];
        if(!is_array($f)||svBorradorGrupo($f)!==$folio)continue;
        $owner=strtolower(trim((string)($f['Vendedor_Correo']??'')));
        if($owner===''||!hash_equals($correo,$owner))throw new DomainException('DRAFT_FORBIDDEN');
        $n=(int)($f['Componente_Numero']??1);$total=(int)($f['Componente_Total']??1);
        $id=(string)($item['id']??'');$rev=trim((string)($item['eTag']??$item['@odata.etag']??''));
        if($n<1||$n>$total||isset($rows[$n])||!preg_match('/^[1-9]\d*$/D',$id)||$rev===''||strlen($rev)>180||str_contains($rev,"\r")||str_contains($rev,"\n")||($esperados!==null&&$esperados!==$total))throw new DomainException('DRAFT_GROUP_INCOMPLETE');
        $esperados=$total;
        if($n===1&&($id!==$idPrincipal||strtoupper(trim((string)($f['Title']??'')))!==$folio||(isset($f['Es_Principal'])&&!filter_var($f['Es_Principal'],FILTER_VALIDATE_BOOLEAN))))throw new DomainException('DRAFT_GROUP_INCOMPLETE');
        $estado=svBorradorEstado($f);
        if(!in_array($estado,['BORRADOR',SV_BORRADOR_CANCELADO],true))throw new DomainException('DRAFT_NOT_EDITABLE');
        $rows[$n]=['id'=>$id,'estado'=>$estado,'revision'=>$rev];
    }
    if(!isset($rows[1])||count($rows)!==$esperados)throw new DomainException('DRAFT_GROUP_INCOMPLETE');
    ksort($rows,SORT_NUMERIC);
    if($rows[1]['estado']!=='CANCELADA')foreach($rows as $r)if($r['estado']!=='BORRADOR')throw new DomainException('DRAFT_GROUP_INCOMPLETE');
    return array_values($rows);
}
function svBorradorLeerGrupoCancelar(string $token,array $config,string $folio): array {
    $base='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($config['siteId']).'/lists/'.rawurlencode($config['listId']).'/items';
    $h=['Authorization: Bearer '.$token,'Accept: application/json','Cache-Control: no-store'];
    $url=$base.'?$select=id,eTag&$expand=fields&$top=200';$ids=[];$pages=0;
    while($url!==''){
        if(++$pages>100)throw new RuntimeException('Limite de consulta.');
        $data=svCurlJson($url,'GET',$h);
        foreach(($data['value']??[]) as $item)if(svBorradorGrupo($item['fields']??[])===$folio)$ids[]=(string)$item['id'];
        $url=trim((string)($data['@odata.nextLink']??''));
    }
    $items=[];
    foreach(array_unique($ids) as $id)$items[]=svCurlJson($base.'/'.rawurlencode($id).'?$expand=fields','GET',$h);
    return $items;
}
function svBorradorCancelarGrupo(string $token,array $config,array $plan): int {
    $base='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($config['siteId']).'/lists/'.rawurlencode($config['listId']).'/items';
    foreach($plan as $r){
        if($r['estado']===SV_BORRADOR_CANCELADO)continue;
        svCurlJson($base.'/'.rawurlencode($r['id']).'/fields','PATCH',[
            'Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json','If-Match: '.$r['revision']
        ],json_encode(['field_1'=>SV_BORRADOR_CANCELADO],JSON_THROW_ON_ERROR));
    }
    return count($plan);
}
