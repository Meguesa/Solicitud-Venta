<?php
declare(strict_types=1);
require_once __DIR__ . '/importes-venta.php';
require_once __DIR__ . '/contratos-corrida.php';
require_once __DIR__ . '/reglas-pago-ui.php';

/**
 * Generador AcroForm a partir de los 192 campos de las seis plantillas
 * V3 sin fondo autorizadas para integrar en QA. No usa raster, firma,
 * cláusulas, folio preimpreso, datos históricos ni librerías externas.
 * Medidas PDF: pt, origen inferior izquierdo, Legal 612 x 1008.
 */
function svContratoTexto(array $f,string $key): string {
    $v=$f[$key]??'';
    if(!is_scalar($v))return '';
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',(string)$v)??'');
}
function svContratoNorm(string $s): string {
    return strtoupper(strtr(trim($s),['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u']));
}
function svContratoCentavos(mixed $v): ?int {
    if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>1000000000)return null;
    return (int)round((float)$v*100,0,PHP_ROUND_HALF_UP);
}
function svContratoMoneda(?int $c): string {
    return $c===null?'':'$'.number_format($c/100,2,'.',',');
}
/** Nombres legibles, compartidos por correo y consulta de impresión. */
function svContratoEtiquetaPlantilla(string $plantilla): string {
    return [
        'CH_PREVISION'=>'Churubusco Previsión','CH_UI'=>'Churubusco UI',
        'AF_PREVISION'=>'Agua Fría Previsión','AF_UI'=>'Agua Fría UI',
        'LOTE'=>'Lote','TOTAL_SERVICE'=>'Total Service',
    ][$plantilla]??'Sin formato confirmado';
}
function svContratoNombreArchivo(string $folio,int $n,string $plantilla,bool $prueba=false): string {
    $nombre=[
        'CH_PREVISION'=>'CHURUBUSCO_PREVISION','CH_UI'=>'CHURUBUSCO_UI',
        'AF_PREVISION'=>'AGUA_FRIA_PREVISION','AF_UI'=>'AGUA_FRIA_UI',
        'LOTE'=>'LOTE','TOTAL_SERVICE'=>'TOTAL_SERVICE',
    ][$plantilla]??null;
    if($nombre===null||$n<1||!preg_match('/^SV-\d{4}-\d{6,}$/D',$folio)||($prueba&&$plantilla!=='CH_PREVISION'))
        throw new RuntimeException('Nombre de contrato inválido.');
    return ($prueba?'PRUEBA_ALINEACION_':'SOBREIMPRESION_').$folio.'_'.str_pad((string)$n,2,'0',STR_PAD_LEFT).'_'.$nombre.'.pdf';
}
/** Candidato de calibración física PR #28, NO es el formato definitivo.
 * Solo se aplica cuando se solicita expresamente una prueba CH Previsión.
 * Mantiene mapa V3, papel PDF Legal, datos y fechas originales.
 */
function svContratoAjusteChPrevisionPrueba(string $campo): float {
    return [
        'cliente_no'=>20.0,'solicitud_no'=>20.0,'proveedor'=>18.5,'cliente_nombre'=>18.5,
        'proveedor_declaracion'=>15.5,'nacionalidad'=>12.0,'correo'=>12.5,'telefono'=>12.5,
        'rfc'=>12.5,'calle'=>12.5,'numero'=>12.5,'colonia'=>12.5,'cp'=>12.5,'municipio'=>12.5,'estado'=>12.5,
        'subtotal'=>5.5,'iva'=>5.5,'intereses'=>5.5,'total'=>5.5,'letra'=>6.5,
        'ciudad_firma'=>-4.5,'estado_firma'=>-4.5,'dia_firma'=>-4.5,'mes_firma'=>-4.5,'ano_firma'=>-4.5,
    ][$campo]??0.0;
}
function svContratoMapas(): array {
    static $maps=null;
    if($maps!==null)return $maps;
    $raw=file_get_contents(__DIR__.'/contratos-plantillas-v3.txt');
    if(!is_string($raw)||hash('sha256',$raw)!=='fb51e6bdae35cf4cdf0e9957e64a5ad95da328c1616614459d0bdf60fd9d2d96')
        throw new RuntimeException('Mapa V3 no coincide con los campos originales.');
    $data=[];$name='';
    foreach(explode("\n",trim($raw)) as $line){
        if(str_contains($line,'|')){
            [$name,$pages]=explode('|',$line);
            $data[$name]=['paginas'=>(int)$pages,'campos'=>[]];
            continue;
        }
        $row=explode(',',$line);
        if($name===''||count($row)!==9)throw new RuntimeException('Mapa V3 incorrecto.');
        [$page,$key,$x0,$y0,$x1,$y1,$size,$align,$flags]=$row;
        $data[$name]['campos'][]=[(int)$page,$key,(float)$x0,(float)$y0,(float)$x1,(float)$y1,(float)$size,(int)$align,(int)$flags];
    }
    return $maps=$data;
}
function svContratoGrupoAprobado(string $folio,array $grupo): array {
    if(!preg_match('/^SV-\d{4}-\d{6,}$/D',$folio)||!$grupo)throw new RuntimeException('Grupo inválido.');
    $rows=[];$n=count($grupo);
    foreach($grupo as $item){
        $f=$item['fields']??null;
        if(!is_array($f)||svContratoNorm(svContratoTexto($f,'field_1'))!=='APROBADA')throw new RuntimeException('Todos los componentes deben estar APROBADA.');
        foreach(['VoBo_Estatus','Cobranza_Estatus'] as $etapa){
            $e=svContratoNorm(svContratoTexto($f,$etapa));
            // Columnas de auditoría pueden no existir en expedientes legados.
            // APROBADA sólo se alcanza desde el Vo.Bo. de Cobranza; si existe
            // evidencia explícita incompatible, no enviar el expediente.
            if($e!==''&&$e!=='APROBADO'&&$e!=='APROBADA')throw new RuntimeException('Vo.Bo. incompleto.');
        }
        $g=svContratoTexto($f,'Solicitud_Grupo');
        if($g!==$folio&&($g!==''||$n!==1||svContratoTexto($f,'Title')!==$folio))throw new RuntimeException('Componente de otro folio.');
        $i=(int)($f['Componente_Numero']??($n===1?1:0));
        if($i<1||$i>$n||isset($rows[$i])||(int)($f['Componente_Total']??$n)!==$n)
            throw new RuntimeException('Grupo incompleto o numeración duplicada.');
        $rows[$i]=$f;
    }
    ksort($rows,SORT_NUMERIC);
    return $rows;
}
function svContratoPlantilla(array $f): string {
    $tipo=svContratoNorm(svContratoTexto($f,'Tipo_Componente')?:svContratoTexto($f,'Tipo_Solicitud'));
    $op=svContratoNorm(svContratoTexto($f,'field_47'));
    if(!in_array($op,['PREVISION','USO INMEDIATO'],true))return 'SIN_FORMATO';
    if(($tipo==='TOTAL SERVICE'||svContratoNorm(svContratoTexto($f,'field_48'))==='TOTAL SERVICE')&&$op==='PREVISION')return 'TOTAL_SERVICE';
    if($tipo==='LOTE')return 'LOTE';
    if($tipo!=='SERVICIO')return 'SIN_FORMATO';
    $suc=svContratoNorm(svContratoTexto($f,'field_49'));
    if($suc==='CHURUBUSCO')return $op==='PREVISION'?'CH_PREVISION':'CH_UI';
    if(in_array($suc,['AGUA FRIA','APODACA'],true))return $op==='PREVISION'?'AF_PREVISION':'AF_UI';
    return 'SIN_FORMATO';
}
/**
 * Cálculo de contratos por componente. Replica el motor de financiamiento
 * (Meguesa/financiamiento 2b910733d8862ab60fa9d387da7fdb552749a9dd,
 * app.js y anualidades.js). No modifica la corrida ni SharePoint.
 * Moneda de entrada/salida en centavos; el motor conserva el redondeo JS
 * de cada mensualidad para reproducir los resultados autorizados.
 */
