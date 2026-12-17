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
foreach(['CH_PREVISION','CH_UI','AF_UI'] as $tpl){
    ob_start();svcaFondoContrato($tpl,1,'qa',$tpl);$html=ob_get_clean();
    check(str_contains($html,'<img class="sv-hoja-fondo"')&&!str_contains($html,'data-calibracion='),'fondo intacto '.$tpl);
}
check(str_contains($page,'.sv-hoja-fondo{display:none!important}'),'fondo oculto al imprimir');
echo "PASS fondo AF_PREVISION: 32 centros y líneas base, 2 páginas completas, otras tres plantillas intactas\n";

// Calibración 3408 V4 y TS 3410: posiciones originales antes de recibir los PDFs ajustados.
$originales=[
    'LOTE'=>[
        'cliente_no'=>[1,213.285,839.018,302.697,854.204],
        'solicitud_no'=>[1,357.894,839.018,441.274,854.204],
        'nombres'=>[1,64.441,770.157,302.532,784.337],
        'paterno'=>[1,345.69,770.157,441.141,784.337],
        'materno'=>[1,448.146,770.157,578.746,784.337],
        'nac_dia'=>[1,113.608,752.936,180.944,765.092],
        'nac_mes'=>[1,186.938,752.936,231.168,765.092],
        'nac_ano'=>[1,239.173,752.936,302.487,765.092],
        'edad'=>[1,335.607,752.936,397.912,765.092],
        'calle'=>[1,56.182,700.25,210.949,716.463],
        'numero'=>[1,234.014,700.25,281.274,716.463],
        'entre_calles'=>[1,313.385,700.25,579.653,716.463],
        'colonia'=>[1,63.161,683.022,167.695,697.21],
        'municipio'=>[1,214.879,683.022,281.227,697.21],
        'estado'=>[1,319.373,683.022,409.83,697.21],
        'cp'=>[1,438.939,683.022,481.164,697.21],
        'telefono'=>[1,507.263,683.022,579.626,697.21],
        'propiedad'=>[1,412.295,421.921,577.23,429.433],
        'manzana'=>[1,138.658,385.773,233.23,397.959],
        'seccion'=>[1,275.44,385.773,374.03,397.959],
        'lote'=>[1,404.177,385.773,513.824,397.959],
        'subtotal'=>[1,67.824,248.617,167.479,262.846],
        'iva'=>[1,201.651,248.617,303.312,262.846],
        'intereses'=>[1,351.577,248.617,447.194,262.846],
        'total'=>[1,484.397,248.617,579.001,262.846],
        'letra'=>[1,100.974,230.32,577.967,243.534],
        'deudor_nombre'=>[2,32.095,907.431,163.985,926.404],
        'deudor_parentesco'=>[2,170.949,908.292,303.84,927.271],
        'deudor_nacimiento'=>[2,309.803,909.153,441.683,928.126],
        'deudor_domicilio'=>[2,448.657,910.014,579.527,928.981],
        'dia_firma'=>[2,236.298,685.878,276.59,701.245],
        'mes_firma'=>[2,283.568,686.171,327.882,701.562],
        'ano_firma'=>[2,333.855,686.483,377.162,701.868],
        'nombre_proveedor_firma'=>[2,34.362,642.303,284.811,653.931],
        'nombre_cliente_firma'=>[2,329.018,644.129,576.445,655.738],
        'nombre_deudor_firma'=>[2,182.376,600.904,427.774,612.498],
    ],
    'TOTAL_SERVICE'=>[
        'cliente_no'=>[1,220.599,832.078,300.095,845.68],
        'solicitud_no'=>[1,353.333,832.776,441.877,846.427],
        'proveedor'=>[1,157.451,791.788,299.26,800.038],
        'cliente_nombre'=>[1,41.859,782.053,170.596,790.234],
        'proveedor_declaracion'=>[1,93.445,490.356,247.272,498.665],
        'escritura'=>[1,183.953,481.711,214.141,489.369],
        'escritura_fecha'=>[1,255.325,481.073,327.73,488.954],
        'notario'=>[1,431.233,481.999,545.854,490.101],
        'notario_no'=>[1,102.569,473.175,140.799,480.876],
        'nacionalidad'=>[1,185.859,48.16,250.194,55.991],
        'correo'=>[1,150.734,38.862,271.333,46.989],
        'telefono'=>[1,306.466,39.681,405.965,47.697],
        'rfc'=>[2,291.87,932.129,396.497,940.038],
        'calle'=>[2,217.41,922.631,491.993,931.185],
        'numero'=>[2,529.16,921.413,545.288,928.986],
        'colonia'=>[2,56.472,915.737,169.136,923.676],
        'cp'=>[2,223.405,914.317,275.731,922.027],
        'municipio'=>[2,293.795,912.748,421.547,920.744],
        'estado'=>[2,429.551,911.256,547.248,919.214],
        'subtotal'=>[2,74.699,692.948,173.254,706.503],
        'iva'=>[2,207.364,690.405,308.943,704.985],
        'intereses'=>[2,354.103,688.845,452.671,703.414],
        'total'=>[2,488.78,687.374,573.286,702.903],
        'letra'=>[2,102.768,673.184,572.197,688.145],
        'ciudad_firma'=>[3,40.57,190.349,135.813,198.082],
        'estado_firma'=>[3,140.817,190.584,224.03,198.29],
        'dia_firma'=>[3,243.07,190.825,255.106,198.363],
        'mes_firma'=>[3,306.227,189.958,347.334,197.565],
        'ano_firma'=>[3,375.397,190.121,393.448,197.673],
        'nombre_proveedor_firma'=>[3,45.637,141.043,294.247,151.775],
        'nombre_cliente_firma'=>[3,319.299,141.686,567.906,152.417],
    ],
];
function mapMesh(array $mesh,float $x,float $y):array {
    [$points,$tris]=$mesh;
    foreach($tris as [$a,$b,$c]){
        $p=$points[$a];$q=$points[$b];$r=$points[$c];
        $u=$q[0]-$p[0];$v=$q[1]-$p[1];$w=$r[0]-$p[0];$z=$r[1]-$p[1];
        $det=$u*$z-$v*$w;$dx=$x-$p[0];$dy=$y-$p[1];
        $f=($dx*$z-$dy*$w)/$det;$g=($dy*$u-$dx*$v)/$det;
        if($f>=-1e-7&&$g>=-1e-7&&$f+$g<=1+1e-7){
            [$a,$b,$c,$d,$e,$f]=svcaFondoMatriz($p,$q,$r);
            return [$a*$x+$c*$y+$e,$b*$x+$d*$y+$f];
        }
    }
    throw new RuntimeException('Punto sin cobertura de fondo');
}
foreach($originales as $tpl=>$original){
    $map=svContratoMapas()[$tpl];$count=0;
    foreach($map['campos'] as [$pg,$key,$x0,$y0,$x1,$y1,$size]){
        [$p,$ox0,$oy0,$ox1,$oy1]=$original[$key];check($pg===$p,'página '.$tpl.' '.$key);
        $mesh=svcaFondoMalla($tpl,$pg);
        foreach([0,.25,.5,.75,1] as $f)foreach([0,.25,.5,.75,1] as $g){
            [$x,$y]=mapMesh($mesh,$ox0+$f*($ox1-$ox0),1008-($oy0+$g*($oy1-$oy0)));
            check(abs($x-($x0+$f*($x1-$x0)))<.0001&&abs($y-(1008-($y0+$g*($y1-$y0))))<.0001,'alineación fondo '.$tpl.' '.$key);
        }
        $count++;
    }
    check($count===($tpl==='LOTE'?36:31),'cantidad de campos '.$tpl);
    for($pg=1;$pg<=($tpl==='LOTE'?2:3);$pg++){
        $mesh=svcaFondoMalla($tpl,$pg);[$points,$tris]=$mesh;$area=0;$targetArea=0;
        foreach($tris as [$a,$b,$c]){
            $p=$points[$a];$q=$points[$b];$r=$points[$c];
            $source=($q[0]-$p[0])*($r[1]-$p[1])-($q[1]-$p[1])*($r[0]-$p[0]);
            $target=($q[2]-$p[2])*($r[3]-$p[3])-($q[3]-$p[3])*($r[2]-$p[2]);
            check($source>0&&$target>0,'malla sin inversión '.$tpl.' '.$pg);
            $area+=$source/2;$targetArea+=$target/2;
        }
        check(abs($area-612*1008)<.01&&abs($targetArea-612*1008)<.01,'cobertura Legal '.$tpl.' '.$pg);
        ob_start();svcaFondoContrato($tpl,$pg,'qa-'.$pg,$tpl);$svg=ob_get_clean();
        check(str_contains($svg,'data-calibracion="'.$tpl.'"')&&substr_count($svg,'<use href=')===count($tris),'SVG calibrado '.$tpl);
        check(substr_count($svg,'<image id=')===1&&str_contains($svg,'fondo.php?tipo='.$tpl.'&amp;pagina='.$pg),'imagen autenticada '.$tpl);
    }
    echo "PASS fondo ".$tpl.": ".$count." campos, 25 puntos por campo, malla continua y página completa\n";
}
check(svcaFondoMalla('TOTAL_SERVICE',4)===[],'TS página 4 sin ajuste');
ob_start();svcaFondoContrato('TOTAL_SERVICE',4,'qa','Total Service');$html=ob_get_clean();
check(str_contains($html,'<img class="sv-hoja-fondo"')&&!str_contains($html,'data-calibracion='),'TS página 4 sin cambio de fondo');
