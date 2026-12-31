<?php
declare(strict_types=1);

require_once __DIR__.'/_operaciones04.php';
function p04Clave(string $tipo, string $campo, string $hash): string
{
    if ($tipo === 'OTRO' && $campo === 'OTRO') return 'OTRO_' . $hash;
    if (in_array($tipo, ['ID_TITULAR','ID_SUSTITUTO'], true)
        && in_array($campo, [$tipo.'_FRENTE', $tipo.'_REVERSO'], true)) return $campo;
    if (in_array($tipo, ['COMPROBANTE_DOMICILIO','COMPROBANTE_PAGO'], true)
        && $tipo === $campo) return $tipo.'_ACTUAL';
    throw new InvalidArgumentException('Campo incompatible. Actualiza la página.');
}

function p04Graph(string $token, string $url, string $method='GET', ?string $body=null,
    string $mime='application/json', string $etag='', bool $raw=false): mixed
{
    if (!str_starts_with($url,'https://graph.microsoft.com/v1.0/')) throw new RuntimeException('Ruta Graph invalida.');
    $headers=['Authorization: Bearer '.$token,'Accept: '.($raw?'*/*':'application/json')];
    if ($body!==null) $headers[]='Content-Type: '.$mime;
    if ($etag!=='') $headers[]='If-Match: '.$etag;
    [$status,$data]=p04Raw($url,$method,$headers,$body,30);
    if ($status<200 || $status>=300) throw new RuntimeException('QA04B HTTP '.$status);
    if ($raw) return $data;
    $json=json_decode($data,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($json)) throw new RuntimeException('Respuesta Graph invalida.');
    return $json;
}

function p04Listar(string $token,string $url): array
{
    $items=[];
    do {
        $page=p04Graph($token,$url);
        if (!is_array($page['value']??null)) throw new RuntimeException('Listado incompleto.');
        foreach ($page['value'] as $item) {
            if (empty($item['id']) || empty($item['name'])) throw new RuntimeException('Entrada incompleta.');
            $items[strtoupper($item['name'])]=$item;
        }
        $url=$page['@odata.nextLink']??'';
    } while ($url!=='');
    return $items;
}

function p04Raw(string $url, string $method, array $headers, ?string $body = null, int $timeout = 15): array
{
    $curl = curl_init($url);
    if ($curl === false) throw new RuntimeException('No fue posible inicializar cURL.');
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($response === false) throw new RuntimeException('La solicitud remota fallo: ' . $error);
    return [$status, (string) $response];
}


const P04_CAMPOS=['ID_TITULAR_FRENTE','ID_TITULAR_REVERSO','ID_SUSTITUTO_FRENTE','ID_SUSTITUTO_REVERSO','COMPROBANTE_DOMICILIO','COMPROBANTE_PAGO'];

function p04CampoArchivo(string $name): ?string
{
    $n=strtoupper($name);
    if (!preg_match('/\.(JPG|JPEG|WEBP|PNG|PDF)$/D',$n)) return null;
    if (preg_match('/^(ID_TITULAR|ID_SUSTITUTO)_(?:\d{8}_\d{6}_[A-F0-9]+_\1_)?(FRENTE|REVERSO)\./',$n,$m))
        return $m[1].'_'.$m[2];
    if (preg_match('/^(COMPROBANTE_DOMICILIO|COMPROBANTE_PAGO)_(?:ACTUAL\.|\d{8}_\d{6}_[A-F0-9]+_)/',$n,$m)) return $m[1];
    return str_starts_with($n,'OTRO_')?'OTRO':null;
}

