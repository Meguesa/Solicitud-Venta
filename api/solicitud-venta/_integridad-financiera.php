<?php
declare(strict_types=1);
// 002B-2D. Revisión asistida, sin certificar el contenido del PDF.
if (!defined('SV_COMPARAR')) { http_response_code(404); exit; }

function qaMapa(): array {
    return [
        63=>['precioTotal','Precio total','Total'],64=>['enganche','Enganche','Enganche'],
        66=>['mensualidades','Plazo','Meses'],67=>['importeMensual','Mensualidad','ImporteMensual'],
        68=>['diaPago','Día de pago','DiaPago'],70=>['precioTotal','Precio total (copia)','Total'],
        71=>['enganche','Enganche (copia)','Enganche'],73=>['mensualidades','Plazo (copia)','Meses'],
        74=>['importeMensual','Mensualidad (copia)','ImporteMensual'],
        75=>['fechaPrimerVencimiento','Primer pago','Fecha'],76=>['precioLista','Precio de lista','PrecioLista'],
        77=>['bonificacion','Bonificación','Bonificacion'],78=>['montoFinanciar','Monto financiado','MontoFinanciar'],
        79=>['interesFinanciamiento','Tasa anual (%)','Tasa'],80=>['periodoPagos','Periodo','PeriodoPagos'],
        81=>['pagosAnuales','Anualidades','PagosAnuales'],82=>['totalPagar','Total sin enganche','TotalPagar']
    ];
}
function qaNormal(int $id, $v): ?string {
    if (!is_scalar($v) || is_bool($v)) return null;
    $s = trim((string)$v);
    if ($id === 80) return $s === '' ? null : strtoupper($s);
    if ($id === 75) {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T[0-9:.+Z-]+)?$/D',$s,$m)
            || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return null;
        return substr($s,0,10);
    }
    if (!is_numeric($s) || !is_finite((float)$s)) return null;
    if (in_array($id,[66,68,73,81],true)) {
        return (float)$s === floor((float)$s) ? (string)(int)$s : null;
    }
    return number_format((float)$s,2,'.','');
}
function qaActiva(array $f): bool {
    if (strtoupper(trim((string)($f['field_62']??''))) === 'CONTADO') return false;
    foreach ([66,67,73,74,79] as $id)
        if ((float)($f['field_'.$id]??0)>0) return true;
    return !empty($f['field_75']);
}
function qaIncierto(): array {
    return ['estado'=>'INDETERMINADO','diferencias'=>[]];
}
function qaComparar(array $f, array $estado): array {
    $pendiente=isset($estado['revision2D']);
    $c=$estado['controles']??null;
    if (!is_array($c)) return qaIncierto();
    $valor=static fn($k)=>$c[$k]['valor']??null;
    $marca=$valor('financiamientoIntegrado');
    $tipo=strtoupper(trim((string)($f['field_62']??'')));
    $local=strtoupper(trim((string)$valor('formaPago')));
    $activa=qaActiva($f);
    if (!$activa && $tipo==='CONTADO' && $local==='CONTADO' && $marca!=='CALCULADO')
        return ['estado'=>'NO_APLICA','diferencias'=>[]];
    if (!$activa && $marca!=='CALCULADO' &&
        ($local!=='CREDITO' || ((float)$valor('mensualidades')<=0 && (float)$valor('importeMensual')<=0)))
        return ['estado'=>'NO_APLICA','diferencias'=>[]];
    $dif=[];
    $agregar=static function($nombre,$json,$lista) use (&$dif) {
        $dif[]=['campo'=>$nombre,'borrador'=>$json,'lista'=>$lista];
    };
    if ($tipo!==$local || $tipo!=='CREDITO') $agregar('Forma de pago',$local,$tipo);
    if ($marca!=='CALCULADO' || !$activa)
        $agregar('Corrida',$marca?:'Sin confirmar',$activa?'Con datos':'Sin datos');
    foreach (qaMapa() as $id=>[$campo,$nombre,$base]) {
        $raw=$f['field_'.$id]??null;
        if (in_array($id,[70,71,73,74],true) && ($raw===null || $raw==='')) continue;
        $sp=qaNormal($id,$raw);
        $json=qaNormal($id,$valor($campo));
        if ($sp===null || $json!==$sp) {
            $agregar($nombre,$json,$sp);
            continue;
        }
        $clave='financiamiento'.$base.'Base';
        if (isset($c[$clave]) && qaNormal($id,$valor($clave))!==$sp)
            $agregar($nombre.' (base)',qaNormal($id,$valor($clave)),$sp);
    }
    if ($pendiente && !$dif) $agregar('Revisión','Pendiente','Recalcular');
    return ['estado'=>$dif?'INCONSISTENTE':'COINCIDE','diferencias'=>$dif];
}
function qaBloqueado(array $r): bool {
    return !in_array($r['estado']??'',['COINCIDE','NO_APLICA'],true);
}
function qaDenegar(): void {
    svResponderError(409,'FINANCE_INTEGRITY_PENDING',
        'No se pudo confirmar la integridad financiera. Reabre el borrador desde Mis solicitudes para verificarlo.');
}
function qaDocumento(array $doc,string $folio,string $id,string $email): bool {
    return ($doc['folio']??'')===$folio && (string)($doc['itemId']??'')===$id
        && $email!=='' && strtolower(trim((string)($doc['usuario']??'')))===strtolower(trim($email))
        && is_array($doc['estado']['controles']??null);
}
function qaVerificarAntes(string $token,string $site,array $f,string $folio,string $id,string $email,string $drive=''): void {
    if (!qaActiva($f)) return;
    try {
        $doc=qaLeer($token,$drive?:qaDrive($token,$site),$folio);
        if (!qaDocumento($doc,$folio,$id,$email) || qaBloqueado(qaComparar($f,$doc['estado']))) qaDenegar();
    } catch (Throwable $e) { qaDenegar(); }
}
// Permite completar el JSON tras actualizar el principal. El permiso no sustituye
// la comprobación de titular, estado, folio y coincidencia de valores entrantes.
function qaPase(string $secret,string $folio,string $id,string $email,int $vence,array $f=[]): string {
    $values=[];
    foreach (qaMapa() as $k=>$_) $values[]=qaNormal($k,$f['field_'.$k]??null);
    return hash_hmac('sha256',json_encode(['sdv-02b',$folio,$id,strtolower(trim($email)),$vence,$values]),$secret);
}
function qaPaseValido($p,string $secret,string $folio,string $id,string $email,array $f=[]): bool {
    if (!is_array($p) || !is_int($p['vence']??null) || $p['vence']<time() ||
        !is_string($p['firma']??null)) return false;
    return hash_equals(qaPase($secret,$folio,$id,$email,$p['vence'],$f),$p['firma']);
}
function qaDrive(string $token, string $siteId): string
{
    $url = 'https://graph.microsoft.com/v1.0/sites/' . rawurlencode($siteId) . '/drives?$select=id,name';
    $drives = svCurlJson($url, 'GET', [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ]);

    foreach (($drives['value'] ?? []) as $drive) {
        if (!is_array($drive)) continue;
        $nombre = strtolower(trim((string) ($drive['name'] ?? '')));
        if (in_array($nombre, ['expedientes_ventas', 'expedientes ventas'], true)) {
            $id = trim((string) ($drive['id'] ?? ''));
            if ($id !== '') return $id;
        }
    }
    throw new RuntimeException('No se encontro la biblioteca Expedientes_Ventas.');
}

