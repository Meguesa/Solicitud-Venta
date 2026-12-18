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
foreach(['CH_PREVISION'] as $tpl){
    ob_start();svcaFondoContrato($tpl,1,'qa',$tpl);$html=ob_get_clean();
    check(str_contains($html,'<img class="sv-hoja-fondo"')&&!str_contains($html,'data-calibracion='),'fondo intacto '.$tpl);
}
check(str_contains($page,'.sv-hoja-fondo{display:none!important}'),'fondo oculto al imprimir');
echo "PASS fondo AF_PREVISION: 32 centros y líneas base, 2 páginas completas, CH_PREVISION intacta\n";

// Calibración 3408 V4, TS 3410 y AP 0474 V3: posiciones originales antes de recibir los PDFs ajustados.
$originales=[
    'CH_UI'=>[
        'cliente_no'=>[1,221.674,837.796,302.149,852.36],
        'solicitud_no'=>[1,355.413,837.434,442.925,852.016],
        'proveedor'=>[1,223.581,790.065,358.346,798.001],
        'cliente_nombre'=>[1,41.546,780.293,170.279,788.213],
        'proveedor_declaracion'=>[1,406.208,598.752,562.112,606.744],
        'escritura'=>[1,506.764,589.578,538.963,597.253],
        'escritura_fecha'=>[1,53.152,581.408,125.583,589.186],
        'notario'=>[1,221.113,580.87,334.778,588.754],
        'notario_no'=>[1,412.207,581.604,448.43,589.288],
        'nacionalidad'=>[1,186.456,372.786,251.857,380.548],
        'correo'=>[1,151.228,363.498,271.955,371.403],
        'telefono'=>[1,307.146,363.151,406.747,371.002],
        'rfc'=>[1,290.025,353.943,395.663,361.809],
        'calle'=>[1,217.578,344.461,491.207,352.759],
        'numero'=>[1,527.406,344.326,543.515,351.962],
        'colonia'=>[1,53.588,335.031,167.276,342.918],
        'cp'=>[1,220.574,334.757,273.905,342.488],
        'municipio'=>[1,293.002,334.384,418.76,342.302],
        'estado'=>[1,428.804,334.058,545.508,341.953],
        'finado'=>[1,42.15,174.821,200.119,182.824],
        'hora_servicio'=>[1,348.998,173.355,371.147,181.008],
        'fecha_servicio'=>[1,416.404,173.119,462.698,180.835],
        'subtotal'=>[1,74.232,125.875,231.213,139.624],
        'iva'=>[1,261.367,125.45,396.212,139.143],
        'total'=>[1,428.38,124.997,572.278,138.714],
        'letra'=>[1,102.361,106.518,572.245,122.099],
        'ciudad_firma'=>[2,41.893,238.107,144.505,245.771],
        'estado_firma'=>[2,151.537,238.033,241.072,245.687],
        'dia_firma'=>[2,260.176,238.009,273.261,245.604],
        'mes_firma'=>[2,322.542,237.959,338.645,245.556],
        'ano_firma'=>[2,365.796,237.922,385.922,245.523],
        'nombre_proveedor_firma'=>[2,45.801,137.946,294.28,148.387],
        'nombre_cliente_firma'=>[2,319.418,137.737,566.89,148.178],
    ],
    'AF_UI'=>[
        'cliente_no'=>[1,222.758,835.249,301.21,848.614],
        'solicitud_no'=>[1,354.469,834.974,441.97,848.356],
        'proveedor'=>[1,223.657,785.952,358.4,793.736],
        'cliente_nombre'=>[1,41.651,775.144,169.356,782.913],
        'proveedor_declaracion'=>[1,66.385,588.069,217.212,595.884],
        'escritura'=>[1,144.785,577.919,211.158,585.568],
        'escritura_fecha'=>[1,254.374,577.697,324.769,585.354],
        'notario'=>[1,432.331,577.268,543.948,585.006],
        'notario_no'=>[1,114.603,568.889,151.819,576.482],
        'nacionalidad'=>[1,186.529,354.21,289.095,361.93],
        'correo'=>[1,150.316,345.055,294.102,352.856],
        'telefono'=>[1,330.28,344.793,427.819,352.504],
        'rfc'=>[1,288.032,334.703,391.603,342.425],
        'calle'=>[1,200.543,325.388,478.046,333.451],
        'numero'=>[1,511.208,325.257,545.407,332.843],
        'colonia'=>[1,53.74,317.848,177.418,325.609],
        'cp'=>[1,228.677,317.649,278.962,325.267],
        'municipio'=>[1,294.027,317.366,423.738,325.139],
        'estado'=>[1,432.77,317.159,529.303,324.867],
        'finado'=>[1,42.373,174.476,227.378,182.357],
        'hora_servicio'=>[1,369.117,173.098,412.364,180.702],
        'fecha_servicio'=>[1,455.579,172.823,553.117,180.533],
        'subtotal'=>[1,74.46,135.209,250.427,147.747],
        'iva'=>[1,280.561,134.943,386.152,147.343],
        'total'=>[1,418.295,133.563,572.145,147.074],
        'letra'=>[1,102.576,118.322,572.11,131.434],
        'ciudad_firma'=>[2,41.763,256.436,162.466,264.005],
        'estado_firma'=>[2,168.489,256.394,243.932,263.94],
        'dia_firma'=>[2,267.053,256.373,283.156,263.888],
        'mes_firma'=>[2,338.462,256.303,417.928,263.851],
        'ano_firma'=>[2,448.09,256.273,476.261,263.794],
        'nombre_proveedor_firma'=>[2,46.607,142.134,295.067,152.409],
        'nombre_cliente_firma'=>[2,318.187,141.994,565.639,152.268],
    ],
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
    check($count===match($tpl){'LOTE'=>36,'AF_UI'=>33,'CH_UI'=>33,'TOTAL_SERVICE'=>31},'cantidad de campos '.$tpl);
    for($pg=1;$pg<=($tpl==='TOTAL_SERVICE'?3:2);$pg++){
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
