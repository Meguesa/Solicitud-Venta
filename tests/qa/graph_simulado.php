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
function fixtureWrite(array $s): void { file_put_contents(fixturePath(),json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX); }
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
        return ['value'=>array_map(static fn($name)=>['name'=>$name,'displayName'=>$name,'readOnly'=>false],$names)];
    }
    $base='/v1.0/sites/site-fixture/lists/list-fixture/items';
    if ($path===$base && $method==='GET') return ['value'=>array_values(array_map($select,$s['items']))];
    if (preg_match('~^'.preg_quote($base,'~').'/([0-9]+)(/fields)?$~',$path,$m)) {
        $id=$m[1]; if (!isset($s['items'][$id])) throw new RuntimeException('HTTP 404');
        if ($method==='GET') return $select($s['items'][$id]);
        if ($method==='PATCH' && ($m[2]??'')==='/fields') {
            $patch=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
            $s['items'][$id]['fields']=array_replace($s['items'][$id]['fields'],$patch);
            fixtureWrite($s); return $s['items'][$id]['fields'];
        }
    }
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+)$~',$path) && $method==='GET') return ['id'=>'folder-fixture'];
    if ($path==='/v1.0/drives/drive-fixture/root/children' && $method==='POST') return ['id'=>'folder-fixture'];
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+):/children$~',$path,$m) && $method==='GET') {
        $files=[]; foreach(($s['files'][$m[1]]??[]) as $name=>$b64) $files[]=['id'=>$m[1].'--'.$name,'name'=>$name,'size'=>strlen(base64_decode($b64)),'file'=>new stdClass()];
        return ['value'=>$files];
    }
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+)/([A-Za-z0-9_.-]+):$~',$path,$m) && $method==='GET') {
        if(!isset($s['files'][$m[1]][$m[2]])) throw new RuntimeException('HTTP 404');
        return ['id'=>$m[1].'--'.$m[2],'eTag'=>'fixture-etag'];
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


// Transport strictly simulated; no external calls.
function qaRecordMail(string $sender,array $message,array $attachments=[]): void {
    if($sender!=='sender@example.invalid') throw new RuntimeException('Non-fixture sender');
    $recipients=$message['toRecipients']??[];
    if(!$recipients) throw new RuntimeException('Empty recipients');
    foreach($recipients as $r) if(!str_ends_with((string)($r['emailAddress']['address']??''),'@example.invalid')) throw new RuntimeException('Non-fixture recipient');
    if(empty($message['subject'])||empty($message['body']['content'])) throw new RuntimeException('Missing subject/body');
    $s=fixtureRead();
    if(!empty($s['mailFailure'])) throw new RuntimeException('Microsoft Graph respondio HTTP 403: simulated rejection');
    $s['mailSent'][]=['sender'=>$sender,'message'=>$message,'attachments'=>$attachments];
    fixtureWrite($s);
}
function qaFinalGraphRaw(string $url,string $method,string $body,array $okCodes): string {
    $p=rawurldecode((string)parse_url($url,PHP_URL_PATH));
    $s=fixtureRead();$prefix='/v1.0/users/sender@example.invalid/messages';
    if(!str_starts_with($url,'https://graph.microsoft.com/v1.0/users/sender%40example.invalid/messages')) throw new RuntimeException('Unexpected Graph URL');
    if($p===$prefix&&$method==='POST'){
        if(!in_array(201,$okCodes,true))throw new RuntimeException('Invalid expected create response');
        $message=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        $id='draft-'.(count($s['mailDrafts']??[])+1);
        $s['mailDrafts'][$id]=['message'=>$message,'attachments'=>[]];fixtureWrite($s);
        return json_encode(['id'=>$id],JSON_THROW_ON_ERROR);
    }
    if(!preg_match('~^'.preg_quote($prefix,'~').'/([a-z0-9-]+)(/attachments|/send)?$~',$p,$m))throw new RuntimeException('Unexpected mail route');
    $id=$m[1];$suffix=$m[2]??'';
    if(!isset($s['mailDrafts'][$id]))throw new RuntimeException('Missing draft');
    if($method==='POST'&&$suffix==='/attachments'){
        if(!in_array(201,$okCodes,true))throw new RuntimeException('Invalid expected attachment response');
        $a=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        if(empty($a['name'])||!is_string($a['contentBytes']??null)||base64_decode($a['contentBytes'],true)===false)throw new RuntimeException('Invalid attachment');
        $s['mailDrafts'][$id]['attachments'][]=$a;fixtureWrite($s);return '{"id":"attachment-fixture"}';
    }
    if($method==='POST'&&$suffix==='/send'){
        if($body!==''||!in_array(202,$okCodes,true))throw new RuntimeException('Invalid send request');
        $d=$s['mailDrafts'][$id];
        qaRecordMail('sender@example.invalid',$d['message'],$d['attachments']);return '';
    }
    if($method==='DELETE'&&$suffix===''){unset($s['mailDrafts'][$id]);fixtureWrite($s);return '';}
    throw new RuntimeException('Unsupported fake mail action');
}