function qaLeer(string $token, string $driveId, string $folio): array
{
    $path = rawurlencode($folio) . '/_ESTADO_BORRADOR.json';
    $url = 'https://graph.microsoft.com/v1.0/drives/' . rawurlencode($driveId)
        . '/root:/' . $path . ':/content';
    return svCurlJson($url, 'GET', [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ]);
}

// 002B-2D: el estado provisional permanece en el documento existente.
function qa2Datos(array $f): array {
    $d=[];
    foreach (qaMapa() as $i=>[$k]) {
        $v=qaNormal($i,$f['field_'.$i]??null);
        if (isset($d[$k]) && $v!==null && $d[$k]!==$v) return [];
        if ($v!==null) $d[$k]=$v;
    }
    if (($f['field_62']??'')!=='CREDITO' || ($f['field_1']??'')!=='BORRADOR'
        || !isset($d['precioTotal'],$d['enganche'],$d['mensualidades'],$d['interesFinanciamiento'],
                  $d['fechaPrimerVencimiento'],$d['pagosAnuales'],$d['importeMensual'],$d['totalPagar'])
        || $d['precioTotal']<=0 || $d['enganche']<0 || $d['enganche']>=$d['precioTotal']
        || $d['mensualidades']<1 || $d['pagosAnuales']<0 || $d['interesFinanciamiento']<0) return [];
    return $d;
}
function qa2Firma(string $secret,string $uso,array $doc,string $extra=''): string {
    return hash_hmac('sha256',json_encode(['2D',$uso,$doc,$extra],JSON_THROW_ON_ERROR),$secret);
}
function qa2Apto(array $f,array $doc): bool {
    $e=$doc['estado']??[];
    return qa2Datos($f)!==[] && !empty($e['controles']) && is_array($e['componentes']??null)
        && ($e['controles']['formaPago']['valor']??'')==='CREDITO'
        && qaComparar($f,$e)['estado']==='INCONSISTENTE';
}
function qa2Validar(string $secret,array $doc,string $folio,string $id,string $email,$firma): void {
    if (!qaDocumento($doc,$folio,$id,$email) || !is_string($firma) ||
        !hash_equals(qa2Firma($secret,'revision',$doc),$firma)) qaDenegar();
}
function qa2Fin(string $k): bool {
    return str_starts_with($k,'financiamiento') || in_array($k,
        array_merge(array_column(qaMapa(),0),['formaPago','saldo','importeAnualidad','fechaPrimerAnualidad',
            'conformidadFinanciamiento','aceptaCondicionesEnganche']),true);
}
function qa2Preparar(array $e,array $datos): array {
    $c=&$e['controles'];
    foreach (array_keys($c) as $k) if (qa2Fin((string)$k)) unset($c[$k]);
    $tmp=$e['revision2D']??[];
    foreach (['precioTotal','enganche'] as $k) {
        $c[$k]=['tipo'=>'value','valor'=>(string)($tmp[$k]??$datos[$k])];
    }
    $c['formaPago']=['tipo'=>'value','valor'=>'CREDITO'];
    $c['financiamientoIntegrado']=['tipo'=>'value','valor'=>'PENDIENTE'];
    unset($e['revision2D']);
    return $e;
}
function qa2Fusion(array $old,array $new): array {
    if (!is_array($new['controles']??null)) qaDenegar();
    $c=&$new['controles'];
    $new['revision2D']=[];
    foreach (['precioTotal'=>63,'enganche'=>64] as $k=>$id) {
        $v=qaNormal($id,$c[$k]['valor']??null);
        if ($v===null || (float)$v<0) qaDenegar();
        $new['revision2D'][$k]=$v;
    }
    foreach (array_keys($c) as $k) if (qa2Fin((string)$k)) unset($c[$k]);
    foreach ($old['controles'] as $k=>$v) if (qa2Fin((string)$k)) $c[$k]=$v;
    return $new;
}
function qa2Tag(string $token,string $drive,string $folio): string {
    $url='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive).'/root:/'.rawurlencode($folio).'/_ESTADO_BORRADOR.json';
    $item=svCurlJson($url,'GET',['Authorization: Bearer '.$token,'Accept: application/json']);
    $tag=$item['eTag']??'';
    if (!$tag || preg_match('/[\\r\\n]/',$tag)) qaDenegar();
    return $tag;
}