function svContratoRedondeoCorrida(float $v): float {
    return floor(($v+PHP_FLOAT_EPSILON)*100+0.5)/100;
}
function svContratoCorridaIndividual(int $precio,int $enganche,int $meses,float $tasa,int $anualidad=0,array $indices=[]): array {
    if($precio<0||$enganche<0||$enganche>$precio||$meses<1||$meses>600||!is_finite($tasa)||$tasa<0||$tasa>100||$anualidad<0)
        throw new RuntimeException('Condiciones financieras inválidas.');
    $r='svContratoRedondeoCorrida';
    $pv=$r($r(($precio-$enganche)/100)/1.16);$rate=($tasa/100/360)*30;
    $anualSub=$r(($anualidad/100)/1.16);$present=0.0;
    foreach($indices as $k){if(!is_int($k)||$k<1||$k>$meses)throw new RuntimeException('Anualidad no verificable.');$present+=$anualSub/pow(1+$rate,$k);}
    $pago=$rate==0.0?($pv-$anualSub*count($indices))/$meses:($pv-$present)/((1-pow(1+$rate,-$meses))/$rate);
    if(!is_finite($pago)||$pago<0)throw new RuntimeException('Mensualidad individual inválida.');
    $pago=$r($pago);$saldo=$pv;$pagos=0;$interesTotal=0;$ivaPagos=0;
    for($k=1;$k<=$meses;$k++){
        $inter=$r($saldo*$rate);$capitalMensual=$r($pago-$inter);
        $capitalAnual=in_array($k,$indices,true)?$anualSub:0.0;
        $capital=$r($capitalMensual+$capitalAnual);
        if($capital>$saldo){
            $exceso=$r($capital-$saldo);$reduccion=min($capitalAnual,$exceso);
            $capitalAnual=$r($capitalAnual-$reduccion);$exceso=$r($exceso-$reduccion);
            if($exceso>0)$capitalMensual=$r($capitalMensual-$exceso);
            $capital=$r($capitalMensual+$capitalAnual);
        }
        $final=$r($saldo-$capital);
        if($k===$meses&&$final!=0.0){$capitalMensual=$r($capitalMensual+$final);$capital=$r($capitalMensual+$capitalAnual);$final=0.0;}
        $baseIVA=$r($capital+$inter);$iva=$r($baseIVA*.16);$importe=$r($baseIVA+$iva);
        if($final<0||$inter<0||$iva<0||$importe<0)throw new RuntimeException('Resultado individual inválido.');
        $pagos+=(int)round($importe*100);$interesTotal+=(int)round($inter*100);$ivaPagos+=(int)round($iva*100);$saldo=$final;
    }
    $total=$enganche+$pagos;
    return ['total'=>$total,'pagos'=>$pagos,'interesesSinIva'=>$interesTotal,'ivaPagos'=>$ivaPagos,
        'mensualidad'=>(int)round($r($pago*1.16)*100)];
}
/** Producto/división exactos incluso cuando a*b no cabe en un entero de 64 bits. */
function svContratoCocienteResiduo(int $a,int $b,int $d): array {
    if($a<0||$b<0||$d<1||$b>$d)throw new RuntimeException('Distribución inválida.');
    $q=0;$r=0;$x=intdiv($a,$d);$y=$a%$d;
    while($b>0){
        if($b%2){$q+=$x;$r+=$y;if($r>=$d){$r-=$d;$q++;}}
        $b=intdiv($b,2);if(!$b)break;
        $x*=2;$y*=2;if($y>=$d){$y-=$d;$x++;}
    }
    return [$q,$r];
}
/** Método de mayores residuos; empate por número de componente. */
function svContratoRepartirCentavos(int $total,array $pesos): array {
    if($total<0||!$pesos||min($pesos)<0)throw new RuntimeException('Reparto inválido.');
    $sum=array_sum($pesos);$out=array_fill_keys(array_keys($pesos),0);
    if(!$total)return $out;
    if($sum<=0)throw new RuntimeException('Sin base de reparto.');
    $restos=[];$asignado=0;
    foreach($pesos as $k=>$peso){[$q,$r]=svContratoCocienteResiduo($total,$peso,$sum);$out[$k]=$q;$restos[$k]=$r;$asignado+=$q;}
    $keys=array_keys($pesos);
    usort($keys,static fn($a,$b)=>($restos[$b]<=>$restos[$a])?:($a<=>$b));
    $faltan=$total-$asignado;if($faltan<0||$faltan>count($keys))throw new RuntimeException('Reparto no concilia.');
    for($i=0;$i<$faltan;$i++)$out[$keys[$i]]++;
    return $out;
}
function svContratoDesgloseIndividual(int $precio,int $total): array {
    if($total<$precio)throw new RuntimeException('Total menor al precio aprobado.');
    $base=(int)round($precio*100/116,0,PHP_ROUND_HALF_UP);
    return ['subtotal'=>$base,'iva'=>$precio-$base,'intereses'=>$total-$precio,'total'=>$total];
}
function svContratoFechaCorrida(string $value): ?DateTimeImmutable {
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T.*)?$/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))return null;
    return new DateTimeImmutable($m[1].'-'.$m[2].'-'.$m[3],new DateTimeZone('UTC'));
}
function svContratoMesCorrida(DateTimeImmutable $fecha,int $offset): DateTimeImmutable {
    $base=$fecha->modify('first day of this month')->modify('+'.$offset.' months');
    return $base->setDate((int)$base->format('Y'),(int)$base->format('m'),min((int)$fecha->format('d'),(int)$base->format('t')));
}
/** La fecha y el importe de anualidad solo se recuperan del PDF autorizado. */
function svContratoAnualidades(array $f,int $meses,int $cantidad,?string $pdf,?array $desglose): array {
    if($cantidad===0)return [0,[]];
    if($cantidad<0||$cantidad>100||$pdf===null||$desglose===null)throw new RuntimeException('Anualidades no verificadas.');
    $tokens=array_merge(...svCorridaTextos($pdf));
    if(in_array('Abono:',$tokens,true))throw new RuntimeException('Corrida con abono extraordinario requiere revisión.');
    $pos=array_keys($tokens,'Anualidades:',true);
    $line=count($pos)===1?($tokens[$pos[0]+1]??''):'';
    if(!preg_match('/^Cantidad de pagos:\s*(\d+).*?Importe:\s*(\$[\d,.]+).*?Fecha primer pago:\s*(\d{1,2})[\s\/-]+([a-zA-Z]+)\.?[\s\/-]+(\d{4})\s*$/sD',$line,$m)||(int)$m[1]!==$cantidad)
        throw new RuntimeException('Detalle de anualidades no confirmado.');
    $months=['ene'=>1,'feb'=>2,'mar'=>3,'abr'=>4,'may'=>5,'jun'=>6,'jul'=>7,'ago'=>8,'sep'=>9,'sept'=>9,'set'=>9,'oct'=>10,'nov'=>11,'dic'=>12];
    $month=$months[strtolower($m[4])]??0;$day=(int)$m[3];$year=(int)$m[5];
    if(!checkdate($month,$day,$year))throw new RuntimeException('Fecha anual no válida.');
    $primero=svContratoFechaCorrida(svContratoTexto($f,'field_75'));
    $anual=svContratoFechaCorrida(sprintf('%04d-%02d-%02d',$year,$month,$day));
    $importe=svCorridaMoneda($m[2]);
    if(!$primero||!$anual||$anual<=$primero||$importe<=0)throw new RuntimeException('Calendario de anualidades no verificable.');
    $indices=[];
    for($i=0;$i<$cantidad;$i++){
        $fecha=svContratoMesCorrida($anual,12*$i);$found=null;
        for($k=1;$k<=$meses;$k++)if(svContratoMesCorrida($primero,$k-1)>=$fecha){$found=$k;break;}
        if($found===null||in_array($found,$indices,true))throw new RuntimeException('Anualidad fuera del plazo.');
        $indices[]=$found;
    }
    return [$importe,$indices];
}
/** Reproduce primero la corrida global; solo acepta un reparto si esta concilia
 * exactamente. Los ajustes de centavos van a intereses con IVA, nunca a venta.
 */
