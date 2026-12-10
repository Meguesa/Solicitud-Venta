<?php
declare(strict_types=1);
/** Read exact amounts from the existing calculator jsPDF/autoTable PDF.
 * Recognize only uncompressed page streams of the known generator, verify
 * all payment rows and footer, reconcile against the approved SharePoint
 * amounts. Never execute PDF content or infer interest from the rate. */
function svCorridaMoneda(string $s): int {
    if(!preg_match('/^\$((?:\d{1,3}(?:,\d{3})+|\d+))\.(\d{2})$/D',$s,$m))throw new RuntimeException('Importe de corrida invalido.');
    $entero=str_replace(',','',$m[1]);
    if(strlen($entero)>10)throw new RuntimeException('Importe fuera de rango.');
    return (int)$entero*100+(int)$m[2];
}
function svCorridaTextos(string $pdf): array {
    if(!str_starts_with($pdf,'%PDF-')||strlen($pdf)>25*1024*1024||!str_contains($pdf,'/Producer (jsPDF '))throw new RuntimeException('Formato de corrida no reconocido.');
    preg_match_all('~(?:^|\n)\d+ 0 obj\s*<<\s*/Length (\d+)\s*>>\s*stream\r?\n~',$pdf,$streams,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
    $pages=[];
    foreach($streams as $s){
        $n=(int)$s[1][0];$offset=$s[0][1]+strlen($s[0][0]);
        if($n<1||$n>2*1024*1024||$offset+$n>strlen($pdf))throw new RuntimeException('Stream de corrida invalido.');
        $raw=substr($pdf,$offset,$n);
        if(!preg_match('/^\r?\n?endstream\b/',substr($pdf,$offset+$n,20)))throw new RuntimeException('Longitud PDF invalida.');
        preg_match_all('~\(((?:\\\\[\s\S]|[^()\\\\])*)\)\s+Tj\b~',$raw,$matches);
        if($matches[1])$pages[]=array_map(static fn($v)=>str_replace(['\\(','\\)','\\\\'],['(',')','\\'],$v),$matches[1]);
    }
    if(!$pages||count($pages)>100)throw new RuntimeException('No se encontraron paginas de corrida.');
    return $pages;
}
function svCorridaDesglose(string $pdf,array $f): array {
    $pages=svCorridaTextos($pdf);$tokens=array_merge(...$pages);
    if(count(array_keys($tokens,'VENTA CON FINANCIAMIENTO',true))!==1)throw new RuntimeException('No se reconocio la corrida oficial.');
    $campo=static function(string $label)use($tokens):string{
        $i=array_keys($tokens,$label,true);
        if(count($i)!==1||!isset($tokens[$i[0]+1]))throw new RuntimeException('Encabezado de corrida incompleto.');
        return $tokens[$i[0]+1];
    };
    $enganche=svCorridaMoneda($campo('Pago Inicial:'));
    $finIncl=svCorridaMoneda($campo('Monto a financiar (con IVA):'));
    $finSub=svCorridaMoneda($campo('Monto a financiar (sin IVA):'));
    $pagos=svCorridaMoneda($campo('Total (suma de pagos):'));
    $precio=svContratoCentavos($f['field_63']??null);
    if($precio===null||$enganche!==svContratoCentavos($f['field_64']??null)||$finIncl!==$precio-$enganche||$finIncl!==svContratoCentavos($f['field_78']??null)||$pagos!==svContratoCentavos($f['field_82']??null)||$finSub!==(int)round($finIncl*100/116,0,PHP_ROUND_HALF_UP))throw new RuntimeException('Corrida no coincide con importes autorizados.');
    if(!preg_match('/^(\d+(?:\.\d+)?)%/',$campo('Tasa anual:'),$t)||svContratoCentavos($t[1])!==svContratoCentavos($f['field_79']??null))throw new RuntimeException('Tasa de corrida distinta de la autorizada.');
    $n=0;$saldo=$finSub;$cap=0;$intereses=0;$ivaPagos=0;$sumaPagos=0;$totales=0;
    foreach($pages as $page){
        $head=array_keys($page,'#',true);
        if(!$head)continue;
        if(count($head)!==1||array_slice($page,$head[0]+1,3)!==['Fecha','Saldo inicial (sin IVA)','Abono capital']||array_slice($page,$head[0]+5,3)!==['IVA','Pago','Saldo final'])throw new RuntimeException('Tabla de corrida no reconocida.');
        $i=$head[0]+8;
        while($i<count($page)){
            if($page[$i]===''&&($page[$i+1]??'')==='TOTALES'){
                if(++$totales!==1||array_slice($page,$i+2,2)!==['','']||($page[$i+7]??null)!==''||svCorridaMoneda($page[$i+4])!==$intereses||svCorridaMoneda($page[$i+5])!==$ivaPagos||svCorridaMoneda($page[$i+6])!==$sumaPagos)throw new RuntimeException('Totales impresos no concilian.');
                break;
            }
            if(!isset($page[$i+7])||!preg_match('/^[0-9]+$/D',$page[$i])||(int)$page[$i]!==$n+1)throw new RuntimeException('Filas de corrida incompletas.');
            [$in,$c,$inter,$iva,$pago,$out]=array_map('svCorridaMoneda',array_slice($page,$i+2,6));
            if($in!==$saldo||$in-$c!==$out||$c+$inter+$iva!==$pago||abs($iva-(int)round(($c+$inter)*16/100))>1)throw new RuntimeException('Fila de corrida no concilia.');
            $n++;$saldo=$out;$cap+=$c;$intereses+=$inter;$ivaPagos+=$iva;$sumaPagos+=$pago;$i+=8;
        }
    }
    $base=(int)round($precio*100/116,0,PHP_ROUND_HALF_UP);
    $ivaEnganche=$enganche-($base-$cap);$iva=$ivaEnganche+$ivaPagos;$total=$enganche+$pagos;
    if($n<1||$totales!==1||$saldo!==0||$cap!==$finSub||$sumaPagos!==$pagos||$ivaEnganche<0||abs($ivaEnganche-($enganche-(int)round($enganche*100/116)))>1||$base+$iva+$intereses!==$total)throw new RuntimeException('Desglose de corrida no concilia.');
    return ['subtotal'=>$base,'iva'=>$iva,'intereses'=>$intereses,'total'=>$total];
}