function p04Datos(string $t,string $drive,string $folio,bool $write=false,bool $repair=false): array
{
    if (!preg_match('/^SV-\d{4}-\d{6,}$/D',$folio) || $drive==='' || $t==='')
        throw new RuntimeException('Expediente inválido.');
    $base='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive);
    $path=$base.'/root:/'.rawurlencode($folio);
    $root=p04Graph($t,$path.'?$select=id,folder');
    if (empty($root['id']) || !isset($root['folder'])) throw new RuntimeException('Folio no verificable.');
    $folder=$base.'/items/'.rawurlencode($root['id']);
    $files=p04Listar($t,$folder.'/children?$select=id,name,eTag,size,file,folder,webUrl');
    $control=$files['_CONTROL']??null;
    $legacy=[]; $managed=false;
    foreach ($files as $f) {
        if (!isset($f['file'])) continue;
        $n=strtoupper($f['name']);
        if (preg_match('/^(ID_(TITULAR|SUSTITUTO)_(FRENTE|REVERSO)|COMPROBANTE_(DOMICILIO|PAGO)_ACTUAL|OTRO_[A-F0-9]{64})\./',$n)) $managed=true;
        $campo=p04CampoArchivo($n);
        if ($campo!==null) $legacy[$campo][]=$f;
    }
    if (!$control && $managed) throw new DomainException('Falta el control documental. Solicita revisión a Sistemas.');
    if (!$control && $write) $control=p04Carpeta($t,$folder,'_CONTROL');
    $recibo=null; $journal=null; $dir=null; $meta=null; $url=null;
    $idx=['version'=>1,'folio'=>$folio,'documentos'=>[],'otros'=>[],'historial'=>[]];
    if ($control) {
        if (!isset($control['folder']) || empty($control['id'])) throw new RuntimeException('Control invalido.');
        $dir=$base.'/items/'.rawurlencode($control['id']);
        $entries=p04Listar($t,$dir.'/children?$select=id,name,eTag,size,file');
        $meta=$entries['DOCUMENTOS.JSON']??null;
        $recibo=$entries['RECIBO04.JSON']??null;
        $journal=$entries['OPERACION04.JSON']??null;
        if (!$meta && !$managed && !$journal && $write)
            $meta=p04Crear($t,$dir,'documentos.json',json_encode($idx,JSON_THROW_ON_ERROR),'application/json');
        if ($meta) $url=$base.'/items/'.rawurlencode($meta['id']).'/content';
        $idx=d04Index($t,compact('journal','base','dir','files','root','legacy','idx','meta','url'),$folio,$managed,$repair);
    }
    return compact('recibo','journal','base','root','folder','files','legacy','dir','meta','url','idx');
}

function p04Carpeta(string $t,string $parent,string $name): array
{
    return p04Graph($t,$parent.'/children','POST',json_encode(['name'=>$name,'folder'=>new stdClass(),
        '@microsoft.graph.conflictBehavior'=>'fail'],JSON_THROW_ON_ERROR));
}

function p04Crear(string $t,string $parent,string $name,string $body,string $mime): array
{
    return p04Graph($t,$parent.':/'.rawurlencode($name).':/content?%40microsoft.graph.conflictBehavior=fail','PUT',$body,$mime);
}

function p04Hash(string $t,array $ctx,array $item): string
{
    if (empty($item['id']) || !isset($item['file']) || ($item['size']??0)<1 || $item['size']>12*1024*1024)
        throw new RuntimeException('Archivo no verificable.');
    $content=p04Graph($t,$ctx['base'].'/items/'.rawurlencode($item['id']).'/content','GET',null,'','',true);
    if (strlen($content)!==(int)$item['size']) throw new RuntimeException('Lectura incompleta.');
    return hash('sha256',$content);
}

function p04Key(string $campo): string
{
    return str_starts_with($campo,'COMPROBANTE_')?$campo.'_ACTUAL':$campo;
}

// Un ID vigente ausente nunca se sustituye silenciosamente por una copia histÃ³rica.
function p04Resolver(string $t,array $ctx,string $campo): array
{
    $prev=$ctx['idx']['documentos'][p04Key($campo)]??null;
    $matches=$ctx['legacy'][$campo]??[];
    if (!$prev) {
        if (count($matches)>1) return ['AMBIGUO',null];
        if (!$matches) return ['FALTANTE',null];
        if (!preg_match('/_\d{8}_\d{6}_[a-f0-9]+_/i',$matches[0]['name'])) return ['SIN_INDICE',null];
        return ['DISPONIBLE',$matches[0]];
    }
    $actual=$ctx['files'][strtoupper($prev['nombre'])]??null;
    if (!$actual) {
        foreach ($ctx['files'] as $f) if ($f['id']===$prev['id']) return ['REVISAR',null];
        return ['FALTANTE',null];
    }
    if ($actual['id']!==$prev['id'] || !isset($actual['file'])) return ['EXTERNO',null];
    if (str_ends_with(strtolower($prev['nombre']),'.pdf') || empty($actual['eTag']) || ($prev['etag']??null)!==$actual['eTag']) {
        if (!hash_equals($prev['sha256'],p04Hash($t,$ctx,$actual))) return ['EXTERNO',null];
    }
    return ['DISPONIBLE',$actual];
}

