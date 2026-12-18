<?php
declare(strict_types=1);
require __DIR__.'/../../qa/registro-ui-consulta-lib.php';
function checkUi(bool $condition,string $label): void {
    if (!$condition) throw new RuntimeException('Fallo: '.$label);
}
checkUi(svUiReference('capillas',' 000123 ') === '000123','cero inicial');
checkUi(svUiReference('parque','PARQUE-900000') === '900000','ID Parque');
checkUi(svUiReference('parque','Contrato-X') === '','no buscar contrato');
checkUi(svUiReference('otra','123') === '','lista no autorizada');
checkUi(svUiReference('capillas',"x' or 1 eq 1") === '','inyeccion');
$url = svUiQuery('capillas','000123');
parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
checkUi(str_contains($url,"a46107c3-96b4-49c4-bba5-d8b26a845c65") && $query['$filter']==="field_1 eq '000123'" && $query['$top']==='2','consulta exacta');
checkUi(!str_contains($query['$select'],'*') && !str_contains($query['$select'],'field_12'),'proyeccion sin importes');
$cap=['Id'=>900000,'field_1'=>'000123','field_9'=>'Uso Inmediato','field_2'=>'NOMBRE FICTICIO','field_46'=>'VI','field_47'=>'ATMETBA','field_39'=>'Apodaca','field_45'=>'24H','ModoPrueba'=>false,'field_12'=>999];
$r=svUiRecord('capillas','000123',['value'=>[$cap]]);
checkUi($r['status']===200 && $r['record']['qaComponent']==='SERVICIO' && $r['record']['numeroReferencia']==='000123','mapeo capillas');
checkUi(!array_key_exists('field_12',$r['record']),'no exponer fila completa');
checkUi(svUiRecord('capillas','000123',['value'=>[$cap,$cap]])['status']===409,'duplicado');
checkUi(svUiRecord('capillas','000123',['value'=>[]])['status']===404,'no encontrado');
checkUi(svUiRecord('capillas','000123',['value'=>[array_replace($cap,['ModoPrueba'=>true])]])['status']===409,'no datos de prueba');
checkUi(svUiRecord('capillas','000123',['value'=>[array_replace($cap,['field_9'=>'Previsión'])]])['status']===409,'no prevision');
$park=['Id'=>900000,'PrevisionUsoInmediato'=>'Uso Inmediato','Seccion'=>'SAB','Manzana'=>'A','NumLote_x002f_Nicho'=>1,'ModoPrueba'=>false];
$r=svUiRecord('parque','900000',['value'=>[$park]]);
checkUi($r['record']['qaComponent']==='LOTE' && $r['record']['seccion']==='PLATINO','SAB');
checkUi(svUiRecord('parque','900000',['value'=>[array_replace($park,['Seccion'=>'SPN'])]])['record']['qaComponent']==='NICHO','nicho');
checkUi(svUiRecord('parque','900000',['value'=>[array_replace($park,['Seccion'=>'DESCONOCIDA'])]])['record']['qaComponent']==='','no inferir propiedad');
echo "QA consulta de registros: filtro exacto, listas fijas, duplicados, UI y mapeo (OK).\n";
