<?php
declare(strict_types=1);

/** Regla comercial de Uso Inmediato. Todas las cantidades están en centavos.
 * El mínimo es sobre el importe aprobado/asignado antes de intereses.
 * El redondeo hacia arriba garantiza que 40% nunca quede por debajo del mínimo.
 */
function svUiPagoNorm(mixed $v): string {
    return is_scalar($v)?strtoupper(strtr(trim((string)$v),['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u'])):'';
}
function svUiPagoCentavos(mixed $v): ?int {
    return is_numeric($v)&&is_finite((float)$v)&&(float)$v>=0&&(float)$v<=1000000000
        ?(int)round((float)$v*100,0,PHP_ROUND_HALF_UP):null;
}
function svUiPagoEvaluar(array $principal,array $items): array {
    $detalles=[];$capillas=false;$lotes=false;$todoCapillas=true;$suma=0;$minimo=0;$completo=true;
    foreach($items as $i=>$item){
        $f=is_array($item['fields']??null)?$item['fields']:[];
        $n=(int)($f['Componente_Numero']??($i+1));
        $tipo=svUiPagoNorm($f['Tipo_Componente']??$f['Tipo_Solicitud']??'');
        $op=svUiPagoNorm($f['field_47']??'');
        $cap=$tipo==='SERVICIO'&&$op==='USO INMEDIATO';
        $lote=$tipo==='LOTE'&&$op==='USO INMEDIATO';
        $capillas=$capillas||$cap;$lotes=$lotes||$lote;$todoCapillas=$todoCapillas&&$cap;
        $m=svUiPagoCentavos($f['Monto_Componente']??(count($items)===1?$principal['field_63']??null:null));
        if($m===null||$n<1||isset($detalles[$n])||!in_array($tipo,['SERVICIO','LOTE','NICHO'],true)||!in_array($op,['PREVISION','USO INMEDIATO'],true))$completo=false;
        $m=$m??0;$min=$cap?$m:($lote?intdiv(2*$m+4,5):0);
        $detalles[$n]=['monto'=>$m,'minimo'=>$min,'capilla'=>$cap,'lote'=>$lote];
        $suma+=$m;$minimo+=$min;
    }
    $active=$capillas||$lotes;
    $out=['ok'=>true,'activa'=>$active,'minimo'=>$minimo,'componentes'=>$detalles,'creditoPermitido'=>!($capillas&&$todoCapillas)];
    if(!$active)return $out;
    $error=static fn(string $code,string $message):array=>array_replace($out,['ok'=>false,'code'=>$code,'message'=>$message]);
    $forma=svUiPagoNorm($principal['field_62']??'');
    if($forma==='CREDITO'&&!$out['creditoPermitido'])return $error('UI_CAPILLAS_CREDITO_NO_PERMITIDO','Capillas de uso inmediato debe liquidarse de contado.');
    $venta=svUiPagoCentavos($principal['field_63']??null);
    if(!$completo||$venta===null||$venta<=0||$suma!==$venta||(int)($principal['Componente_Total']??count($items))!==count($items))
        return $error('UI_PAGO_DISTRIBUCION_INVALIDA','Los componentes y el precio total no concilian. Guarda nuevamente el borrador.');
    if(!in_array($forma,['CONTADO','CREDITO'],true))return $error('UI_FORMA_PAGO_REQUERIDA','Selecciona la forma de pago.');
    $inicial=svUiPagoCentavos($principal['field_64']??null);
    if($inicial===null||$inicial<$minimo)return $error('UI_PAGO_INICIAL_INSUFICIENTE',
        'El pago inicial mínimo es $'.number_format($minimo/100,2,'.',',').'. Debe cubrir 100% de Capillas UI y 40% de lotes UI, según corresponda.');
    if($inicial>$venta)return $error('UI_PAGO_INICIAL_EXCEDIDO','El pago inicial no puede ser mayor al precio de venta.');
    return $out;
}
function svUiPagoExigir(array $principal,array $items): void {
    $regla=svUiPagoEvaluar($principal,$items);
    if(!$regla['ok'])svResponderError(409,$regla['code'],$regla['message']);
}