function p04Estado(string $t,array $ctx): array
{
    $docs=[]; $avisos=[];
    foreach (P04_CAMPOS as $campo) {
        [$status]=p04Resolver($t,$ctx,$campo);
        $docs[$campo]=$status==='DISPONIBLE';
        if (!$docs[$campo]) $avisos[$campo]=$status;
    }
    foreach (['ID_TITULAR','ID_SUSTITUTO'] as $tipo)
        $docs[$tipo]=$docs[$tipo.'_FRENTE'] && $docs[$tipo.'_REVERSO'];
    $docs['OTRO']=false;
    foreach ($ctx['legacy']['OTRO']??[] as $f) {
        if (preg_match('/^OTRO_\d{8}_\d{6}_/i',$f['name'])) $docs['OTRO']=true;
    }
    foreach ($ctx['idx']['otros'] as $v) {
        $f=$ctx['files'][strtoupper($v['nombre'])]??null;
        if (!$f || $f['id']!==$v['id']) { $avisos['OTRO']='FALTANTE'; continue; }
        if (str_ends_with(strtolower($v['nombre']),'.pdf') || empty($f['eTag']) || ($v['etag']??null)!==$f['eTag']) {
            if (!hash_equals($v['sha256'],p04Hash($t,$ctx,$f))) { $avisos['OTRO']='REVISAR'; continue; }
        }
        $docs['OTRO']=true;
    }
    return [$docs,$avisos];
}

function p04Restaurar(array $estado,string $t,string $drive,string $folio,bool $strict=false): array
{
    if (!$estado) return $estado;
    try {
        $guard=$strict?d04Lock($folio):null;
        if ($guard===false) svResponderError(409,'QA04_BUSY','Hay una carga en curso. Reintenta en unos segundos.');
        [$docs,$avisos]=p04Estado($t,p04Datos($t,$drive,$folio,false,$strict));
        $old=$estado['expediente']['documentos']??[];
        foreach ($avisos as $campo=>$status) {
            if ($status==='FALTANTE' && empty($old[$campo]) && $campo!=='OTRO') $avisos[$campo]='PENDIENTE';
        }
        $estado['expediente']['documentos']=$docs;
        $estado['expediente']['avisos04']=$avisos;
    } catch (Throwable $e) {
        if ($strict) svResponderError(503,'QA04_UNAVAILABLE','No se pudo verificar SharePoint. Reintenta antes de reabrir.');
        $estado['expediente']['avisos04']=['general'=>'SIN_VERIFICAR'];
    }
    return $estado;
}

function p04Exigir(string $t,string $drive,string $folio,array $fields): void
{
    try { [$docs,$avisos]=p04Estado($t,p04Datos($t,$drive,$folio)); }
    catch (Throwable $e) { svResponderError(503,'QA04_UNAVAILABLE','No se pudo verificar SharePoint. Reintenta.'); }
    $missing=[];
    foreach (P04_CAMPOS as $campo) {
        if (strtoupper(trim((string)($fields['field_47']??'')))==='USO INMEDIATO' && str_starts_with($campo,'ID_SUSTITUTO')) continue;
        if (!$docs[$campo]) $missing[]=$campo;
    }
    if (($avisos['OTRO']??'')==='REVISAR') svResponderError(409,'QA04_REVIEW','Revisa Otros documentos con Sistemas antes de continuar.');
    if ($missing) svResponderError(422,'QA04_REQUIRED','Verifica los documentos obligatorios: '.implode(', ',$missing));
}

