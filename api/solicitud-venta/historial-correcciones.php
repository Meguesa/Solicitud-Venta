<?php
declare(strict_types=1);

/* Historial separado del expediente editable. No contiene credenciales ni
 * identificadores fijos de producción: el sitio es el de svConfig (QA aislado).
 * Una versión por intento de devolución; manifest y confirmación independientes.
 */
function svHistHeaders(string $token): array {
    return ['Authorization: Bearer '.$token,'Accept: application/json'];
}
function svHistDriveUrl(string $drive): string {
    return 'https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive);
}
function svHistPath(string $drive, array $parts): string {
    return svHistDriveUrl($drive).'/root:/'.implode('/',array_map('rawurlencode',$parts)).':';
}
function svHistFolio(string $folio): bool {return preg_match('/^SV-\d{4}-\d{6,}$/D',$folio)===1;}
function svHistRevision(string $revision): bool {return preg_match('/^R-\d{8}T\d{6}Z-[a-f0-9]{32}$/D',$revision)===1;}
function svHistPages(string $url,string $token,int $limit=20): array {
    $rows=[];$pages=0;
    while($url!==''){
        if(++$pages>$limit || !str_starts_with($url,'https://graph.microsoft.com/v1.0/'))
            throw new RuntimeException('HISTORY_PAGINATION');
        $r=svCurlJson($url,'GET',svHistHeaders($token));
        foreach(($r['value']??[]) as $row) if(is_array($row)) $rows[]=$row;
        $url=(string)($r['@odata.nextLink']??'');
    }
    return $rows;
}
function svHistDrives(string $token,array $config): array {
    $r=svHistPages('https://graph.microsoft.com/v1.0/sites/'.rawurlencode($config['siteId']).'/drives?$select=id,name&$top=200',$token);
    $source=[];$archive=[];
    foreach($r as $d){
        $name=strtolower(trim((string)($d['name']??'')));
        $id=trim((string)($d['id']??''));
        if($id==='')continue;
        if(in_array($name,['expedientes_ventas','expedientes ventas'],true))$source[]=$id;
        if($name==='historial_correcciones_ventas')$archive[]=$id;
    }
    if(count($source)!==1||count($archive)!==1||$source[0]===$archive[0])
        throw new RuntimeException('HISTORY_LIBRARY_NOT_CONFIGURED');
    return ['source'=>$source[0],'archive'=>$archive[0]];
}
function svHistGetFolder(string $token,string $drive,array $parts): ?array {
    try{$f=svCurlJson(svHistPath($drive,$parts),'GET',svHistHeaders($token));}
    catch(Throwable $e){if(str_contains($e->getMessage(),'HTTP 404'))return null;throw $e;}
    if(!isset($f['folder'])||empty($f['id'])||($f['name']??'')!==end($parts))
        throw new RuntimeException('HISTORY_FOLDER_INVALID');
    return $f;
}
function svHistCreateFolder(string $token,string $drive,string $name,?string $parentId=null): array {
    $url=svHistDriveUrl($drive).($parentId===null?'/root/children':'/items/'.rawurlencode($parentId).'/children');
    $f=svCurlJson($url,'POST',array_merge(svHistHeaders($token),['Content-Type: application/json']),
        json_encode(['name'=>$name,'folder'=>new stdClass(),'@microsoft.graph.conflictBehavior'=>'fail'],JSON_THROW_ON_ERROR));
    if(empty($f['id'])||!isset($f['folder'])||($f['name']??'')!==$name)
        throw new RuntimeException('HISTORY_CREATE_FOLDER_UNVERIFIED');
    return $f;
}
function svHistEnsureFolio(string $token,string $drive,string $folio): array {
    $f=svHistGetFolder($token,$drive,[$folio]);
    if($f!==null)return $f;
    try{return svHistCreateFolder($token,$drive,$folio);}
    catch(Throwable $e){
        if(!str_contains($e->getMessage(),'HTTP 409'))throw $e;
        $f=svHistGetFolder($token,$drive,[$folio]);if($f===null)throw $e;return $f;
    }
}
function svHistFiles(string $token,string $drive,string $folio): array {
    $rows=svHistPages(svHistPath($drive,[$folio]).'/children?$select=id,name,size,eTag,file&$top=200',$token);
    $files=[];
    foreach($rows as $r){
        if(!is_array($r['file']??null))continue;
        $name=(string)($r['name']??'');
        if(str_ends_with(strtolower($name),'.json') || strtolower((string)($r['file']['mimeType']??''))==='application/json')continue;
        $id=(string)($r['id']??'');$tag=(string)($r['eTag']??'');
        if($id===''||$tag===''||$name===''||!isset($r['size'])||isset($files[$id]))
            throw new RuntimeException('HISTORY_SOURCE_METADATA_INCOMPLETE');
        $files[$id]=['id'=>$id,'name'=>$name,'etag'=>$tag,'size'=>(int)$r['size'],
            'mime'=>(string)($r['file']['mimeType']??'application/octet-stream')];
    }
    ksort($files,SORT_STRING);return $files;
}
/** Transferencia acotada. Redirección Graph: no reenviar Bearer al host temporal. */
function svHistRaw(string $url,array $headers,int $max): array {
    $ch=curl_init($url);if($ch===false)throw new RuntimeException('HISTORY_CURL');
    $bytes='';$tooLarge=false;
    curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RETURNTRANSFER=>false,
        CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_WRITEFUNCTION=>static function($c,string $chunk)use(&$bytes,&$tooLarge,$max):int{
            if(strlen($bytes)+strlen($chunk)>$max){$tooLarge=true;return 0;}
            $bytes.=$chunk;return strlen($chunk);
        }]);
    try{
        $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        $location=(string)curl_getinfo($ch,CURLINFO_REDIRECT_URL);
        if($ok===false||$tooLarge)throw new RuntimeException('HISTORY_DOWNLOAD_FAILED');
        return [$status,$bytes,$location];
    }finally{curl_close($ch);}
}
function svHistBytes(string $token,string $drive,string $id,int $max): string {
    [$status,$bytes,$location]=svHistRaw(svHistDriveUrl($drive).'/items/'.rawurlencode($id).'/content',svHistHeaders($token),$max);
    if($status===302){
        $u=parse_url($location);
        $host=strtolower((string)($u['host']??''));
        if(!is_array($u)||($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])
            ||!(str_ends_with($host,'.sharepoint.com')||str_ends_with($host,'.sharepointonline.com')||str_ends_with($host,'.1drv.com')))
            throw new RuntimeException('HISTORY_REDIRECT_INVALID');
        [$status,$bytes]=svHistRaw($location,[],$max);
    }
    if($status!==200)throw new RuntimeException('HISTORY_CONTENT_HTTP_'.$status);
    return $bytes;
}
/** Los campos de negocio se mantienen por componente, incluyendo ceros y vacíos.
 * Excluye metadatos de sistema, secretos y URLs de sesión.
 */
