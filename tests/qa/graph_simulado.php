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
    if ($path==='/v1.0/sites/site-fixture/drives' && $method==='GET') return ['value'=>[['id'=>'drive-fixture','name'=>'Expedientes_Ventas'],['id'=>'drive-history','name'=>'Historial_Correcciones_Ventas']]];
    if ($path==='/v1.0/sites/site-fixture/lists/list-fixture/columns' && $method==='GET') {
        $names=['Title','field_1','field_102','field_103','VoBo_Estatus','VoBo_Por','VoBo_Fecha','VoBo_Motivo_Correccion','Cobranza_Estatus','Cobranza_Por','Cobranza_Fecha','Cobranza_Motivo_Correccion','Documento_ID_Titular','Documento_ID_Sustituto','Documento_Comprobante_Domicilio','Documento_Comprobante_Pago'];
        $cols=array_map(static fn($name)=>['name'=>$name,'displayName'=>$name,'readOnly'=>false],$names);
        if(!empty($s['cierreSchema']))$cols[]=['name'=>'Cierre_Operativo','displayName'=>'Cierre_Operativo','readOnly'=>false,'text'=>['allowMultipleLines'=>true,'appendChangesToExistingText'=>false,'textType'=>'plain']];
        return ['value'=>$cols];
    }
    if ($path==='/v1.0/sites/site-fixture/lists/list-fixture/columns' && $method==='POST') {
        $col=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
        if(($col['name']??'')!=='Cierre_Operativo'||empty($col['text']['allowMultipleLines']))throw new RuntimeException('Columna inesperada');
        if(!empty($s['cierreSchema']))throw new RuntimeException('HTTP 409');
        $s['cierreSchema']=true;fixtureWrite($s);return $col;
    }
    if(str_starts_with($path,'/v1.0/drives/drive-history/'))return qaHistGraph($path,$method,$body,$s);
    $base='/v1.0/sites/site-fixture/lists/list-fixture/items';
    if ($path===$base && $method==='GET') return ['value'=>array_values(array_map(static fn($item)=>$select($item+['eTag'=>'fixture-revision-'.$item['id']]),$s['items']))];
    if (preg_match('~^'.preg_quote($base,'~').'/([0-9]+)(/fields)?$~',$path,$m)) {
        $id=$m[1]; if (!isset($s['items'][$id])) throw new RuntimeException('HTTP 404');
        if ($method==='GET') return $select($s['items'][$id]+['eTag'=>'fixture-revision-'.$id]);
        if ($method==='PATCH' && ($m[2]??'')==='/fields') {
            $patch=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
            foreach($headers as $h)if(str_starts_with($h,'If-Match: ')&&substr($h,10)!==($s['items'][$id]['eTag']??'fixture-revision-'.$id))throw new RuntimeException('HTTP 412');
            $s['items'][$id]['eTag']='fixture-revision-'.$id.'-'.bin2hex(random_bytes(4));
            $s['items'][$id]['fields']=array_replace($s['items'][$id]['fields'],$patch);
            fixtureWrite($s); return $s['items'][$id]['fields'];
        }
    }
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+)$~',$path) && $method==='GET') return ['id'=>'folder-fixture'];
    if ($path==='/v1.0/drives/drive-fixture/root/children' && $method==='POST') return ['id'=>'folder-fixture'];
    if (preg_match('~^/v1\.0/drives/drive-fixture/root:/(SV-[0-9]+-[0-9]+):/children$~',$path,$m) && $method==='GET') {
        $files=[]; foreach(($s['files'][$m[1]]??[]) as $name=>$b64) $files[]=['id'=>$m[1].'--'.$name,'name'=>$name,'size'=>strlen(base64_decode($b64)),'eTag'=>hash('sha256',$b64),'file'=>[]];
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


function qaHistGraph(string $path,string $method,?string $body,array $s): array {
    if(!empty($s['historyFail']))throw new RuntimeException('HTTP 503');
    $history=$s['history']??[];
    $prefix='/v1.0/drives/drive-history';
    if($path===$prefix.'/root/children'||preg_match('~^'.preg_quote($prefix,'~').'/items/(.+)/children$~',$path,$match)){
        if($method!=='POST')throw new RuntimeException('Invalid fixture method');
        $value=json_decode((string)$body,true,512,JSON_THROW_ON_ERROR);
        $parent=$match[1]??'root';$name=$value['name'];$key=$parent==='root'?$name:$parent.'/'.$name;
        if(isset($history[$key]))throw new RuntimeException('HTTP 409');
        $history[$key]=['id'=>$key,'name'=>$name,'folder'=>[]];
        $s['history']=$history;fixtureWrite($s);return $history[$key];
    }
    if(preg_match('~^'.preg_quote($prefix,'~').'/root:/(.+):(/content|/children)?$~',$path,$match)){
        $key=$match[1];$suffix=$match[2]??'';
        if($suffix==='/children'&&$method==='GET'){
            if(!isset($history[$key]))throw new RuntimeException('HTTP 404');
            $children=[];foreach($history as $k=>$r)if(dirname($k)===$key)$children[]=$r;
            return ['value'=>$children];
        }
        if($suffix==='/content'&&$method==='PUT'){
            if(isset($history[$key]))throw new RuntimeException('HTTP 409');
            $history[$key]=['id'=>$key,'name'=>basename($key),'size'=>strlen((string)$body),'file'=>[],
                'parentReference'=>['id'=>dirname($key),'driveId'=>'drive-history'],'bytes'=>base64_encode((string)$body)];
            $s['history']=$history;fixtureWrite($s);return $history[$key];
        }
        if(!isset($history[$key]))throw new RuntimeException('HTTP 404');
        if($suffix==='/content'&&$method==='GET')return json_decode(base64_decode($history[$key]['bytes']),true,512,JSON_THROW_ON_ERROR);
        if($suffix===''&&$method==='GET')return $history[$key];
    }
    throw new RuntimeException('Graph history fixture sin respuesta: '.$method.' '.$path);
}
function qaHistBytes(string $token,string $drive,string $id,int $max): string {
    $s=fixtureRead();
    if($drive==='drive-fixture'){
        [$folio,$name]=explode('--',$id,2);$b64=$s['files'][$folio][$name]??null;
    }elseif($drive==='drive-history')$b64=$s['history'][$id]['bytes']??null;
    else throw new RuntimeException('External drive denied');
    if(!is_string($b64))throw new RuntimeException('HTTP 404');
    $bytes=base64_decode($b64,true);if($bytes===false||strlen($bytes)>$max)throw new RuntimeException('Size limit');
    return $bytes;
}

// Transporte documental de la prueba integral. No se realizan llamadas de red.
function qaDocumentosRaw(string $url,string $method,array $headers,?string $body): array {
    // La preparacion de firma busca primero la biblioteca por nombre.
    if ($method==='GET' && explode('?', $url, 2)[0]==='https://graph.microsoft.com/v1.0/sites/site-fixture/drives') {
        return [200,json_encode(svCurlJson($url,$method,$headers,$body),JSON_THROW_ON_ERROR)];
    }
    $base='https://graph.microsoft.com/v1.0/drives/drive-fixture/';
    if (!str_starts_with($url,$base)) throw new RuntimeException('Unidad fuera del escenario');
    $path=rawurldecode(explode('?',substr($url,strlen($base)),2)[0]);
    $json=static fn(array $data,int $status=200)=>[$status,json_encode($data,JSON_THROW_ON_ERROR)];
    $root='folder-fixture';
    if ($method==='GET' && $path==='root:/SV-2026-000001') return $json(['id'=>$root,'folder'=>[]]);

    $s=fixtureRead();
    $items=$s['drive04']??[];
    if (!isset($s['drive04'])) {
        foreach ($s['docs04'] as $name) {
            $id='qa-'.$name;
            $items[$id]=['id'=>$id,'name'=>$name,'parentReference'=>['id'=>$root],
                'file'=>[],'size'=>strlen($name),'eTag'=>'v1'];
            $s['bytes04'][$id]=base64_encode($name);
        }
    }
    if (!preg_match('~^items/([^/:]+)(/children|/content|:/([^/]+):/content)?$~D',$path,$m))
        throw new RuntimeException('Ruta documental desconocida: '.$path);
    $id=$m[1];
    $suffix=$m[2]??'';
    $item=$items[$id]??null;
    if ($id!==$root && !$item) return [404,''];
    if ($method==='GET' && $suffix==='/children') {
        $children=array_filter($items,static fn($f)=>$f['parentReference']['id']===$id);
        return $json(['value'=>array_values($children)]);
    }
    if ($method==='GET' && $suffix==='/content' && isset($s['bytes04'][$id]))
        return [200,base64_decode($s['bytes04'][$id],true)];

    $create=false;
    if ($method==='POST' && $suffix==='/children') {
        $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        if (!isset($data['folder'])) return [400,''];
        $item=['name'=>$data['name'],'folder'=>[],'parentReference'=>['id'=>$id]];
        $create=true;
    } elseif ($method==='PUT' && isset($m[3])) {
        $item=['name'=>$m[3],'file'=>[],'parentReference'=>['id'=>$id]];
        $create=true;
    } elseif ($item && (($method==='PUT' && $suffix==='/content') || ($method==='PATCH' && $suffix===''))) {
        if (!in_array('If-Match: '.$item['eTag'],$headers,true)) return [412,''];
        if ($method==='PATCH') {
            $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            $item['name']=$data['name'];
            $item['parentReference']=$data['parentReference'];
        }
    } else {
        throw new RuntimeException('Operacion documental desconocida: '.$method.' '.$path);
    }
    if ($create) $id='doc-'.bin2hex(random_bytes(8));
    $parent=$item['parentReference']['id'];
    if ($parent!==$root && !isset($items[$parent]['folder'])) return [404,''];
    foreach ($items as $other) {
        if ($other['id']!==$id && $other['parentReference']['id']===$parent &&
            strcasecmp($other['name'],$item['name'])===0) return [409,''];
    }
    if ($method==='PUT') {
        $s['bytes04'][$id]=base64_encode($body);
        $item['size']=strlen($body);
    }
    $item['id']=$id;
    $item['eTag']=bin2hex(random_bytes(8));
    $items[$id]=$item;
    $s['drive04']=$items;
    fixtureWrite($s);
    return $json($item,$create?201:200);
}