function svContratoConciliarComponentes(array $plan,array $principal,int $venta,int $global,?string $pdf,?array $desglose): array {
    $enganche=svContratoCentavos($principal['field_64']??null);
    $financiar=svContratoCentavos($principal['field_78']??null);
    $mesesRaw=$principal['field_73']??$principal['field_66']??null;
    $tasaRaw=$principal['field_79']??null;$anualesRaw=$principal['field_81']??null;
    if($enganche===null||$enganche>$venta||$financiar!==$venta-$enganche||
       !is_numeric($mesesRaw)||(float)$mesesRaw!==(float)(int)$mesesRaw||(int)$mesesRaw<1||(int)$mesesRaw>600||
       !is_numeric($tasaRaw)||!is_finite((float)$tasaRaw)||(float)$tasaRaw<0||(float)$tasaRaw>100||
       !is_numeric($anualesRaw)||(float)$anualesRaw!==(float)(int)$anualesRaw||(int)$anualesRaw<0||
       svContratoNorm(svContratoTexto($principal,'field_80'))!=='MENSUAL'||$global<$venta)
        throw new RuntimeException('Condiciones aprobadas incompletas.');
    $meses=(int)$mesesRaw;$tasa=(float)$tasaRaw;
    if(isset($principal['field_66'])&&(float)$principal['field_66']!==(float)$meses)throw new RuntimeException('Plazos discordantes.');
    [$anualidad,$indices]=svContratoAnualidades($principal,$meses,(int)$anualesRaw,$pdf,$desglose);
    $g=svContratoCorridaIndividual($venta,$enganche,$meses,$tasa,$anualidad,$indices);
    if($g['total']!==$global||$g['pagos']!==svContratoCentavos($principal['field_82']??null))
        throw new RuntimeException('La corrida reproducida no coincide con la aprobada.');
    if($desglose!==null&&$g['interesesSinIva']!==$desglose['intereses'])
        throw new RuntimeException('Intereses de la corrida no concilian.');
    // No introducir intereses por redondeo en un crédito a tasa 0.
    if($tasa==0.0&&$global!==$venta)throw new RuntimeException('Tasa cero con diferencia en total autorizado.');
    $pesos=array_column($plan,'monto','numero');
    $regla=svUiPagoEvaluar($principal,array_map(static fn($p)=>['fields'=>$p['campos']],$plan));
    if($regla['activa']){
        if(!$regla['ok'])throw new RuntimeException($regla['message']);
        $minimos=[];$disponibles=[];
        foreach($plan as $p){
            $n=$p['numero'];
            $minimos[$n]=$regla['componentes'][$n]['minimo'];
            $disponibles[$n]=$p['monto']-$minimos[$n];
        }
        $extra=svContratoRepartirCentavos($enganche-array_sum($minimos),$disponibles);
        $enganches=[];$saldos=[];
        foreach($plan as $p){
            $n=$p['numero'];$enganches[$n]=$minimos[$n]+$extra[$n];
            $saldos[$n]=$p['monto']-$enganches[$n];
        }
        $anualidades=svContratoRepartirCentavos($anualidad,$saldos);
    }else{
        $enganches=svContratoRepartirCentavos($enganche,$pesos);
        $anualidades=svContratoRepartirCentavos($anualidad,$pesos);
    }
    $individuales=[];$intereses=[];
    foreach($plan as $p){
        $n=$p['numero'];$m=$p['monto'];
        if(!$m||$tasa==0.0||$enganches[$n]===$m){$individuales[$n]=$m;$intereses[$n]=0;continue;}
        $r=svContratoCorridaIndividual($m,$enganches[$n],$meses,$tasa,$anualidades[$n],$indices);
        $individuales[$n]=$r['total'];
        // Un redondeo de la corrida individual no debe producir intereses negativos.
        $intereses[$n]=max(0,$r['total']-$m);
    }
    $delta=$global-$venta-array_sum($intereses);
    if($delta!==0){
        // Únicamente diferencias de redondeo del cálculo independiente; no
        // distribuir un error material. El límite es conservador en centavos
        // por periodo/componente y nunca reemplaza la comprobación global.
        if(abs($delta)>max(1,5*$meses*count($plan)))throw new RuntimeException('Diferencia de corridas superior a redondeo.');
        $ajustes=svContratoRepartirCentavos(abs($delta),$intereses);
    }else $ajustes=array_fill_keys(array_keys($intereses),0);
    $sum=0;
    foreach($plan as &$p){
        $n=$p['numero'];$m=$p['monto'];$ajuste=$delta<0?-$ajustes[$n]:$ajustes[$n];
        $interes=$intereses[$n]+$ajuste;
        if($interes<0)throw new RuntimeException('Intereses negativos.');
        $p['total']=$m+$interes;$p['interes']=$interes;
        if($regla['activa']){
            $p['enganche']=$enganches[$n];$p['saldoFinanciado']=$m-$enganches[$n];
            if($regla['componentes'][$n]['capilla'])$p['credito']=false;
        }
        $p['desglose']=svContratoDesgloseIndividual($m,$p['total']);
        $p['totalIndividual']=$individuales[$n];$p['ajusteIntereses']=$p['total']-$individuales[$n];
        $sum+=$p['total'];
    }
    unset($p);
    if($sum!==$global)throw new RuntimeException('Los contratos no concilian al centavo.');
    return $plan;
}
function svContratoPlan(string $folio,array $grupo,?array $desglose=null,?string $corridaPdf=null): array {
    $rows=svContratoGrupoAprobado($folio,$grupo);$n=count($rows);$principal=$rows[1];
    $venta=svContratoCentavos($principal['field_63']??null);
    if($venta===null)throw new RuntimeException('Precio aprobado no disponible.');
    $imp=svImportesVenta($principal);
    if(!$imp['contado']&&!$imp['credito'])throw new RuntimeException('Forma de pago no reconocida.');
    $global=svContratoCentavos($imp['valorTotalConIntereses']);
    if($global!==null&&$global<$venta)$global=null;
    $plan=[];$sum=0;
    if($desglose!==null&&(!$imp['credito']||$desglose['total']!==$global||$desglose['subtotal']+$desglose['iva']+$desglose['intereses']!==$global))throw new RuntimeException('Desglose no coincide con la venta aprobada.');
    foreach($rows as $i=>$f){
        $monto=svContratoCentavos($f['Monto_Componente']??($n===1?$principal['field_63']:null));
        if($monto===null)throw new RuntimeException('Importe aprobado faltante.');
        $sum+=$monto;
        $total=$imp['contado']?$monto:($n===1?$global:null);
        $plan[]=['numero'=>$i,'plantilla'=>svContratoPlantilla($f),'monto'=>$monto,'total'=>$total,
            'interes'=>$total===null?null:$total-$monto,'principal'=>$principal,'campos'=>$f,
            'credito'=>$imp['credito'],'grupoTotal'=>false,'desglose'=>$n===1&&$desglose!==null&&$global!==null?svContratoDesgloseIndividual($monto,$global):null];
    }
    if($sum!==$venta)throw new RuntimeException('Suma de componentes distinta del precio aprobado.');
    // Solamente identificación explícita. Una venta con servicio y lote NO
    // equivale automáticamente a Total Service. Si se capturó exactamente
    // ese nombre de promoción para todo el grupo, emitir un único contrato.
    $promo=svContratoNorm(svContratoTexto($principal,'Promocion_Nombre'));
    if(in_array($promo,['TOTAL SERVICE','TOTAL SERVICE JDJP'],true)){
        foreach($rows as $f){
            if(svContratoNorm(svContratoTexto($f,'field_47'))!=='PREVISION')
                throw new RuntimeException('Total Service sólo se asigna a previsión.');
            $p=svContratoNorm(svContratoTexto($f,'Promocion_Nombre'));
            if($p!==''&&$p!==$promo)throw new RuntimeException('Promoción de grupo inconsistente.');
        }
        return [['numero'=>1,'plantilla'=>'TOTAL_SERVICE','monto'=>$venta,'total'=>$global,
            'interes'=>$global===null?null:$global-$venta,'principal'=>$principal,'campos'=>$principal,
            'credito'=>$imp['credito'],'grupoTotal'=>true,'desglose'=>$desglose!==null&&$global!==null?svContratoDesgloseIndividual($venta,$global):null]];
    }
    if($imp['credito']&&$n>1&&$global!==null){
        try{return svContratoConciliarComponentes($plan,$principal,$venta,$global,$corridaPdf,$desglose);}
        catch(RuntimeException $e){foreach($plan as &$p)$p['errorConciliacion']=$e->getMessage();unset($p);}
    }
    return $plan;
}
function svContratoNumeroLetra(int $n): string {
    if($n===0)return 'CERO';
    $u=['','UN','DOS','TRES','CUATRO','CINCO','SEIS','SIETE','OCHO','NUEVE','DIEZ','ONCE','DOCE','TRECE','CATORCE','QUINCE','DIECISÉIS','DIECISIETE','DIECIOCHO','DIECINUEVE','VEINTE','VEINTIÚN','VEINTIDÓS','VEINTITRÉS','VEINTICUATRO','VEINTICINCO','VEINTISÉIS','VEINTISIETE','VEINTIOCHO','VEINTINUEVE'];
    if($n<30)return $u[$n];
    if($n<100){$d=[3=>'TREINTA',4=>'CUARENTA',5=>'CINCUENTA',6=>'SESENTA',7=>'SETENTA',8=>'OCHENTA',9=>'NOVENTA'];return $d[intdiv($n,10)].($n%10?' Y '.$u[$n%10]:'');}
    if($n===100)return 'CIEN';
    if($n<1000){$h=[1=>'CIENTO',2=>'DOSCIENTOS',3=>'TRESCIENTOS',4=>'CUATROCIENTOS',5=>'QUINIENTOS',6=>'SEISCIENTOS',7=>'SETECIENTOS',8=>'OCHOCIENTOS',9=>'NOVECIENTOS'];return $h[intdiv($n,100)].($n%100?' '.svContratoNumeroLetra($n%100):'');}
    if($n<1000000){$m=intdiv($n,1000);return ($m===1?'MIL':svContratoNumeroLetra($m).' MIL').($n%1000?' '.svContratoNumeroLetra($n%1000):'');}
    $m=intdiv($n,1000000);return ($m===1?'UN MILLÓN':svContratoNumeroLetra($m).' MILLONES').($n%1000000?' '.svContratoNumeroLetra($n%1000000):'');
}
function svContratoLetra(?int $c): string {
    if($c===null)return '';
    $n=intdiv($c,100);
    return svContratoNumeroLetra($n).($n===1?' PESO':' PESOS').' '.str_pad((string)($c%100),2,'0',STR_PAD_LEFT).'/100 M.N.';
}