function svHistBusinessFields(array $f): array {
    $result=[];
    foreach($f as $key=>$value){
        if(!is_string($key)||!(preg_match('/^field_\d+$/D',$key)
            ||preg_match('/^(Cliente_|Titular_|Sustituto_|Finado_|Documento_|Financiamiento_|Vendedor_|Componente_|Tipo_|Propiedad_|Precio_|Monto_|Distribucion_|Promocion_|Firma_)/i',$key)
            ||in_array($key,['Title','Solicitud_Grupo','Es_Principal'],true)))continue;
        if(preg_match('/token|secret|password|clave_acceso|url|link/i',$key))continue;
        if(is_scalar($value)||$value===null)$result[$key]=$value;
    }
    ksort($result,SORT_STRING);return $result;
}
function svHistSnapshotFields(array $grupo,array $labels): array {
    $rows=[];
    foreach($grupo as $item){
        $f=$item['fields']??[];$n=(int)($f['Componente_Numero']??0);
        $id=(string)($item['id']??'');$tag=(string)($item['eTag']??$item['@odata.etag']??'');
        if($n<1||$id===''||$tag===''||isset($rows[$n]))throw new RuntimeException('HISTORY_COMPONENT_INVALID');
        $fields=svHistBusinessFields($f);
        $rows[$n]=['numero'=>$n,'id'=>$id,'etag'=>$tag,'campos'=>$fields,'etiquetas'=>array_intersect_key($labels,$fields)];
    }
    ksort($rows,SORT_NUMERIC);
    if(!$rows||array_keys($rows)!==range(1,count($rows)))throw new RuntimeException('HISTORY_COMPONENT_SEQUENCE');
    $expected=(int)($rows[1]['campos']['Componente_Total']??count($rows));
    if($expected!==count($rows))throw new RuntimeException('HISTORY_COMPONENT_COUNT');
    return array_values($rows);
}
function svHistSaveFile(string $token,string $drive,array $parts,string $parentId,string $bytes,string $mime): array {
    $name=end($parts);
    $r=svCurlJson(svHistPath($drive,$parts).'/content?@microsoft.graph.conflictBehavior=fail','PUT',
        array_merge(svHistHeaders($token),['Content-Type: '.$mime,'If-None-Match: *']),$bytes);
    $id=(string)($r['id']??'');
    if($id===''||($r['name']??'')!==$name||($r['parentReference']['id']??'')!==$parentId
        ||($r['parentReference']['driveId']??'')!==$drive||(int)($r['size']??-1)!==strlen($bytes))
        throw new RuntimeException('HISTORY_UPLOAD_UNVERIFIED');
    $hash=hash('sha256',$bytes);
    if(!hash_equals($hash,hash('sha256',svHistBytes($token,$drive,$id,max(1,strlen($bytes))))))
        throw new RuntimeException('HISTORY_HASH_MISMATCH');
    return ['id'=>$id,'sha256'=>$hash,'size'=>strlen($bytes)];
}
function svHistJson(string $token,string $drive,array $parts,string $parentId,array $value): array {
    return svHistSaveFile($token,$drive,$parts,$parentId,json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),'application/json');
}
function svHistReadJson(string $token,string $drive,array $parts): ?array {
    try{return svCurlJson(svHistPath($drive,$parts).'/content','GET',svHistHeaders($token));}
    catch(Throwable $e){if(str_contains($e->getMessage(),'HTTP 404'))return null;throw $e;}
}
function svHistAssertUnchanged(string $token,array $cfg,array $snapshot): void {
    foreach($snapshot as $row){
        $url='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($cfg['siteId']).'/lists/'.rawurlencode($cfg['listId'])
            .'/items/'.rawurlencode($row['id']).'?$expand=fields';
        $now=svCurlJson($url,'GET',svHistHeaders($token));
        if(($now['eTag']??$now['@odata.etag']??'')!==$row['etag']
            ||svHistBusinessFields($now['fields']??[])!==$row['campos'])
            throw new RuntimeException('HISTORY_SOURCE_CHANGED');
    }
}
/** Se guarda el manifiesto únicamente al terminar y verificar todas las copias. */
function svHistGuardar(string $token,array $cfg,string $folio,string $etapa,string $motivo,string $revisor,string $fecha,array $grupo,array $labels): array {
    if(!svHistFolio($folio)||!in_array($etapa,['comercial','cobranza'],true))throw new RuntimeException('HISTORY_SCOPE_INVALID');
    $snapshot=svHistSnapshotFields($grupo,$labels);
    $drives=svHistDrives($token,$cfg);$src=$drives['source'];$dst=$drives['archive'];
    $files=svHistFiles($token,$src,$folio);
    $max=12*1024*1024;$total=0;
    if(count($files)>50)throw new RuntimeException('HISTORY_TOO_MANY_FILES');
    foreach($files as $f){$total+=$f['size'];if($f['size']<0||$f['size']>$max||$total>64*1024*1024)throw new RuntimeException('HISTORY_FILE_LIMIT');}
    $parent=svHistEnsureFolio($token,$dst,$folio);
    $revision='R-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(16));
    $dir=svHistCreateFolder($token,$dst,$revision,(string)$parent['id']);
    $dirId=(string)$dir['id'];$docs=[];$index=0;
    foreach($files as $f){
        $bytes=svHistBytes($token,$src,$f['id'],max(1,$f['size']));
        if(strlen($bytes)!==$f['size'])throw new RuntimeException('HISTORY_SOURCE_SIZE_CHANGED');
        $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
        if(!in_array($ext,['pdf','jpg','jpeg','png','webp'],true))$ext='bin';
        $archiveName=sprintf('DOC-%03d.%s',++$index,$ext);
        $stored=svHistSaveFile($token,$dst,[$folio,$revision,$archiveName],$dirId,$bytes,'application/octet-stream');
        $docs[]=['numero'=>$index,'nombre'=>$f['name'],'archivo'=>$archiveName,'origenId'=>$f['id'],
            'origenETag'=>$f['etag'],'mime'=>$f['mime']]+$stored;
        unset($bytes);
    }
    svHistAssertUnchanged($token,$cfg,$snapshot);
    if(svHistFiles($token,$src,$folio)!==$files)throw new RuntimeException('HISTORY_DOCUMENTS_CHANGED');
    $manifest=['schema'=>1,'folio'=>$folio,'revision'=>$revision,'etapa'=>$etapa,'motivo'=>$motivo,
        'revisor'=>$revisor,'fecha'=>$fecha,'componentes'=>$snapshot,'documentos'=>$docs,
        'pdfOriginalResguardado'=>count(array_filter($docs,static fn($d)=>str_starts_with(strtoupper($d['nombre']),'SOLICITUD_PRELIMINAR_'))) > 0];
    svHistJson($token,$dst,[$folio,$revision,'MANIFIESTO.json'],$dirId,$manifest);
    return ['drive'=>$dst,'folderId'=>$dirId,'folio'=>$folio,'revision'=>$revision,'snapshot'=>$snapshot];
}
function svHistConfirmar(string $token,array $saved,string $fecha): void {
    svHistJson($token,$saved['drive'],[$saved['folio'],$saved['revision'],'DEVOLUCION_CONFIRMADA.json'],$saved['folderId'],
        ['schema'=>1,'folio'=>$saved['folio'],'revision'=>$saved['revision'],'estatus'=>'CORRECCION','fecha'=>$fecha]);
}
function svHistManifest(string $token,string $drive,string $folio,string $revision): ?array {
    if(!svHistFolio($folio)||!svHistRevision($revision))throw new RuntimeException('HISTORY_SCOPE_INVALID');
    $m=svHistReadJson($token,$drive,[$folio,$revision,'MANIFIESTO.json']);
    if($m===null)return null;
    if(($m['schema']??0)!==1||($m['folio']??'')!==$folio||($m['revision']??'')!==$revision
        ||!is_array($m['componentes']??null)||!is_array($m['documentos']??null))throw new RuntimeException('HISTORY_MANIFEST_INVALID');
    return $m;
}
function svHistListar(string $token,array $cfg,string $folio,array $grupo,array $labels): array {
    $drive=svHistDrives($token,$cfg)['archive'];
    $folder=svHistGetFolder($token,$drive,[$folio]);
    if($folder===null)return [];
    $rows=svHistPages(svHistPath($drive,[$folio]).'/children?$select=id,name,folder&$top=200',$token);
    $result=[];
    foreach($rows as $row){
        $rev=(string)($row['name']??'');
        if(!isset($row['folder'])||!svHistRevision($rev))continue;
        $m=svHistManifest($token,$drive,$folio,$rev);
        if($m===null)continue; // copia parcial, nunca se presenta como respaldo completo
        $c=svHistReadJson($token,$drive,[$folio,$rev,'DEVOLUCION_CONFIRMADA.json']);
        $confirmed=is_array($c)&&($c['folio']??'')===$folio&&($c['revision']??'')===$rev&&($c['estatus']??'')==='CORRECCION';
        $current=[];
        foreach($grupo as $item){
            $f=$item['fields']??[];$n=(int)($f['Componente_Numero']??0);
            if($n>0)$current[$n]=svHistBusinessFields($f);
        }
        $old=[];foreach($m['componentes'] as $rowOld)$old[(int)$rowOld['numero']]=$rowOld;
        $comparison=[];
        $numbers=array_unique(array_merge(array_keys($old),array_keys($current)));sort($numbers,SORT_NUMERIC);
        foreach($numbers as $n){
            $before=$old[$n]['campos']??[];$after=$current[$n]??[];
            $keys=array_unique(array_merge(array_keys($before),array_keys($after)));sort($keys,SORT_STRING);
            $campos=[];
            foreach($keys as $k){
                if(in_array($k,['field_1','Title','Solicitud_Grupo','Componente_Numero','Componente_Total','Es_Principal'],true))continue;
                $hasA=array_key_exists($k,$before);$hasB=array_key_exists($k,$after);
                $a=$hasA?$before[$k]:null;$b=$hasB?$after[$k]:null;
                $campos[]=['campo'=>$k,'etiqueta'=>$old[$n]['etiquetas'][$k]??$labels[$k]??$k,
                    'antes'=>$a,'actual'=>$b,'existeAntes'=>$hasA,'existeActual'=>$hasB,'cambio'=>$hasA!==$hasB||$a!==$b];
            }
            $comparison[]=['numero'=>$n,'campos'=>$campos];
        }
        $docs=[];
        foreach($m['documentos'] as $d)$docs[]=['numero'=>$d['numero'],'nombre'=>$d['nombre'],'size'=>$d['size'],'sha256'=>$d['sha256']];
        $result[]=['revision'=>$rev,'etapa'=>$m['etapa'],'motivo'=>$m['motivo'],'revisor'=>$m['revisor'],'fecha'=>$m['fecha'],
            'confirmada'=>$confirmed,'pdfOriginalResguardado'=>(bool)($m['pdfOriginalResguardado']??false),
            'componentes'=>$comparison,'documentos'=>$docs];
    }
    usort($result,static fn($a,$b)=>strcmp($b['revision'],$a['revision']));return $result;
}
function svHistAbrirDocumento(string $token,array $cfg,string $folio,string $revision,int $numero): array {
    $drive=svHistDrives($token,$cfg)['archive'];$m=svHistManifest($token,$drive,$folio,$revision);
    if($m===null)throw new RuntimeException('HISTORY_NOT_FOUND');
    foreach($m['documentos'] as $d){
        if((int)$d['numero']!==$numero)continue;
        if(!preg_match('/^DOC-\d{3}\.(pdf|jpg|jpeg|png|webp|bin)$/D',(string)$d['archivo'])||$d['size']<0||$d['size']>12*1024*1024)
            throw new RuntimeException('HISTORY_DOCUMENT_INVALID');
        // Resolver por ruta dentro de la revisión, nunca aceptar un driveItem del usuario.
        $item=svCurlJson(svHistPath($drive,[$folio,$revision,$d['archivo']]),'GET',svHistHeaders($token));
        if(($item['id']??'')!==$d['id']||($item['name']??'')!==$d['archivo'])throw new RuntimeException('HISTORY_DOCUMENT_MISMATCH');
        $bytes=svHistBytes($token,$drive,$d['id'],max(1,(int)$d['size']));
        if(strlen($bytes)!==(int)$d['size']||!hash_equals($d['sha256'],hash('sha256',$bytes)))throw new RuntimeException('HISTORY_HASH_MISMATCH');
        return ['nombre'=>$d['nombre'],'bytes'=>$bytes];
    }
    throw new RuntimeException('HISTORY_NOT_FOUND');
}
