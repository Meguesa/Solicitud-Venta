<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function verify(bool $yes,string $label):void{if(!$yes)throw new RuntimeException('FAIL '.$label);echo 'PASS CONTRATOS | '.$label.PHP_EOL;}
$folio='SV-2026-999999';
function fixture(string $type,string $branch,string $op,int $price,int $n=1,int $i=1,string $pay='CONTADO'):array{
    global $folio;
    return ['id'=>(string)$i,'fields'=>['Title'=>$folio,'Solicitud_Grupo'=>$folio,'field_1'=>'APROBADA','Componente_Numero'=>$i,'Componente_Total'=>$n,'Tipo_Componente'=>$type,'field_49'=>$branch,'field_47'=>$op,'field_62'=>$pay,'field_63'=>$price,'Monto_Componente'=>$price,'field_8'=>'CLIENTE FICTICIO','field_9'=>'QA EJEMPLO','field_15'=>'CALLE DE PRUEBA','field_16'=>'100','field_18'=>'MONTERREY','field_20'=>'64000','field_21'=>'8100000000','field_22'=>'qa@example.invalid','field_52'=>'CREMACION','field_53'=>'ATAUD QA','field_89'=>'PERSONA FICTICIA','field_90'=>'QA','field_57'=>'ORO','field_58'=>'A','field_59'=>'10','field_60'=>'QA-LOTE','field_64'=>20000,'field_82'=>96000]];
}
$cases=[['SERVICIO','CHURUBUSCO','USO INMEDIATO','CH_UI'],['SERVICIO','CHURUBUSCO','PREVISION','CH_PREVISION'],['SERVICIO','AGUA FRÍA','USO INMEDIATO','AF_UI'],['SERVICIO','AGUA FRIA','PREVISION','AF_PREVISION_CANDIDATO'],['LOTE','PANTEON','PREVISION','LOTE'],['LOTE','PANTEON','USO INMEDIATO','LOTE'],['NICHO','PANTEON','PREVISION','SIN_FORMATO'],['SERVICIO','','PREVISION','SIN_FORMATO']];
foreach($cases as [$type,$branch,$op,$expected]){
    $g=[fixture($type,$branch,$op,60000)];
    $p=svContratoPlan($folio,$g);
    verify($p[0]['plantilla']===$expected,'selección '.$type.' '.$branch.' '.$op);
    $files=svContratoAdjuntos($folio,$g);
    verify(count($files)===1&&str_contains($files[0]['name'],$expected)&&$files[0]['size']===strlen($files[0]['contenidoLocal']),'adjunto único '.$expected);
    $temp=tempnam(sys_get_temp_dir(),'procap-');file_put_contents($temp,$files[0]['contenidoLocal']);
    $lines=[];exec('pdftotext -layout '.escapeshellarg($temp).' -',$lines,$rc);unlink($temp);
    $t=implode(' ',$lines);
    verify($rc===0&&str_contains($t,'CLIENTE FICTICIO')&&str_contains($t,'60,000.00')&&str_contains($t,'BORRADOR QA'),'contenido PDF '.$expected);
}
$a=fixture('SERVICIO','CHURUBUSCO','PREVISION',60000,2,1);
$b=fixture('LOTE','PANTEON','PREVISION',40000,2,2);
$a['fields']['field_63']=100000;
$plan=svContratoPlan($folio,[$b,$a]);
verify(count($plan)===2&&$plan[0]['monto']===6000000&&$plan[1]['monto']===4000000,'paquete: orden y distribución 60/40');
$files=svContratoAdjuntos($folio,[$a,$b]);
verify(count($files)===2&&$files[0]['name']!==$files[1]['name'],'dos PDFs diferentes por paquete');
$a['fields']['field_62']='CREDITO';
$p=svContratoPlan($folio,[$a,$b]);
verify($p[0]['global']===11600000&&$p[0]['total']===null&&$p[1]['total']===null,'no duplicar total con intereses ni inventar desglose');
$c=fixture('SERVICIO','CHURUBUSCO','PREVISION',100000,1,1,'CREDITO');
$p=svContratoPlan($folio,[$c]);verify($p[0]['total']===11600000&&$p[0]['interes']===1600000,'crédito individual concilia enganche y pagos');
foreach(['incompleto','importe','estatus','duplicado','folio'] as $case){
    $x=$a;$y=$b;
    if($case==='incompleto')$group=[$x];
    else{
        if($case==='importe')$y['fields']['Monto_Componente']=39999;
        if($case==='estatus')$y['fields']['field_1']='PENDIENTE COBRANZA';
        if($case==='duplicado')$y['fields']['Componente_Numero']=1;
        if($case==='folio')$y['fields']['Solicitud_Grupo']='SV-2026-999998';
        $group=[$x,$y];
    }
    $rejected=false;try{svContratoPlan($folio,$group);}catch(RuntimeException $e){$rejected=true;}
    verify($rejected,'rechazo de '.$case);
}
verify(svContratoDestinatarios(['otro@example.invalid','VENTAS.US@JUANPABLO.COM.MX'])===['otro@example.invalid','ventas.us@juanpablo.com.mx'],'preservar destinatarios y deduplicar captura');
verify(svContratoLetra(6000000)==='SESENTA MIL PESOS 00/100 M.N.','importe con letra');
$endpoint=file_get_contents(__DIR__.'/../../api/solicitud-venta/notificar-expediente-final.php');
verify(str_contains($endpoint,'svContratoAdjuntos($folio, $grupo)')&&str_contains($endpoint,'svContratoDestinatarios($destinatarios)'),'integración en expediente final');
