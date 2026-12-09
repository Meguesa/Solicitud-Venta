<?php
declare(strict_types=1);
// EXCLUSIVO de la copia temporal local de pruebas. Nunca copiar al paquete de despliegue.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
    http_response_code(403); exit;
}
function svConfig(): array {
    return ['tenantId'=>'tenant-fixture','clientId'=>'client-fixture','clientSecret'=>'fixture-only','siteId'=>'site-fixture','listId'=>'list-fixture'];
}
function svResponderError(int $status, string $code, string $message): void {
    http_response_code($status); echo json_encode(['ok'=>false,'error'=>$code,'message'=>$message]); exit;
}
function svUsuarioAutenticado(string $tenant, string $client): array {
    $actor=$_SERVER['HTTP_X_QA_ACTOR']??'vendedor';
    if ($actor==='sin-sesion') svResponderError(401,'SESSION_REQUIRED','Sin sesión');
    return ['oid'=>'oid-'.$actor,'name'=>'Usuario ficticio '.$actor,'preferred_username'=>$actor.'@example.invalid','tid'=>$tenant,'auth_mode'=>'FIXTURE'];
}
function svUsuarioSesionPortal(string $tenant): array { return svUsuarioAutenticado($tenant,''); }
function svGraphToken(string $a,string $b,string $c): string { return 'graph-fixture'; }
function svIdentificacionClienteValida(array $f): array {
    $num=trim((string)($f['field_5']??''));
    if($num!=='' && trim((string)($f['Cliente_Tipo_ID']??''))==='')return ['ok'=>false,'error'=>'CLIENT_ID_TYPE_REQUIRED'];
    return ['ok'=>$num!==''||trim((string)($f['field_6']??''))!==''||trim((string)($f['field_7']??''))!=='','error'=>'CLIENT_IDENTIFICATION_REQUIRED'];
}
function fixturePath(): string {
    $p=getenv('QA_FIXTURE_JSON');
    if (!is_string($p)||$p==='') throw new RuntimeException('Fixture missing');
    return $p;
}
function fixtureRead(): array { return json_decode(file_get_contents(fixturePath()),true,512,JSON_THROW_ON_ERROR); }
function fixtureWrite(array $s): void {
    $path=fixturePath();$tmp=tempnam(dirname($path),'fixture-');
    if($tmp===false)throw new RuntimeException('No se pudo preparar fixture');
    try{
        if(file_put_contents($tmp,json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX)===false || !rename($tmp,$path))throw new RuntimeException('No se pudo publicar fixture');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function svCurlJson(string $url,string $method,array $headers,?string $body=null): array {
    if (!str_starts_with($url,'https://graph.microsoft.com/v1.0/')) throw new RuntimeException('Red externa prohibida');
    $s=fixtureRead();
    $path=rawurldecode((string)parse_url($url,PHP_URL_PATH));
    $query=rawurldecode((string)parse_url($url,PHP_URL_QUERY));
    $select=static function(array $item) use($query): array {
        if(preg_match('/fields\(\$select=([^)]+)\)/',$query,$m)){
            $item['fields']=array_intersect_key($item['fields'],array_fill_keys(explode(',',$m[1]),true));
        }
        return $item;
    };
    if ($path==='/v1.0/sites/site-fixture/drives' && $method==='GET') return ['value'=>[['id'=>'drive-fixture','name'=>'Expedientes_Ventas']]];
    if ($path==='/v1.0/sites/site-fixture/lists/list-fixture/columns' && $method==='GET') {
        $names=['Title','field_1','field_102','field_103','VoBo_Estatus','VoBo_Por','VoBo_Fecha','VoBo_Motivo_Correccion','Cobranza_Estatus','Cobranza_Por','Cobranza_Fecha','Cobranza_Motivo_Correccion','Documento_ID_Titular','Documento_ID_Sustituto','Documento_Comprobante_Domicilio','Documento_Comprobante_Pago'];
        $names=array_merge($names,array_map(static fn($n)=>'field_'.$n,range(1,104)),['Tipo_Solicitud','Vendedor_Nombre','Vendedor_Correo','Componente_Numero','Componente_Total','Tipo_Componente','Es_Principal','Solicitud_Grupo','Cliente_Tipo_ID','Cliente_Apellido_Paterno','Cliente_Apellido_Materno','Cliente_Nacionalidad','Cliente_Regimen_Matrimonial','Cliente_Escolaridad','Cliente_Telefono','Conyuge_Fecha_Nacimiento','Laboral_Antiguedad_Anterior','Paquete','Monto_Componente','Precio_Base_Componente','Distribucion_Tipo','Promocion_Nombre','Propiedad_Subtipo','Financiamiento_Conformidad','Observaciones_Solicitud','Referencia1_Nombre','Referencia1_Telefono','Referencia1_Celular','Referencia2_Nombre','Referencia2_Telefono','Referencia2_Celular','Banco1_Nombre','Banco1_Tipo_Cuenta','Banco1_Numero_Cuenta','Banco2_Nombre','Banco2_Tipo_Cuenta','Banco2_Numero_Cuenta','Cobranza_Pago_Inicial_Validado','Cobranza_Informacion_Validada','VoBo_Estatus','VoBo_Por','VoBo_Fecha','VoBo_Motivo_Correccion','Cobranza_Estatus','Cobranza_Por','Cobranza_Fecha','Cobranza_Motivo_Correccion']);
        foreach($s['items'] as $item)$names=array_merge($names,array_keys($item['fields']));
        return ['value'=>array_map(static fn($name)=>['name'=>$name,'displayName'=>$name,'readOnly'=>false],array_values(array_unique($names)))];
    }
    if($path==='/v1.0/sites/site-fixture/lists/list-fixture' && $method==='GET')return ['id'=>'list-fixture','name'=>'Solicitudes_Venta_QA','displayName'=>'Solicitudes_Venta_QA'];
    $base='/v1.0/sites/site-fixture/lists/list-fixture/items';
    if($path===$base && $method==='POST'){
        $payload=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
        $ids=array_map('intval',array_keys($s['items']));
        // El contador interno de SharePoint no se reinicia con el folio anual.
        $id=(string)(max(array_merge([72],$ids))+1);
        $item=['id'=>$id,'eTag'=>'"1"','lastModifiedDateTime'=>gmdate('c'),'fields'=>$payload['fields']];
        $s['items'][$id]=$item;fixtureWrite($s);return $item;
    }
    if ($path===$base && $method==='GET') return ['value'=>array_values(array_map($select,$s['items']))];
    if (preg_match('~^'.preg_quote($base,'~').'/([0-9]+)(/fields)?$~',$path,$m)) {
        $id=$m[1]; if (!isset($s['items'][$id])) throw new RuntimeException('HTTP 404');
        if ($method==='GET') return $select($s['items'][$id]);
        if ($method==='DELETE'){unset($s['items'][$id]);fixtureWrite($s);return [];}
        if ($method==='PATCH' && ($m[2]??'')==='/fields') {
            foreach($headers as $header)if(str_starts_with(strtolower($header),'if-match:') && trim(substr($header,9))!==($s['items'][$id]['eTag']??''))throw new RuntimeException('Servicio remoto respondio HTTP 412');
            $patch=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
            $oldTag=(int)trim((string)($s['items'][$id]['eTag']??'"0"'),'"');
            $s['items'][$id]['eTag']='"'.($oldTag+1).'"';
            $s['items'][$id]['lastModifiedDateTime']=gmdate('c');
            $s['items'][$id]['fields']=array_replace($s['items'][$id]['fields'],$patch);
            fixtureWrite($s); return $s['items'][$id]['fields']+['@odata.etag'=>$s['items'][$id]['eTag']];
        }
    }
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+)$~',$path) && $method==='GET') return ['id'=>'folder-fixture'];
    if ($path==='/v1.0/drives/drive-fixture/root/children' && $method==='POST') return ['id'=>'folder-fixture'];
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+):/children$~',$path,$m) && $method==='GET') {
        $files=[]; foreach(($s['files'][$m[1]]??[]) as $name=>$b64) $files[]=['id'=>$m[1].'--'.$name,'name'=>$name,'size'=>strlen(base64_decode($b64)),'file'=>new stdClass()];
        return ['value'=>$files];
    }
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+)/([A-Za-z0-9_.-]+):/content$~',$path,$m)) {
        [$unused,$folio,$name]=$m;
        if ($method==='PUT') { $s['files'][$folio][$name]=base64_encode((string)$body);fixtureWrite($s);return ['id'=>$folio.'--'.$name,'name'=>$name,'webUrl'=>'http://127.0.0.1/fixture']; }
        if ($method==='GET') {
            if (!isset($s['files'][$folio][$name])) throw new RuntimeException('Servicio remoto respondio HTTP 404');
            return json_decode(base64_decode($s['files'][$folio][$name]),true,512,JSON_THROW_ON_ERROR);
        }
    }
    throw new RuntimeException('Graph fixture sin respuesta: '.$method.' '.$path);
}
function qaPdfCurlRaw(string $url,array $headers): array {
    $path=rawurldecode((string)parse_url($url,PHP_URL_PATH));
    if (preg_match('~^/v1\.0/drives/drive-fixture/items/(SV-[0-9]+-[0-9]+)--([A-Za-z0-9_.-]+)/content$~',$path,$m)) {
        $s=fixtureRead();$b64=$s['files'][$m[1]][$m[2]]??null;
        return $b64===null?[404,'']:[200,base64_decode($b64)];
    }
    throw new RuntimeException('Descarga externa prohibida');
}

/** Transporte falso para el endpoint multipart, exclusivamente en el servidor local. */
function svQaLoadConfig(): array {
    return ['solicitud_backend_tenant_id'=>'tenant-fixture','solicitud_backend_client_id'=>'client-fixture','solicitud_backend_client_secret'=>'fixture-only','solicitud_sharepoint_site_id'=>'site-fixture','solicitud_sharepoint_list_id'=>'list-fixture'];
}
function qaArchivosCurlRaw(string $url,string $method,array $headers,?string $body=null): array {
    if ($url==='https://login.microsoftonline.com/tenant-fixture/oauth2/v2.0/token' && $method==='POST') {
        return [200,'{"access_token":"graph-fixture"}'];
    }
    $response=svCurlJson($url,$method,$headers,$body);
    return [$method==='POST'?201:200,json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
}

function qaBorradorCurl(string $url,string $method,array $headers,?string $body=null): array {
    if($url==='https://login.microsoftonline.com/tenant-fixture/oauth2/v2.0/token'&&$method==='POST')return ['access_token'=>'graph-fixture'];
    return svCurlJson($url,$method,$headers,$body);
}