/** Recuperar apellidos separados del estado original, que el formulario guarda
 * aunque la lista de producción aún no tenga columnas independientes.
 * Solo se enriquece una copia en memoria. El folio, ID del principal y el
 * nombre completo aprobado deben coincidir; nunca partir apellidos compuestos
 * por heurística ni sustituir columnas aprobadas.
 */
function svContratoCompararNombre(string $s): string {
    return mb_strtoupper(preg_replace('/\s+/u',' ',trim($s))??trim($s),'UTF-8');
}
function svContratoEnriquecerEstado(string $folio,array $grupo,array $saved): array {
    if(($saved['folio']??'')!==$folio||!is_array($saved['estado']['controles']??null))return $grupo;
    $rows=svContratoGrupoAprobado($folio,$grupo);
    $controls=$saved['estado']['controles'];
    $value=static function(string $key)use($controls):string {
        $v=$controls[$key]??null;
        return is_array($v)&&($v['tipo']??'')==='value'?svContratoTexto($v,'valor'):'';
    };
    $first=$value('clienteNombres');$p=$value('clienteApellidoPaterno');$m=$value('clienteApellidoMaterno');
    $same=static fn($a,$b)=>svContratoCompararNombre($a)===svContratoCompararNombre($b);
    $f=$rows[1];$combined=svContratoTexto($f,'field_9');
    if($first===''||$combined===''||trim($p.' '.$m)===''||
       !$same($first,svContratoTexto($f,'field_8'))||!$same(trim($p.' '.$m),$combined))return $grupo;
    foreach(['Cliente_Apellido_Paterno'=>$p,'Cliente_Apellido_Materno'=>$m] as $key=>$v){
        $approved=svContratoTexto($f,$key);
        if($approved!==''&&!$same($approved,$v))return $grupo;
    }
    // Recuperar únicamente controles existentes del formulario, cuya
    // correspondencia con columnas está definida en borrador.php.
    // Los valores explícitos aprobados siempre prevalecen.
    $known=['Cliente_Apellido_Paterno'=>$p,'Cliente_Apellido_Materno'=>$m];
    $nationality=$value('clienteNacionalidad');
    if(in_array(svContratoNorm($nationality),['MEXICANA','EXTRANJERA'],true))
        $known['Cliente_Nacionalidad']=$nationality;
    $fixedPhone=$value('clienteTelefono');
    if(strlen(preg_replace('/\D/','',$fixedPhone)??'')>=7)$known['Cliente_Telefono']=$fixedPhone;
    foreach($grupo as &$item){
        $fields=$item['fields']??[];
        if((int)($fields['Componente_Numero']??(count($grupo)===1?1:0))!==1)continue;
        $id=(string)($item['id']??'');
        if($id===''||$id!==(string)($saved['itemId']??''))break;
        foreach($known as $key=>$v){
            if(svContratoTexto($fields,$key)===''&&$v!=='')$item['fields'][$key]=$v;
        }
        break;
    }
    unset($item);
    return $grupo;
}
function svContratoGrupoConEstado(string $token,string $drive,string $folio,array $grupo): array {
    $rows=svContratoGrupoAprobado($folio,$grupo);$f=$rows[1];
    $need=false;
    foreach(['Cliente_Apellido_Paterno','Cliente_Apellido_Materno','Cliente_Nacionalidad','Cliente_Telefono'] as $key){if(svContratoTexto($f,$key)===''){$need=true;break;}}
    if(!$need)return $grupo;
    try{
        $url='https://graph.microsoft.com/v1.0/drives/'.rawurlencode($drive).'/root:/'.rawurlencode($folio).'/_ESTADO_BORRADOR.json:/content';
        $saved=svCurlJson($url,'GET',['Authorization: Bearer '.$token,'Accept: application/json']);
        return svContratoEnriquecerEstado($folio,$grupo,$saved);
    }catch(Throwable $e){
        // El expediente legado puede no tener estado. No inventar apellidos.
        error_log('Solicitud Venta: no se pudo corroborar el estado guardado para datos del contrato.');
        return $grupo;
    }
}
/** Un teléfono no aplicable no desplaza al celular confirmado. */
function svContratoTelefono(array $f): string {
    foreach(['Cliente_Telefono','field_21'] as $key){
        $v=svContratoTexto($f,$key);
        if($v!==''&&strlen(preg_replace('/\D/','',$v)??'')>=7)return $v;
    }
    return '';
}
/** Explicación para los espacios sin fuente: datos de contrato y personas no
 * equivalentes a datos de solicitud. No se genera un valor legal ficticio.
 */