function p04Mover(string $t,array $ctx,array $item,string $parent,string $name): array
{
    if (empty($item['eTag']) || empty($item['id']) || $parent==='') throw new RuntimeException('Revision ausente.');
    $r=p04Graph($t,$ctx['base'].'/items/'.rawurlencode($item['id']),'PATCH',
        json_encode(['parentReference'=>['id'=>$parent],'name'=>$name,'@microsoft.graph.conflictBehavior'=>'fail'],JSON_THROW_ON_ERROR),
        'application/json',$item['eTag']);
    if (($r['id']??null)!==$item['id'] || ($r['name']??null)!==$name || ($r['parentReference']['id']??null)!==$parent)
        throw new RuntimeException('Movimiento no confirmado.');
    return $r;
}

function p04Registrar(string $token,string $drive,string $folio,string $tipo,string $campo,
    string $ext,string $mime,string $bytes): array
{
    $op=gmdate('Ymd_His').'_'.bin2hex(random_bytes(8));
    $hash=hash('sha256',$bytes);
    $key=p04Clave($tipo,$campo,$hash);
    $name=$key.'.'.$ext;
    $ctx=p04Datos($token,$drive,$folio,true);
    $idx=$ctx['idx'];
    if (!empty($_POST['operacion04']) && $ctx['recibo']) {
        $last=d04Read($token,$ctx['base'],$ctx['recibo'],$folio);
        if ($last['id']===$_POST['operacion04']) {
            $existing=$ctx['files'][strtoupper($last['nombre'])]??null;
            if ($last['tipo']!==$tipo || $last['campo']!==$campo || $last['sha256']!==$hash ||
                !$existing || $existing['id']!==$last['archivo'] || !hash_equals($hash,p04Hash($token,$ctx,$existing)))
                throw new DomainException('Operación distinta. Reabre el borrador.');
            return [$existing,'RECONCILIADO',$ctx];
        }
    }
    $group=$tipo==='OTRO'?'otros':'documentos';
    $prev=$idx[$group][$key]??null;
    $old=null;
    if ($tipo==='OTRO') {
        $old=$ctx['files'][strtoupper($name)]??null;
        if ($old && $prev && $old['id']!==$prev['id']) throw new DomainException('Otro archivo ocupa el nombre. Revisar.');
        if (!$old && !$prev) foreach ($ctx['legacy']['OTRO']??[] as $candidate) {
            if (!preg_match('/^OTRO_\d{8}_\d{6}_/i',$candidate['name'])) continue;
            if (hash_equals($hash,p04Hash($token,$ctx,$candidate))) return [$candidate,'SIN_CAMBIOS',$ctx];
        }
    } else {
        [$status,$old]=p04Resolver($token,$ctx,$campo);
        if ($status==='SIN_INDICE' && isset($ctx['files'][strtoupper($name)])) {
            $old=$ctx['files'][strtoupper($name)];
            if (!hash_equals($hash,p04Hash($token,$ctx,$old))) throw new DomainException('Carga anterior incompleta. Revisar.');
        } elseif (!in_array($status,['DISPONIBLE','FALTANTE'],true)) {
            if ($status==='EXTERNO') throw new DomainException('Documento modificado fuera del portal. No es posible verificar su integridad. Contacta al departamento de Sistemas para solicitar una revisión.');
            throw new DomainException('Documento ambiguo. Solicita revisión a Sistemas.');
        }
    }
    $item=null;
    $result='GUARDADO';
    if ($old) {
        $sameTag=$prev && !empty($old['eTag']) && ($prev['etag']??null)===$old['eTag'];
        $oldHash=$sameTag && $ext!=='pdf'?$prev['sha256']:p04Hash($token,$ctx,$old);
        if (hash_equals($hash,$oldHash)) {
            if ($sameTag || $old['name']!==$name) return [$old,'SIN_CAMBIOS',$ctx];
            $item=$old;
            $result='RECONCILIADO';
        } elseif ($tipo==='OTRO') throw new DomainException('El contenido de Otros cambio. Revisar.');
    }
    if (!$item) {
        if ($old && !hash_equals($old['id'].'|'.$old['eTag'].'|'.$hash,(string)($_POST['confirmar04']??''))) {
            http_response_code(409);
            echo json_encode(['ok'=>false,'error'=>'QA04_CONFIRM','confirmar04'=>$old['id'].'|'.$old['eTag'].'|'.$hash,
                'message'=>'Se conservara el documento anterior en el historial.']);
            exit;
        }
        $target=$ctx['files'][strtoupper($name)]??null;
        if ($target && (!$old || $target['id']!==$old['id'])) throw new DomainException('El nombre de destino esta ocupado. Revisar.');
        $control=p04Listar($token,$ctx['dir'].'/children?$select=id,name,folder');
        $hist=$control['HISTORIAL']??p04Carpeta($token,$ctx['dir'],'historial');
        if (!isset($hist['folder']) || empty($hist['id'])) throw new RuntimeException('Historial invalido.');
        $parent=$ctx['base'].'/items/'.rawurlencode($hist['id']);
        $stage=p04Crear($token,$parent,'pendiente_'.$op.'.'.$ext,$bytes,$mime);
        if (!hash_equals($hash,p04Hash($token,$ctx,$stage))) throw new RuntimeException('Carga incompleta.');
        $archive=null;
        $archiveName=$old?$op.'_'.$key.'.'.pathinfo($old['name'],PATHINFO_EXTENSION):'';
        if ($old) {
            $idx['historial'][]=['campo'=>$campo,'id'=>$old['id'],'nombre'=>$archiveName,
                'original'=>$old['name'],'sha256'=>$oldHash,'fecha'=>gmdate('c')];
            $result='SUSTITUIDO';
        } elseif ($prev) {
            $idx['historial'][]=['campo'=>$campo,'faltante'=>$prev,'fecha'=>gmdate('c')];
            $result='RECUPERADO';
        }
    }
    $planned=$item??$stage;
    $idx['operacion04']=$op;
    $idx[$group][$key]=['id'=>$planned['id'],'nombre'=>$name,'etag'=>'','sha256'=>$hash,
        'mime'=>$mime,'bytes'=>strlen($bytes),'actualizado'=>gmdate('c')];
    d04Write($token,$ctx,['folio'=>$folio,'raiz'=>$ctx['root']['id'],'id'=>$op,'solicitud'=>$_POST['operacion04']??null,'grupo'=>$group,'clave'=>$key,
        'anteriorId'=>$old['id']??null,'anteriorNombre'=>$old['name']??null,'antes'=>$ctx['idx'],'despues'=>$idx]);
    if (!$item) {
        if ($old) $archive=p04Mover($token,$ctx,$old,$hist['id'],$archiveName);
        try {
            $item=p04Mover($token,$ctx,$stage,$ctx['root']['id'],$name);
        } catch (Throwable $e) {
            // Una respuesta perdida no justifica sobrescribir el destino.
            $current=p04Listar($token,$ctx['folder'].'/children?$select=id,name,eTag,file,size');
            $found=$current[strtoupper($name)]??null;
            if ($found && $found['id']===$stage['id']) $item=$found;
            else {
                if ($archive && !isset($current[strtoupper($old['name'])]))
                    p04Mover($token,$ctx,$archive,$ctx['root']['id'],$old['name']);
                throw $e;
            }
        }
    }
    if (empty($item['id']) || empty($item['eTag']) || ($item['name']??'')!==$name)
        throw new RuntimeException('Archivo sin confirmar.');
    $idx[$group][$key]['etag']=$item['eTag'];
    try {
        p04Graph($token,$ctx['url'],'PUT',json_encode($idx,JSON_THROW_ON_ERROR),'application/json',$ctx['meta']['eTag']);
    } catch (Throwable $failure) {
        // No revertir si el PUT se completo y se perdio la respuesta.
        $saved=json_decode(p04Graph($token,$ctx['url'],'GET',null,'','',true),true,512,JSON_THROW_ON_ERROR);
        if ($saved!==$idx) throw $failure;
    }
    return [$item,$result,$ctx];
}
