<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);}
function svcaEsc(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
// Ejecutar exclusivamente las funciones puras del visor, sin sesión ni consultas a Graph.
$page=file_get_contents(__DIR__.'/../../inicio/expedientes-aprobados.php');
$start=strpos($page,'function svcaFondoApodacaTramos(');
$end=strpos($page,'function svcaVistaContrato(');
check($start!==false&&$end!==false&&$end>$start,'funciones de fondo');
eval(substr($page,$start,$end-$start));
// Rectángulos originales del escaneo, antes de la calibración, en puntos PDF.
$original=[
    'cliente_no'=>[1,833.879,849.537],
    'solicitud_no'=>[1,833.279,848.911],
    'nombres'=>[1,764.655,779.936],
    'paterno'=>[1,764.055,778.719],
    'materno'=>[1,763.46,778.276],
    'nac_dia'=>[1,747.876,760.382],
    'nac_mes'=>[1,747.659,760.065],
    'nac_ano'=>[1,747.351,759.839],
    'edad'=>[1,746.938,759.422],
    'calle'=>[1,694.82,711.773],
    'numero'=>[1,694.516,711.004],
    'entre_calles'=>[1,693.225,710.661],
    'colonia'=>[1,677.705,692.405],
    'municipio'=>[1,677.214,691.749],
    'estado'=>[1,676.658,691.297],
    'cp'=>[1,676.35,690.78],
    'telefono'=>[1,675.924,690.485],
    'descripcion'=>[1,388.023,411.692],
    'subtotal'=>[1,318.56,334.247],
    'iva'=>[1,317.969,333.679],
    'intereses'=>[1,317.357,333.027],
    'total'=>[1,316.832,332.467],
    'letra'=>[1,300.562,315.804],
    'sustituto'=>[1,175.508,188.704],
    'beneficiario_1'=>[1,163.31,176.471],
    'beneficiario_2'=>[1,151.112,164.238],
    'nombre_proveedor_firma'=>[2,66.255,77.883],
    'nombre_cliente_firma'=>[2,68.009,79.642],
    'dia_firma'=>[2,29.074,41.492],
    'mes_firma'=>[2,29.356,41.792],
    'ano_firma'=>[2,29.65,42.074],
    'nombre_sustituto_firma'=>[2,30.509,42.106],
];
function mapY(array $segments,float $y):float {
    foreach($segments as [$a,$b,$c,$d])if($y>=$a&&$y<=$b)return $c+($y-$a)*($d-$c)/($b-$a);
    throw new RuntimeException('Punto fuera de página');
}
foreach([1,2] as $pg){
    $segments=svcaFondoApodacaTramos($pg);$last=[0,0];
    foreach($segments as [$a,$b,$c,$d]){
        check(abs($a-$last[0])<.000001&&abs($c-$last[1])<.000001,'continuidad');
        check($a<$b&&$c<$d,'tramos no invertidos');$last=[$b,$d];
    }
    check($last===[1008,1008]||abs($last[0]-1008)+abs($last[1]-1008)<.000001,'página completa');
    ob_start();svcaFondoContrato('AF_PREVISION',$pg,'qa-'.$pg,'Agua Fría Previsión');$svg=ob_get_clean();
    check(str_contains($svg,'data-calibracion="AF_PREVISION"')&&substr_count($svg,'<use href=')===count($segments),'SVG calibrado');
    check(substr_count($svg,'<image id=')===1&&str_contains($svg,'fondo.php?tipo=AF_PREVISION&amp;pagina='.$pg),'misma imagen autenticada');
}
$count=0;
foreach(svContratoMapas()['AF_PREVISION']['campos'] as [$pg,$key,$x0,$y0,$x1,$y1,$size]){
    [$p,$oldY0,$oldY1]=$original[$key];check($p===$pg,'página '.$key);
    $segments=svcaFondoApodacaTramos($pg);
    $oldCenter=1008-($oldY0+$oldY1)/2;$newCenter=1008-($y0+$y1)/2;
    check(abs(mapY($segments,$oldCenter)-$newCenter)<.001,'centro de '.$key);
    // Las líneas en el SVG usan la misma línea base que el PDF.
    $offset=$size*(.925/2-.207);
    check(abs(mapY($segments,$oldCenter+$offset)-($newCenter+$offset))<.001,'línea base de '.$key);
    $count++;
}
check($count===32,'32 campos');
foreach(['CH_PREVISION','CH_UI','AF_UI','LOTE','TOTAL_SERVICE'] as $tpl){
    ob_start();svcaFondoContrato($tpl,1,'qa',$tpl);$html=ob_get_clean();
    check(str_contains($html,'<img class="sv-hoja-fondo"')&&!str_contains($html,'data-calibracion='),'fondo intacto '.$tpl);
}
check(str_contains($page,'.sv-hoja-fondo{display:none!important}'),'fondo oculto al imprimir');
echo "PASS fondo AF_PREVISION: 32 centros y líneas base, 2 páginas completas, otras cinco plantillas intactas\n";