function svContratoPendienteDetalle(string $campo): string {
    if(str_contains($campo,'(revisar longitud o caracteres)'))return 'El dato existe, pero no cabe o contiene caracteres no compatibles; revisar el formato antes de imprimir.';
    return match($campo){
        'paterno','materno'=>'No se confirmó el apellido separado en la lista o en el estado original del expediente.',
        'entre_calles'=>'La solicitud actual no captura entrecalles.',
        'beneficiario_1','beneficiario_2'=>'La solicitud actual no captura beneficiarios designados; no equivale al titular sustituto.',
        'dia_firma','mes_firma','ano_firma'=>'No se encontró una fecha verificable de aprobación final de Cobranza. No se sustituye por fecha de captura, impresión o vencimiento.',
        'escritura'=>'Número del instrumento notarial no confirmado; completar contra la documentación de la empresa.' ,
        'hora_servicio','fecha_servicio'=>'Fecha y hora de realización del servicio no capturadas en la solicitud; duración y fecha de solicitud no son equivalentes.',
        'deudor_nombre','deudor_parentesco','deudor_nacimiento','deudor_domicilio','nombre_deudor_firma'=>'Deudor solidario no registrado como tal; no sustituir por titular sustituto o referencias.',
        'cliente_no'=>'No se confirmó un identificador de cliente válido para este formato.',
        default=>'Dato de origen no disponible o no confirmado; revisar antes de imprimir.',
    };
}
/** Fecha contractual definida por la aprobación final de Cobranza.
 * Cobranza_Fecha se guarda en UTC por el workflow de Vo.Bo.; se presenta
 * en la fecha civil de America/Monterrey. No se usa captura ni reloj de impresión.
 */
