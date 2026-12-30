<?php
declare(strict_types=1);
require_once __DIR__.'/_documentos-expediente.php';

function p04cElegir(string $t,array $ctx,array $fields,string $folio): array
{
    $out=[]; $seen=[];
    $ui=strtoupper(trim((string)($fields['field_47']??'')))==='USO INMEDIATO';
    foreach (P04_CAMPOS as $campo) {
        if ($ui && str_starts_with($campo,'ID_SUSTITUTO')) continue;
        [$status,$item]=p04Resolver($t,$ctx,$campo);
        if ($status!=='DISPONIBLE') {
            $label=([
                'ID_TITULAR_FRENTE'=>'frente de la identificación del titular',
                'ID_TITULAR_REVERSO'=>'reverso de la identificación del titular',
                'ID_SUSTITUTO_FRENTE'=>'frente de la identificación del sustituto',
                'ID_SUSTITUTO_REVERSO'=>'reverso de la identificación del sustituto',
                'COMPROBANTE_DOMICILIO'=>'comprobante de domicilio',
                'COMPROBANTE_PAGO'=>'comprobante de pago'
            ][$campo]??strtolower(str_replace('_',' ',$campo)));
            if ($status==='AMBIGUO') throw new DomainException("Hay varias versiones para el $label. Solicita a Sistemas que confirme cuál es la vigente.");
            if ($status==='FALTANTE') throw new DomainException("Falta el $label. Cárgalo en Documentación.");
            throw new DomainException("No se pudo verificar el $label. Solicita revisión a Sistemas.");
        }
        $out[$item['id']]=$item;
    }
    foreach ($ctx['idx']['otros'] as $key=>$v) {
        $f=$ctx['files'][strtoupper($v['nombre'])]??null;
        if (!$f || $f['id']!==$v['id'] || !isset($f['file']) || $key!=='OTRO_'.$v['sha256'] ||
            strtoupper($key)!==strtoupper(pathinfo($v['nombre'],PATHINFO_FILENAME)))
            throw new DomainException('Verifica los archivos de Otros antes de continuar.');
        if (str_ends_with(strtolower($v['nombre']),'.pdf') || empty($f['eTag']) || ($v['etag']??null)!==$f['eTag']) {
            if (!hash_equals($v['sha256'],p04Hash($t,$ctx,$f))) throw new DomainException('Otros requiere revision de Sistemas.');
        }
        $seen[$v['sha256']]=true;
        $out[$f['id']]=$f;
    }
    foreach ($ctx['files'] as $f) {
        if (!isset($f['file']) || isset($out[$f['id']])) continue;
        $name=strtoupper($f['name']);
        if (in_array($name,['CORRIDA_FINANCIERA_'.$folio.'.PDF','SOLICITUD_FINAL_'.$folio.'.PDF'],true)) {
            $out[$f['id']]=$f;
        } elseif (preg_match('/^OTRO_\d{8}_\d{6}_[A-F0-9]+_/',$name) && p04CampoArchivo($name)==='OTRO') {
            $h=p04Hash($t,$ctx,$f);
            if (!isset($seen[$h])) $out[$f['id']]=$f;
            $seen[$h]=true;
        } elseif (str_starts_with($name,'OTRO_')) {
            throw new DomainException('Hay un adjunto de Otros sin referencia vigente. Solicita revision.');
        }
    }
    return array_values($out);
}

function p04cDrive(string $t,string $site): string
{
    $url='https://graph.microsoft.com/v1.0/sites/'.rawurlencode($site).'/drives?$select=id,name';
    foreach (p04Listar($t,$url) as $d) {
        if (in_array(strtoupper(trim($d['name'])),['EXPEDIENTES_VENTAS','EXPEDIENTES VENTAS'],true)) return $d['id'];
    }
    throw new RuntimeException('Biblioteca no disponible.');
}
