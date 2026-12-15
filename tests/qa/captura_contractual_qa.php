<?php
declare(strict_types=1);
$base=$argv[1]??'';require $base.'/lib/contratos-procap.php';require $base.'/lib/captura-contractual-lib.php';
function ccCheck(bool $pass,string $msg):void{if(!$pass)throw new RuntimeException('FAIL '.$msg);echo 'PASS '.$msg.PHP_EOL;}
$total=0;$extra=0;
foreach(svContratoMapas() as $tpl=>$map){
    $total+=count($map['campos']);$controls=svccControles($tpl);$fields=[];
    foreach($controls as $def)foreach($def[3] as $f)$fields[$f]=true;
    $extra+=count($fields);
    $r=svccRender($tpl,svccEjemplos());
    ccCheck(!$r['errores']&&count($r['vista'])===$map['paginas'],'datos y páginas '.$tpl);
    foreach(array_keys($fields) as $field)ccCheck(isset($r['valores'][$field])&&$r['valores'][$field]!=='','fuente complementaria '.$tpl.' '.$field);
    $blank=svccRender($tpl,[]);
    foreach(array_keys($fields) as $field)ccCheck(!isset($blank['valores'][$field]),'sin inferir dato ausente '.$tpl.' '.$field);
    foreach($r['vista'] as $lines)foreach($lines as $line)ccCheck($line['x']>=0&&$line['x']+$line['width']<=612.5&&$line['y']>=0&&$line['y']<=1008,'coordenada '.$tpl.' '.$line['campo']);
    echo 'Pendientes de renderizado '.$tpl.': '.json_encode($r['pendientes'],JSON_UNESCAPED_UNICODE).PHP_EOL;
}
ccCheck($total===192&&$extra===53,'matriz de 192 campos: 139 con fuente identificada y 53 complementarios');
$x=svccRender('AF_PREVISION',['fecha_firma'=>'2026-02-31','beneficiario_1'=>['inválido']]);
ccCheck(isset($x['errores']['fecha_firma'],$x['errores']['beneficiario_1'])&&!isset($x['valores']['dia_firma'],$x['valores']['beneficiario_1']),'rechazar fecha y valores inválidos');
$x=svccRender('CH_PREVISION',['beneficiario_1'=>'QA','cliente_no'=>'NO REEMPLAZAR']);
ccCheck(!isset($x['valores']['beneficiario_1'])&&$x['valores']['cliente_no']==='QA-000001','ignorar datos ajenos a plantilla');