function svContratoFechaAprobacionFinal(array $f,string $plantilla): array {
    if(svContratoNorm(svContratoTexto($f,'field_1'))!=='APROBADA')return [];
    $estado=svContratoNorm(svContratoTexto($f,'Cobranza_Estatus'));
    if($estado!==''&&!in_array($estado,['APROBADO','APROBADA'],true))return [];
    $raw=trim(svContratoTexto($f,'Cobranza_Fecha'));
    if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,7})?(Z|[+-](?:0\d|1[0-4]):[0-5]\d))?$/D',$raw,$m))return [];
    if(!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))return [];
    try{
        $tz=new DateTimeZone('America/Monterrey');
        if(isset($m[4])&&$m[4]!==''){
            if((int)$m[4]>23||(int)$m[5]>59||(int)$m[6]>59)return [];
            $offset=$m[7]??'';
            if($offset!==''&&$offset!=='Z'){
                $parts=explode(':',substr($offset,1));
                if((int)$parts[0]>14||((int)$parts[0]===14&&(int)$parts[1]!==0))return [];
            }
            $date=(new DateTimeImmutable($raw))->setTimezone($tz);
        }else{
            // Una fecha sin hora es una fecha civil; no se desplaza al día anterior.
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$raw,$tz);
            if(!$date)return [];
        }
    }catch(Throwable $e){return [];}
    $months=[1=>'ENERO',2=>'FEBRERO',3=>'MARZO',4=>'ABRIL',5=>'MAYO',6=>'JUNIO',
        7=>'JULIO',8=>'AGOSTO',9=>'SEPTIEMBRE',10=>'OCTUBRE',11=>'NOVIEMBRE',12=>'DICIEMBRE'];
    // El recuadro de mes en Churubusco UI solo admite dos caracteres numéricos.
    $month=$plantilla==='CH_UI'?$date->format('m'):$months[(int)$date->format('n')];
    return ['dia_firma'=>$date->format('d'),'mes_firma'=>$month,'ano_firma'=>$date->format('Y')];
}
/** Referencia de Parque aprobada del componente LOTE.
 * field_60 es propiedadClave (sección-número-manzana). field_4 puede
 * contener la misma referencia en registros legados. No inventar ceros,
 * reconstruir referencias faltantes ni tomar la clave del componente principal.
 */
