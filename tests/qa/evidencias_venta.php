<?php
declare(strict_types=1);
require __DIR__ . '/../../api/solicitud-venta/evidencias-venta.php';
function verificar(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    echo 'PASS ' . $name . PHP_EOL;
}
$c=svCondicionesEnganche();
verificar(svAceptaCondicionesEnganche(['aceptaCondicionesEnganche'=>true,'condicionesEngancheVersion'=>$c['version']],$c),'aceptación versión vigente');
verificar(!svAceptaCondicionesEnganche(['aceptaCondicionesEnganche'=>false,'condicionesEngancheVersion'=>$c['version']],$c),'rechazar ausencia de aceptación');
verificar(!svAceptaCondicionesEnganche(['aceptaCondicionesEnganche'=>true,'condicionesEngancheVersion'=>'antigua'],$c),'rechazar versión antigua');
verificar(!svAceptaCondicionesEnganche(['aceptaCondicionesEnganche'=>'false','condicionesEngancheVersion'=>$c['version']],$c),'rechazar booleano falso en cadena');
$e=['aceptado'=>true,'texto'=>$c['texto'],'textoSha256'=>hash('sha256',$c['texto']),'firmaClienteSha256'=>hash('sha256','firma sintetica')];
verificar(svCondicionesFirmaValidas($e,'firma sintetica'),'evidencia de cláusula vinculada a firma');
verificar(!svCondicionesFirmaValidas($e,'otra firma'),'rechazar firma cambiada');
$e['texto']='alterado'; verificar(!svCondicionesFirmaValidas($e,'firma sintetica'),'rechazar cláusula alterada');
$claims=['oid'=>'oid-sintetico','name'=>'Vendedor QA','preferred_username'=>'QA@example.invalid','tid'=>'tenant-test'];
$folio='SV-2026-999999';$fecha='2026-11-30T16:00:00+00:00';
$a=svAutorizacionVendedorDatos($claims,$folio,'ENVIO_A_FIRMA',['importe'=>100],$fecha);
$b=svAutorizacionVendedorDatos($claims,$folio,'ENVIO_A_VOBO',['importe'=>101],$fecha);
verificar(svAutorizacionVendedorValida($a,$folio,'qa@example.invalid'),'autorización electrónica válida');
verificar(!svAutorizacionVendedorValida($a,$folio,'otro@example.invalid'),'rechazar otro vendedor');
verificar(!svAutorizacionVendedorValida($a,'SV-2026-999998','qa@example.invalid'),'rechazar otro folio');
verificar($a['documentoSha256']!==$b['documentoSha256'],'cambio de importe altera huella');
$rechazo=false;try {svAutorizacionVendedorDatos(['name'=>'sin sesión'],$folio,'ENVIO_A_FIRMA',[],$fecha);}catch(RuntimeException $ex){$rechazo=true;}
verificar($rechazo,'rechazar identidad incompleta');
