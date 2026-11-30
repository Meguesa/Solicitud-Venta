<?php
declare(strict_types=1);
require __DIR__ . '/../../api/solicitud-venta/importes-venta.php';
$cases = [
    [['field_62'=>'CREDITO','field_63'=>100000,'field_76'=>100000,'field_64'=>20000,'field_82'=>96000],100000.0,116000.0],
    [['field_62'=>'CREDITO','field_63'=>10000,'field_76'=>11000,'field_64'=>2000,'field_82'=>8800.17],11000.0,10800.17],
    [['field_62'=>'CREDITO','field_63'=>10000,'field_76'=>10000,'field_64'=>0,'field_82'=>12000],10000.0,12000.0],
    [['field_62'=>'CREDITO','field_63'=>10000,'field_76'=>10000,'field_64'=>10000,'field_82'=>0],10000.0,10000.0],
    [['field_62'=>'CREDITO','field_63'=>10000,'field_76'=>10000,'field_64'=>2000],10000.0,null],
    [['field_62'=>'CONTADO','field_63'=>10000,'field_82'=>99999],null,10000.0],
];
foreach ($cases as $i=>[$fields,$list,$total]) {
    $r=svImportesVenta($fields);
    if ($r['precioLista'] !== $list || ($total === null ? $r['valorTotalConIntereses'] !== null : abs((float)$r['valorTotalConIntereses']-$total)>0.001)) {
        throw new RuntimeException('Importes incorrectos en escenario ' . ($i+1));
    }
    echo 'PASS importes escenario ' . ($i+1) . PHP_EOL;
}