function svContratoReferenciaLote(array $c): string {
    $clave=svContratoTexto($c,'field_60');
    $legado=svContratoTexto($c,'field_4');
    $seccion=svContratoTexto($c,'field_57');
    $numero=svContratoTexto($c,'field_59');
    $manzana=svContratoTexto($c,'field_58');
    $ref=$clave!==''?$clave:$legado;
    if(!preg_match('/^[A-Z0-9]+-[A-Z0-9]+-[A-Z0-9]+$/Di',$ref))return '';
    if($clave!==''&&$legado!==''&&strcasecmp($clave,$legado)!==0)return '';
    $parts=explode('-',$ref);
    foreach([$seccion,$numero,$manzana] as $i=>$v){
        if($v!==''&&strcasecmp($parts[$i],$v)!==0)return '';
    }
    return $ref;
}
function svContratoValores(string $folio,array $p): array {
    $f=$p['principal'];$c=$p['campos'];$t=static fn($k)=>svContratoTexto($f,$k);
    $nombres=$t('field_8');$paterno=$t('Cliente_Apellido_Paterno');$materno=$t('Cliente_Apellido_Materno');
    $apellidos=$t('field_9')?:trim($paterno.' '.$materno);
    $nombre=trim($nombres.' '.$apellidos);
    $proveedor='Ing. Gabriel Guerra Meyer';
    $fecha=$t('field_10');$nac=[];
    if(preg_match('/^(\d{4})-(\d{2})-(\d{2})/',$fecha,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
        $nac=['nac_dia'=>$m[3],'nac_mes'=>$m[2],'nac_ano'=>$m[1]];
    $ui=svContratoNorm(svContratoTexto($c,'field_47'))==='USO INMEDIATO';
    $sustituto=$ui?'':$t('field_41');
    $finado=$ui?trim($t('field_89').' '.$t('field_90')):'';
    $desc=implode(' / ',array_filter([svContratoTexto($c,'field_52'),svContratoTexto($c,'field_53'),svContratoTexto($c,'field_54'),svContratoTexto($c,'field_55')],static fn($s)=>$s!==''&&$s!=='NO APLICA'));
    $base = (int) round($p['monto'] * 100 / 116, 0, PHP_ROUND_HALF_UP);
    $iva = $p['monto'] - $base;
    // IVA exclusivo de la venta; el costo de financiamiento incluye su IVA.
    // Si falta un desglose confirmado, no inventar importes.
    $d=$p['desglose']??null;
    // En los cuatro formatos de servicio, No. Contratante corresponde a
    // CLAVE / REFERENCIA del componente aprobado (field_4). No usar el folio,
    // ni la referencia del principal para un componente adicional.
    // Lote: referencia de Parque (field_60) del propio componente.
    // Total Service consolidado conserva su regla anterior.
    $refServicio=$p['plantilla']==='LOTE'?svContratoReferenciaLote($c):
        (in_array($p['plantilla'],['CH_PREVISION','CH_UI','AF_PREVISION','AF_UI'],true)?svContratoTexto($c,'field_4'):'');
    // La fecha contractual se precarga con la aprobación final de Cobranza.
    $fechaAprobacion=svContratoFechaAprobacionFinal($f,$p['plantilla']);
    return array_merge([
        'cliente_no'=>$refServicio,
        'solicitud_no'=>$folio,'proveedor'=>$proveedor,'proveedor_declaracion'=>$proveedor,
        'cliente_nombre'=>$nombre,'nombres'=>$nombres,'paterno'=>$paterno,'materno'=>$materno,
        // Datos fijos confirmados por la empresa; únicamente se incorporan
        // al PDF si la plantilla tiene el campo correspondiente.
        'escritura_fecha'=>'9-mayo-2018','notario'=>'Gustavo Escamilla Flores','notario_no'=>'No. 26',
        'ciudad_firma'=>'Monterrey','estado_firma'=>'Nuevo Leon',
        'nacionalidad'=>$t('Cliente_Nacionalidad'),'correo'=>$t('field_22'),
        'telefono'=>svContratoTelefono($f),'rfc'=>$t('field_6'),
        'calle'=>$t('field_15'),'numero'=>$t('field_16'),'colonia'=>$t('field_17'),
        'municipio'=>$t('field_18'),'estado'=>$t('field_19'),'cp'=>$t('field_20'),'edad'=>$t('field_11'),
        'descripcion'=>$desc,'sustituto'=>$sustituto,'nombre_sustituto_firma'=>$sustituto,'finado'=>$finado,
        'propiedad'=>svContratoTexto($c,'Propiedad_Subtipo'),'manzana'=>svContratoTexto($c,'field_58'),
        'seccion'=>svContratoTexto($c,'field_57'),'lote'=>svContratoTexto($c,'field_59'),
        'subtotal'=>svContratoMoneda($d['subtotal']??$base),'iva'=>svContratoMoneda($p['credito']?($d['iva']??null):$iva),
        'intereses'=>svContratoMoneda($p['credito']?($d['intereses']??null):0),'total'=>svContratoMoneda($p['total']),
        'letra'=>svContratoLetra($p['total']),'nombre_proveedor_firma'=>$proveedor,'nombre_cliente_firma'=>$nombre,
    ],$nac,$fechaAprobacion);
}
function svContratoPdfNum(float $n): string {return rtrim(rtrim(sprintf('%.3F',$n),'0'),'.')?:'0';}
function svContratoPdfUnicode(string $s): string {
    if($s==='')return '()';
    $v=iconv('UTF-8','UTF-16BE',$s);
    if($v===false)throw new RuntimeException('Texto de campo no válido.');
    return '<FEFF'.strtoupper(bin2hex($v)).'>';
}
function svContratoAncho(string $bytes,float $size): float {
    static $widths=[278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,761,222,556,333,1000,556,556,333,1000,667,333,1000,761,611,761,761,222,222,333,333,350,556,1000,333,1000,500,333,944,761,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];
    $units=0;for($i=0;$i<strlen($bytes);$i++)$units+=$widths[ord($bytes[$i])-32]??1000;
    return $units*$size/1000;
}
function svContratoApariencia(string $value,float $w,float $h,float $font,int $q,int $flags): ?array {
    if($value==='')return ['size'=>$font,'stream'=>''];
    $bytes=@iconv('UTF-8','Windows-1252',$value);
    if($bytes===false)return null;
    $multi=($flags&4096)!==0;$available=$w-2.4;
    for($s=$font;$s>=4.4;$s=round($s-0.2,2)){
        $lines=[];
        if($multi){
            $line='';$valid=true;
            foreach(explode(' ',$bytes) as $word){
                if(svContratoAncho($word,$s)>$available){$valid=false;break;}
                $next=$line===''?$word:$line.' '.$word;
                if(svContratoAncho($next,$s)>$available){$lines[]=$line;$line=$word;}else $line=$next;
            }
            if(!$valid)continue;
            if($line!=='')$lines[]=$line;
        }else{
            if(svContratoAncho($bytes,$s)>$available)continue;
            $lines=[$bytes];
        }
        $leading=$s*1.17;$height=$s*.925+max(0,count($lines)-1)*$leading;
        if($height>$h-.5)continue;
        $baseline=($h-$height)/2+$s*.207+max(0,count($lines)-1)*$leading;
        $stream='q 0 0 '.svContratoPdfNum($w).' '.svContratoPdfNum($h)." re W n\n/Tx BMC\nBT /Helv ".svContratoPdfNum($s)." Tf 0 g\n";
        $vista=[];
        foreach($lines as $i=>$line){
            $tw=svContratoAncho($line,$s);
            $x=$q===1?($w-$tw)/2:($q===2?$w-$tw-1.2:1.2);
            $lineY=$baseline-$i*$leading;
            $stream.='1 0 0 1 '.svContratoPdfNum($x).' '.svContratoPdfNum($lineY).' Tm <'.strtoupper(bin2hex($line))."> Tj\n";
            $vista[]=['x'=>(float)svContratoPdfNum($x),'y'=>(float)svContratoPdfNum($lineY),'size'=>(float)svContratoPdfNum($s),'width'=>$tw,'texto'=>iconv('Windows-1252','UTF-8',$line)];
        }
        return ['size'=>$s,'stream'=>$stream."ET\nEMC\nQ\n",'vista'=>$vista];
    }
    return null;
}
/** Produce widgets /Tx editables y apariencias imprimibles sin fondo ni bordes. */
function svContratoRenderMapa(string $plantilla,array $valores,bool $pruebaCalibracion=false,bool $incluirVista=false): array {
    if($pruebaCalibracion&&$plantilla!=='CH_PREVISION')throw new RuntimeException('Prueba de calibración no disponible para este contrato.');
    $map=svContratoMapas()[$plantilla]??null;
    if(!$map)throw new RuntimeException('Plantilla sin confirmar.');
    // Conservar los rectángulos exactos de los archivos calibrados.
    $precisa=in_array($plantilla,['AF_PREVISION','AF_UI','CH_UI','LOTE','TOTAL_SERVICE'],true);
    $decimales=in_array($plantilla,['AF_UI','CH_UI','TOTAL_SERVICE'],true)?8:7;
    $rectNum=$precisa
        ? static fn(float $n): string => rtrim(rtrim(sprintf('%.' . $decimales . 'F',$n),'0'),'.')?:'0'
        : 'svContratoPdfNum';
    $objects=[];$reserve=static function()use(&$objects):int{$objects[]='';return count($objects);};
    $set=static function(int $id,string $o)use(&$objects):void{$objects[$id-1]=$o;};
    $catalog=$reserve();$pages=$reserve();$font=$reserve();$acro=$reserve();$blank=$reserve();
    $set($font,'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $set($blank,"<< /Length 0 >>\nstream\nendstream");
    $pageIds=[];$pageWidgets=[];$fieldIds=[];$pending=[];$vista=[];
    for($i=1;$i<=$map['paginas'];$i++){$pageIds[$i]=$reserve();$pageWidgets[$i]=[];$vista[$i]=[];}
    foreach($map['campos'] as [$pg,$key,$x0,$y0,$x1,$y1,$size,$align,$flags]){
        if($pruebaCalibracion){
            $dy=svContratoAjusteChPrevisionPrueba($key);$y0+=$dy;$y1+=$dy;
        }
        if(!isset($pageIds[$pg])||$x0<0||$y0<0||$x1>612||$y1>1008||$x1<=$x0||$y1<=$y0)throw new RuntimeException('Coordenada V3 inválida.');
        $v=svContratoTexto($valores,$key);
        $w=$x1-$x0;$h=$y1-$y0;
        $appearance=svContratoApariencia($v,$w,$h,$size,$align,$flags);
        if($appearance===null){$pending[]=$key.' (revisar longitud o caracteres)';$v='';$appearance=svContratoApariencia('', $w,$h,$size,$align,$flags);}
        elseif($v==='')$pending[]=$key;
        if($incluirVista){
            foreach(($appearance['vista']??[]) as $line){
                $vista[$pg][]=['campo'=>$key,'x'=>(float)$rectNum($x0)+$line['x'],
                    'y'=>1008-((float)$rectNum($y0))-$line['y'],'size'=>$line['size'],'width'=>$line['width'],'texto'=>$line['texto']];
            }
        }
        $s=$appearance['stream'];$ap=$reserve();$widget=$reserve();$fieldIds[]=$widget.' 0 R';$pageWidgets[$pg][]=$widget.' 0 R';
        $set($ap,'<< /Type /XObject /Subtype /Form /FormType 1 /BBox [0 0 '.svContratoPdfNum($w).' '.svContratoPdfNum($h).'] /Resources << /Font << /Helv '.$font.' 0 R >> >> /Length '.strlen($s)." >>\nstream\n".$s."endstream");
        $rect=implode(' ',array_map($rectNum,[$x0,$y0,$x1,$y1]));
        $da='/Helv '.svContratoPdfNum($appearance['size']).' Tf 0 g';
        $set($widget,'<< /Type /Annot /Subtype /Widget /FT /Tx /T ('.$key.') /TU '.svContratoPdfUnicode(str_replace('_',' ',$key)).
            ' /Rect ['.$rect.'] /P '.$pageIds[$pg].' 0 R /F 4 /Ff '.$flags.' /Q '.$align.' /BS << /W 0 >> /Border [0 0 0] /DA ('.$da.') /V '.svContratoPdfUnicode($v).' /AP << /N '.$ap.' 0 R >> >>');
    }
    foreach($pageIds as $pg=>$id)$set($id,'<< /Type /Page /Parent '.$pages.' 0 R /MediaBox [0 0 612 1008] /Resources << /Font << /Helv '.$font.' 0 R >> >> /Contents '.$blank.' 0 R /Annots ['.implode(' ',$pageWidgets[$pg]).'] >>');
    $set($pages,'<< /Type /Pages /Count '.count($pageIds).' /Kids ['.implode(' ',array_map(static fn($id)=>$id.' 0 R',$pageIds)).'] >>');
    $set($acro,'<< /Fields ['.implode(' ',$fieldIds).'] /NeedAppearances false /DA (/Helv 8 Tf 0 g) /DR << /Font << /Helv '.$font.' 0 R >> >> >>');
    $preferencias=$pruebaCalibracion?' /ViewerPreferences << /PrintScaling /None >>':'';
    $set($catalog,'<< /Type /Catalog /Pages '.$pages.' 0 R /AcroForm '.$acro.' 0 R'.$preferencias.' >>');
    $pdf="%PDF-1.4\n";$offset=[0];
    foreach($objects as $index=>$o){$offset[]=strlen($pdf);$pdf.=($index+1)." 0 obj\n".$o."\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".count($offset)."\n0000000000 65535 f \n";
    for($i=1;$i<count($offset);$i++)$pdf.=sprintf("%010d 00000 n \n",$offset[$i]);
    $pdf.="trailer\n<< /Size ".count($offset)." /Root ".$catalog." 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    return ['pdf'=>$pdf,'pendientes'=>$pending]+($incluirVista?['vista'=>$vista]:[]);
}
function svContratoPrepararCorreo(string $folio,array $grupo,?string $corridaPdf=null,bool $pruebaCalibracion=false,bool $incluirVista=false): array {
    $adjuntos=[];$avisos=[];$desglose=null;
    try{
        $rows=svContratoGrupoAprobado($folio,$grupo);
        if(svImportesVenta($rows[1])['credito']){
            try{if($corridaPdf===null)throw new RuntimeException('Falta corrida.');$desglose=svCorridaDesglose($corridaPdf,$rows[1]);}
            catch(Throwable $error){$avisos[]='No se confirmó el desglose de IVA e intereses en la corrida adjunta. Completar únicamente contra el PDF autorizado antes de imprimir.';}
        }
        $plan=svContratoPlan($folio,$grupo,$desglose,$corridaPdf);
        if(count($plan)>1&&svImportesVenta($rows[1])['credito']){
            foreach($plan as $p)if($p['total']===null||$p['desglose']===null){
                return ['adjuntos'=>[],'avisos'=>['No se generaron sobreimpresiones financiadas: no fue posible conciliar cada componente con el total aprobado. '.($p['errorConciliacion']??'Faltan condiciones de la corrida.')]];
            }
            // Si el PDF no se pudo leer, la reproducción exacta con condiciones
            // aprobadas ya confirmó la corrida global (sin anualidades).
            if($desglose===null)$avisos=['Corrida global reproducida con los importes y condiciones aprobados; distribución por componente conciliada al centavo.'];
        }
    }catch(Throwable $e){
        return ['adjuntos'=>[],'avisos'=>['No se generaron contratos: revisar importes, componentes o clasificación de la venta.']];
    }
    foreach($plan as $p){
        $n=$p['numero'];$plantilla=$p['plantilla'];
        if($pruebaCalibracion&&$plantilla!=='CH_PREVISION')continue;
        if($plantilla==='SIN_FORMATO'){$avisos[]='Componente '.$n.': sin formato contractual confirmado (revisar tipo y sucursal).';continue;}
        try{
            $valores=svContratoValores($folio,$p);
            if($plantilla==='LOTE'&&$valores['cliente_no']==='')
                $avisos[]='Componente '.$n.': referencia de Parque ausente o discordante; verificar clave del lote antes de imprimir.';
            if(($p['ajusteIntereses']??0)!==0)$avisos[]='Componente '.$n.': ajuste de redondeo de intereses '.($p['ajusteIntereses']<0?'-':'+').svContratoMoneda(abs($p['ajusteIntereses'])).'; total conciliado con la solicitud aprobada.';
            if(!isset($valores['dia_firma'],$valores['mes_firma'],$valores['ano_firma']))
                $avisos[]='Componente '.$n.': falta una fecha verificable de aprobación final de Cobranza; los tres campos quedan vacíos.';
            // No alterar silenciosamente una clave ya aprobada. Las nuevas
            // capturas usan ATMADLX; una referencia histórica requiere revisión.
            if(preg_match('/(?:^|-)ATMADLU(?:-|$)/i',$valores['cliente_no']??''))
                $avisos[]='Componente '.$n.': referencia histórica ATMADLU; verificar contra ProcaP y corregir a ATMADLX si corresponde antes de imprimir.';
            $r=svContratoRenderMapa($plantilla,$valores,$pruebaCalibracion,$incluirVista);
            $name=svContratoNombreArchivo($folio,$n,$plantilla,$pruebaCalibracion);
            $adjuntos[]=['id'=>'','name'=>$name,'contentType'=>'application/pdf','size'=>strlen($r['pdf']),'contenidoLocal'=>$r['pdf'],
                'numero'=>$n,'plantilla'=>$plantilla,'tipoContrato'=>svContratoEtiquetaPlantilla($plantilla),'pruebaCalibracion'=>$pruebaCalibracion]+($incluirVista?['vista'=>$r['vista'],'camposPendientes'=>array_map(static fn($campo)=>['campo'=>$campo,'motivo'=>svContratoPendienteDetalle($campo)],$r['pendientes'])]:[]);
            if($pruebaCalibracion)$avisos[]='PRUEBA DE ALINEACIÓN: imprimir únicamente sobre fotocopia o papel de prueba. No usar como contrato definitivo hasta verificar físicamente el formato.';
            if($r['pendientes'])$avisos[]='Componente '.$n.' ('.$plantilla.'): campos sin dato confirmado o que requieren revisión de formato: '.implode(', ',str_replace('_',' ',$r['pendientes'])).'.';
            if($p['credito']&&in_array($plantilla,['CH_UI','AF_UI'],true)&&($p['desglose']['intereses']??0)>0)$avisos[]='Componente '.$n.': el formato UI no tiene un campo separado de intereses; revisar el contrato antes de imprimir.';
            if($p['credito']&&$p['total']===null)$avisos[]='Componente '.$n.': total con intereses no desglosado; completar únicamente con importes autorizados.';
        }catch(Throwable $e){
            error_log('Solicitud Venta: error de generación de sobreimpresión en '.$plantilla);
            $avisos[]='Componente '.$n.': no se generó el PDF; solicitar revisión de Sistemas.';
        }
    }
    return ['adjuntos'=>$adjuntos,'avisos'=>$avisos];
}
