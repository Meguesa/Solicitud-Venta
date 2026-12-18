<?php
declare(strict_types=1);
require_once __DIR__.'/../../api/solicitud-venta/reglas-pago-ui.php';
require_once __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function checkPagoUi(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function pagoUiItem(string $tipo,string $op,int $numero,int $total,float $monto):array{
    return ['id'=>(string)$numero,'fields'=>['Title'=>'SV-2026-000001','Solicitud_Grupo'=>'SV-2026-000001','field_1'=>'APROBADA','VoBo_Estatus'=>'APROBADO','Cobranza_Estatus'=>'APROBADO','Componente_Numero'=>$numero,'Componente_Total'=>$total,'Tipo_Componente'=>$tipo,'field_47'=>$op,'field_49'=>$tipo==='SERVICIO'?'CHURUBUSCO':'PARQUE','Monto_Componente'=>$monto]];
}
$cap=pagoUiItem('SERVICIO','USO INMEDIATO',1,1,30000);
$lote=pagoUiItem('LOTE','USO INMEDIATO',1,1,100000);
$eval=static fn(array $items,float $venta,float $inicial,string $forma)=>svUiPagoEvaluar(['field_63'=>$venta,'field_64'=>$inicial,'field_62'=>$forma,'Componente_Total'=>count($items)],$items);
checkPagoUi($eval([$cap],30000,30000,'CREDITO')['code']==='UI_CAPILLAS_CREDITO_NO_PERMITIDO','credito Capillas UI');
checkPagoUi(!$eval([$cap],30000,29999.99,'CONTADO')['ok'],'liquidacion completa');
checkPagoUi($eval([$cap],30000,30000,'CONTADO')['ok'],'contado correcto');
checkPagoUi(!$eval([$lote],100000,39999.99,'CREDITO')['ok'],'40% insuficiente por centavo');
checkPagoUi($eval([$lote],100000,40000,'CREDITO')['ok'],'40% exacto');
$cap=pagoUiItem('SERVICIO','USO INMEDIATO',1,2,30000);
$lote=pagoUiItem('LOTE','USO INMEDIATO',2,2,100000);
checkPagoUi(!$eval([$cap,$lote],130000,69999.99,'CREDITO')['ok'],'mixto insuficiente');
checkPagoUi($eval([$cap,$lote],130000,70000,'CREDITO')['ok'],'mixto exacto');
$t=pagoUiItem('LOTE','USO INMEDIATO',1,1,100.01);
checkPagoUi(!$eval([$t],100.01,40,'CREDITO')['ok']&&$eval([$t],100.01,40.01,'CREDITO')['ok'],'redondeo arriba');
foreach([false,true] as $invertir){
    $a=$invertir?pagoUiItem('LOTE','USO INMEDIATO',1,2,100000):$cap;
    $b=$invertir?pagoUiItem('SERVICIO','USO INMEDIATO',2,2,30000):$lote;
    $r=svContratoCorridaIndividual(13000000,7000000,24,12);
    $a['fields']=array_replace($a['fields'],['field_62'=>'CREDITO','field_63'=>130000,'field_64'=>70000,'field_76'=>130000,'field_78'=>60000,'field_82'=>$r['pagos']/100,'field_66'=>24,'field_73'=>24,'field_79'=>12,'field_80'=>'MENSUAL','field_81'=>0]);
    $p=svContratoPlan('SV-2026-000001',[$a,$b]);
    $c=$p[$invertir?1:0];$l=$p[$invertir?0:1];
    checkPagoUi($c['credito']===false&&$c['enganche']===3000000&&$c['saldoFinanciado']===0&&$c['interes']===0&&$c['total']===3000000,'Capillas no recibe intereses ni saldo');
    checkPagoUi($l['credito']===true&&$l['enganche']===4000000&&$l['saldoFinanciado']===6000000&&$l['interes']>0,'Lote recibe únicamente su saldo');
    checkPagoUi(array_sum(array_column($p,'total'))===$r['total'],'contratos concilian global');
}
echo "QA reglas de pago UI y contratos mixtos: OK\n";
