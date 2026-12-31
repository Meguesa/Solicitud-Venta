<?php
declare(strict_types=1);

// Los archivos de bloqueo son vacíos. El diario y los datos viven en SharePoint.
function d04Lock(string $folio) {
    $slot=hash('sha256',__DIR__.'|'.$folio);
    $h=fopen(sys_get_temp_dir().'/sdv-04d-'.$slot,'c');
    if (!$h || !flock($h,LOCK_EX|LOCK_NB)) return false;
    return $h;
}
function d04Sign(array $payload): string {
    $secret=svConfig()['clientSecret']??'';
    if (!$secret) throw new RuntimeException('Configuración incompleta.');
    return hash_hmac('sha256',"QA04D\n".json_encode($payload,JSON_THROW_ON_ERROR),$secret);
}
function d04Encode(array $payload): string {
    return json_encode(['datos'=>$payload,'firma'=>d04Sign($payload)],JSON_THROW_ON_ERROR);
}
function d04Read(string $t,string $base,array $f,string $folio): array {
    if (empty($f['id']) || empty($f['eTag']) || ($f['size']??0)>8388608) throw new RuntimeException('Control inválido.');
    $raw=p04Graph($t,$base.'/items/'.rawurlencode($f['id']).'/content','GET',null,'','',true);
    $a=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    $p=$a['datos']??[];
    if (($p['folio']??'')!==$folio || !hash_equals(d04Sign($p),$a['firma']??'')) throw new RuntimeException('Control no verificado.');
    return $p;
}
function d04Write(string $t,array $ctx,array $data): void {
    $body=d04Encode($data);
    if (strlen($body)>8388608) throw new RuntimeException('Control demasiado grande.');
    $m=$ctx['journal']??null;
    if (!$m) p04Crear($t,$ctx['dir'],'operacion04.json',$body,'application/json');
    else {
        if (empty($m['eTag'])) throw new RuntimeException('Falta revisión.');
        p04Graph($t,$ctx['base'].'/items/'.rawurlencode($m['id']).'/content','PUT',$body,'application/json',$m['eTag']);
    }
}
function d04Check(array $idx,string $folio): void {
    if (($idx['version']??null)!==1 || ($idx['folio']??null)!==$folio || !is_array($idx['historial']??null))
        throw new UnexpectedValueException('Índice inválido.');
    foreach (['documentos','otros'] as $g) {
        if (!is_array($idx[$g]??null)) throw new UnexpectedValueException('Índice incompleto.');
        foreach ($idx[$g] as $k=>$v) {
            if (!is_array($v) || empty($v['id']) || !is_string($v['nombre']??null) ||
                !is_string($v['sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$v['sha256']) ||
                ($g==='otros' && $k!=='OTRO_'.$v['sha256']) ||
                p04CampoArchivo($v['nombre'])!==($g==='otros'?'OTRO':preg_replace('/_ACTUAL$/','',(string)$k)))
                throw new UnexpectedValueException('Registro inválido.');
        }
    }
}
function d04Verify(string $t,array $ctx,array $idx): void {
    $seen=[];
    foreach (['documentos','otros'] as $g) foreach ($idx[$g] as $v) {
        $f=$ctx['files'][strtoupper($v['nombre'])]??null;
        if (!$f || $f['id']!==$v['id'] || !hash_equals($v['sha256'],p04Hash($t,$ctx,$f)))
            throw new DomainException('No se pudo verificar el respaldo. Contacta a Sistemas.');
        $seen[$f['id']]=true;
    }
    foreach ($ctx['files'] as $name=>$f) {
        if (!isset($f['file']) || isset($seen[$f['id']])) continue;
        $field=p04CampoArchivo($name);
        if ($field && (!preg_match('/_\d{8}_\d{6}_[A-F0-9]+_/',$name) ||
            ($field!=='OTRO' && (isset($idx['documentos'][p04Key($field)]) || count($ctx['legacy'][$field]??[])>1))))
            throw new DomainException('Hay archivos sin verificar. Contacta a Sistemas.');
    }
}
// Seleccionar únicamente un estado firmado que concuerde con el destino físico.
function d04Candidate(array $p,array $files): array {
    $v=$p['despues'][$p['grupo']][$p['clave']];
    $f=$files[strtoupper($v['nombre'])]??null;
    if ($f && $f['id']===$v['id']) {
        $idx=$p['despues'];
        $idx[$p['grupo']][$p['clave']]['etag']=$f['eTag']??'';
        return $idx;
    }
    if (!empty($p['anteriorId']) && ($files[strtoupper($p['anteriorNombre'])]['id']??null)!==$p['anteriorId'])
        throw new DomainException('Sustitución incompleta. Contacta a Sistemas.');
    return $p['antes'];
}
function d04Index(string $t,array $ctx,string $folio,bool $managed,bool $repair): array {
    $m=$ctx['meta']; $j=$ctx['journal']; $idx=null; $raw=null;
    if ($m) {
        if (empty($m['eTag']) || empty($m['id'])) throw new RuntimeException('Falta revisión.');
        $raw=p04Graph($t,$ctx['url'],'GET',null,'','',true);
        if (!is_string($raw) || strlen($raw)!==(int)$m['size']) throw new RuntimeException('Lectura incompleta.');
        try {
            $value=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            if (isset($value['folio']) && $value['folio']!==$folio) throw new DomainException('El índice pertenece a otro folio. Contacta a Sistemas.');
            if (isset($value['version']) && $value['version']!==1) throw new DomainException('Versión de índice incompatible.');
            if (is_array($value)) { d04Check($value,$folio); $idx=$value; }
        } catch (JsonException|UnexpectedValueException $e) { $idx=null; }
    }
    if (!$j) {
        if ($idx!==null) return $idx;
        if (!$managed && !$m) return $ctx['idx'];
        throw new DomainException('Índice sin respaldo verificable. Contacta a Sistemas.');
    }
    $p=d04Read($t,$ctx['base'],$j,$folio);
    if (($p['raiz']??null)!==$ctx['root']['id']) throw new RuntimeException('Expediente distinto.');
    // Una eliminación posterior del documento se gestiona como faltante, sin restaurar el archivo.
    if ($idx!==null && ($idx['operacion04']??null)===$p['id']) {
        $expected=$p['despues'];
        unset($expected[$p['grupo']][$p['clave']]['etag']);
        $actual=$idx;
        unset($actual[$p['grupo']][$p['clave']]['etag']);
        if ($actual!==$expected) throw new DomainException('Índice modificado. Contacta a Sistemas.');
        return $idx;
    }
    if ($idx!==null && !$idx['documentos'] && !$idx['otros'] && !$idx['historial'] && $managed) $idx=null;
    if ($idx!==null && $idx!==$p['antes']) throw new DomainException('Revisión distinta. Contacta a Sistemas.');
    $candidate=d04Candidate($p,$ctx['files']);
    if ($candidate===$idx) return $idx;
    if (!$repair) throw new DomainException('Reabre el borrador para verificar el índice.');
    d04Check($candidate,$folio);
    d04Verify($t,$ctx,$candidate);
    $event=['folio'=>$folio,'operacion'=>$p['id'],'fecha'=>gmdate('c'),'motivo'=>!$m?'ausente':($idx===null?'invalido':'interrumpida'),
        'anterior'=>$raw===null?null:base64_encode($raw),'destino'=>hash('sha256',json_encode($candidate,JSON_THROW_ON_ERROR))];
    $id=gmdate('Ymd_His').'_'.bin2hex(random_bytes(8));
    p04Crear($t,$ctx['dir'],'recuperacion_'.$id.'.json',d04Encode($event),'application/json');
    $body=json_encode($candidate,JSON_THROW_ON_ERROR);
    if (!$m) p04Crear($t,$ctx['dir'],'documentos.json',$body,'application/json');
    else p04Graph($t,$ctx['url'],'PUT',$body,'application/json',$m['eTag']);
    p04Crear($t,$ctx['dir'],'confirmada_'.$id.'.json',d04Encode(['folio'=>$folio,'fecha'=>gmdate('c'),'evento'=>$id]),'application/json');
    return $candidate;
}
function d04Receipt(string $t,array $ctx,array $data): void {
    $m=$ctx['recibo']??null;
    if (!$m) p04Crear($t,$ctx['dir'],'recibo04.json',d04Encode($data),'application/json');
    elseif (!empty($m['eTag'])) p04Graph($t,$ctx['base'].'/items/'.rawurlencode($m['id']).'/content','PUT',d04Encode($data),'application/json',$m['eTag']);
    else throw new RuntimeException('Recibo sin revisión.');
}
