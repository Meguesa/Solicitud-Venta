<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function check(bool $yes,string $label):void{if(!$yes)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
check(SV_CONTRATOS_SOBREIMPRESION_CERTIFICADOS===false,'correo real deshabilitado');
$maps=svContratoMapas();
check(count($maps)===6,'seis mapas');
$valores=['folio'=>'SV-2026-999999','nombre'=>'CLIENTE FICTICIO QA','nombres'=>'CLIENTE','paterno'=>'FICTICIO','materno'=>'QA','proveedor'=>'Ing. Gabriel Guerra Meyer','total'=>'$60,000.00','letra'=>'SESENTA MIL PESOS 00/100 M.N.'];
foreach($maps as $name=>$map){
    foreach($map['campos'] as [$page,$key,$x,$y,$w])check($page>=1&&$page<=$map['paginas']&&$x>=0&&$x+$w<=768&&$y>0&&$y<=1024,'coordenada '.$name.' '.$key);
    $pdf=svContratoRenderMapa($name,$valores);
    check(str_starts_with($pdf,'%PDF-1.4')&&substr_count($pdf,'/MediaBox [0 0 612 1008]')===$map['paginas'],'páginas Legal '.$name);
    check(str_contains($pdf,'Ing. Gabriel Guerra Meyer')&&!str_contains($pdf,'BORRADOR QA')&&!str_contains($pdf,'/Subtype /Image'),'texto limpio '.$name);
}
$folio='SV-2026-999999';
function fixture(string $tipo,string $suc,string $op,int $i=1,int $n=1,int $monto=60000):array{
    global $folio;
    return ['id'=>(string)$i,'fields'=>['Title'=>$folio,'Solicitud_Grupo'=>$folio,'field_1'=>'APROBADA','Componente_Numero'=>$i,'Componente_Total'=>$n,'Tipo_Componente'=>$tipo,'field_49'=>$suc,'field_47'=>$op,'field_62'=>'CONTADO','field_63'=>$monto,'Monto_Componente'=>$monto,'field_8'=>'CLIENTE','field_9'=>'FICTICIO QA','Cliente_Apellido_Paterno'=>'FICTICIO','Cliente_Apellido_Materno'=>'QA']];
}
foreach([['SERVICIO','CHURUBUSCO','PREVISION','CH_PREVISION'],['SERVICIO','CHURUBUSCO','USO INMEDIATO','CH_UI'],['SERVICIO','AGUA FRIA','PREVISION','AF_PREVISION'],['SERVICIO','AGUA FRIA','USO INMEDIATO','AF_UI'],['LOTE','PANTEON','PREVISION','LOTE'],['TOTAL SERVICE','PANTEON','PREVISION','TOTAL_SERVICE']] as [$tipo,$suc,$op,$expected]){
    $f=svContratoAdjuntos($folio,[fixture($tipo,$suc,$op)]);
    check(count($f)===1&&str_contains($f[0]['name'],$expected)&&$f[0]['size']===strlen($f[0]['contenidoLocal']),'selección '.$expected);
}
$a=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,2,60000);$b=fixture('LOTE','PANTEON','PREVISION',2,2,40000);
$a['fields']['field_63']=100000;
$p=svContratoPlan($folio,[$a,$b]);
check($p[0]['total']===6000000&&$p[1]['total']===4000000,'paquete contado distribuye importes');
check(count(svContratoAdjuntos($folio,[$a,$b]))===2,'un PDF por componente');
$a['fields']['field_62']='CREDITO';$a['fields']['field_64']=20000;$a['fields']['field_82']=96000;
$p=svContratoPlan($folio,[$a,$b]);
check($p[0]['total']===null&&$p[1]['total']===null,'sin reparto ficticio de crédito');
$a['fields']['field_1']='PENDIENTE COBRANZA';
$rejected=false;try{svContratoAdjuntos($folio,[$a,$b]);}catch(RuntimeException $e){$rejected=true;}
check($rejected,'no genera para aprobación incompleta');
check(svContratoPlantilla(fixture('NICHO','PANTEON','PREVISION')['fields'])==='SIN_FORMATO','nicho requiere confirmación');
check(svContratoDestinatarios(['otro@example.invalid','VENTAS.US@JUANPABLO.COM.MX'])===['otro@example.invalid','ventas.us@juanpablo.com.mx'],'destinatarios deduplicados');
$endpoint=file_get_contents(__DIR__.'/../../api/solicitud-venta/notificar-expediente-final.php');
check(str_contains($endpoint,'if (SV_CONTRATOS_SOBREIMPRESION_CERTIFICADOS)')&&str_contains($endpoint,'svContratoAdjuntos($folio, $grupo)'),'integración protegida en correo final');
