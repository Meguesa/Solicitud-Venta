<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$folio='SV-2026-999999';$dir=$argv[1]??sys_get_temp_dir().'/sv-contratos-qa';
if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('output dir');
$maps=svContratoMapas();
$counts=['AF_PREVISION'=>32,'AF_UI'=>33,'CH_PREVISION'=>27,'CH_UI'=>33,'LOTE'=>36,'TOTAL_SERVICE'=>31];
check(count($maps)===6&&array_sum(array_map(static fn($m)=>count($m['campos']),$maps))===192,'mapa V3 192 campos exactos (SHA-256)');
// Certificar el cambio de coordenadas contra el mapa original con hash validado.
$raw=file_get_contents(__DIR__.'/../../api/solicitud-venta/contratos-plantillas-v3.txt');
$original=[];$plantilla='';
foreach(explode("\n",trim($raw)) as $line){
    if(str_contains($line,'|')){[$plantilla,$pages]=explode('|',$line);$original[$plantilla]=['paginas'=>(int)$pages,'campos'=>[]];continue;}
    [$pg,$key,$x0,$y0,$x1,$y1,$size,$align,$flags]=explode(',',$line);
    $original[$plantilla]['campos'][]=[(int)$pg,$key,(float)$x0,(float)$y0,(float)$x1,(float)$y1,(float)$size,(int)$align,(int)$flags];
}
$esperados=['cliente_no'=>20.0,'solicitud_no'=>20.0,'proveedor'=>18.5,'cliente_nombre'=>18.5,'proveedor_declaracion'=>15.5,'nacionalidad'=>12.0,'correo'=>12.5,'telefono'=>12.5,'rfc'=>12.5,'calle'=>12.5,'numero'=>12.5,'colonia'=>12.5,'cp'=>12.5,'municipio'=>12.5,'estado'=>12.5,'subtotal'=>5.5,'iva'=>5.5,'intereses'=>5.5,'total'=>5.5,'letra'=>6.5,'ciudad_firma'=>-4.5,'estado_firma'=>-4.5,'dia_firma'=>-4.5,'mes_firma'=>-4.5,'ano_firma'=>-4.5];
foreach($original as $tpl=>$spec){
    check($maps[$tpl]['paginas']===$spec['paginas'],'paginas conservadas '.$tpl);
    foreach($spec['campos'] as $i=>$campo){
        $nuevo=$maps[$tpl]['campos'][$i];
        $dy=$tpl==='CH_PREVISION'?($esperados[$campo[1]]??0.0):0.0;
        $campo[3]=round($campo[3]+$dy,3);$campo[5]=round($campo[5]+$dy,3);
        if($campo!==$nuevo)throw new RuntimeException('Cambio de coordenada no autorizado '.$tpl.' '.$campo[1]);
    }
}
check(svContratoFechaPropuesta(new DateTimeImmutable('2026-12-15T02:30:00Z'))===['dia_firma'=>'14','mes_firma'=>'DICIEMBRE','ano_firma'=>'2026'],'fecha propuesta zona Monterrey');
function fixture(string $tipo,string $suc,string $op,int $i=1,int $n=1,int $monto=60000):array{
    global $folio;
    return ['id'=>(string)$i,'fields'=>['Title'=>$folio,'Solicitud_Grupo'=>$folio,'field_1'=>'APROBADA','VoBo_Estatus'=>'APROBADO','Cobranza_Estatus'=>'APROBADO','Componente_Numero'=>$i,'Componente_Total'=>$n,'Tipo_Componente'=>$tipo,'field_49'=>$suc,'field_47'=>$op,'field_62'=>'CONTADO','field_63'=>$monto,'Monto_Componente'=>$monto,'field_8'=>'ÁLVARO QA','field_9'=>'MUÑOZ PÉREZ','Cliente_Apellido_Paterno'=>'MUÑOZ','Cliente_Apellido_Materno'=>'PÉREZ','Cliente_Nacionalidad'=>'MEXICANA','field_10'=>'1985-06-15','field_11'=>41,'field_15'=>'CALLE FICTICIA','field_16'=>'25','field_17'=>'CENTRO','field_18'=>'MONTERREY','field_19'=>'NUEVO LEÓN','field_20'=>'64000','field_21'=>'8100000000','field_22'=>'prueba@example.invalid','field_6'=>'TEST850615AA1','field_41'=>'SUSTITUTO FICTICIO','field_52'=>'CREMACION','field_53'=>'ATAUD MADERA BASICO','field_55'=>'12 HORAS','field_89'=>'FINADO FICTICIO','field_90'=>'QA','Propiedad_Subtipo'=>'LOTE JARDIN','field_57'=>'ORO','field_58'=>'A','field_59'=>'10']];
}
$expected=[];
foreach([['SERVICIO','CHURUBUSCO','PREVISION','CH_PREVISION'],['SERVICIO','CHURUBUSCO','USO INMEDIATO','CH_UI'],['SERVICIO','AGUA FRÍA','PREVISION','AF_PREVISION'],['SERVICIO','APODACA','USO INMEDIATO','AF_UI'],['LOTE','PANTEON','PREVISION','LOTE'],['TOTAL SERVICE','PANTEON','PREVISION','TOTAL_SERVICE']] as [$tipo,$suc,$op,$template]){
    $r=svContratoPrepararCorreo($folio,[fixture($tipo,$suc,$op)]);
    check(count($r['adjuntos'])===1,'adjunto único '.$template);
    $a=$r['adjuntos'][0];
    check(str_contains($a['name'],$template)&&$a['size']===strlen($a['contenidoLocal']),'nombre y tamaño '.$template);
    check(count($maps[$template]['campos'])===$counts[$template],'campos '.$template);
    check(!str_contains(implode(' ',$r['avisos']),'subtotal')&&!str_contains(implode(' ',$r['avisos']),'iva'),'desglose contado '.$template);
    check(substr_count($a['contenidoLocal'],'/FT /Tx')===$counts[$template]&&substr_count($a['contenidoLocal'],'/MediaBox [0 0 612 1008]')===$maps[$template]['paginas'],'formulario Legal '.$template);
    file_put_contents($dir.'/'.$template.'.pdf',$a['contenidoLocal']);
    $expected[$template]=['pages'=>$maps[$template]['paginas'],'fields'=>$maps[$template]['campos']];
    if($template==='CH_PREVISION'){
        $expected[$template]['fechaPropuesta']=svContratoFechaPropuesta();
        check(str_contains($a['contenidoLocal'],'/PrintScaling /None'),'CH sin escalado automatico');
        check(str_contains(implode(' ',$r['avisos']),'Confirmar y completar lugar y fecha reales'),'fecha sugerida con advertencia');
    }
}
file_put_contents($dir.'/expected.json',json_encode($expected,JSON_THROW_ON_ERROR));
$a=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,2,60000);$b=fixture('LOTE','PANTEON','PREVISION',2,2,40000);
$a['fields']['field_63']=100000;
$p=svContratoPlan($folio,[$b,$a]);
check($p[0]['total']===6000000&&$p[1]['total']===4000000,'paquete contado distribuye precio');
check(count(svContratoPrepararCorreo($folio,[$a,$b])['adjuntos'])===2,'dos PDFs para paquete ordinario');
$a['fields']['field_62']='CREDITO';$a['fields']['field_64']=20000;$a['fields']['field_76']=100000;$a['fields']['field_82']=96000;
$p=svContratoPlan($folio,[$a,$b]);check($p[0]['total']===null&&$p[1]['total']===null,'sin prorrateo ficticio de crédito');
$a['fields']['Promocion_Nombre']='TOTAL SERVICE';$b['fields']['Promocion_Nombre']='TOTAL SERVICE';
$p=svContratoPlan($folio,[$a,$b]);check(count($p)===1&&$p[0]['plantilla']==='TOTAL_SERVICE'&&$p[0]['total']===11600000&&$p[0]['interes']===1600000,'Total Service explícito consolidado');
$c=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,1,100000);$c['fields']['field_62']='CREDITO';$c['fields']['field_64']=20000;$c['fields']['field_76']=100000;$c['fields']['field_82']=96000;
$p=svContratoPlan($folio,[$c]);check($p[0]['total']===11600000&&$p[0]['interes']===1600000,'crédito individual');
$c['fields']['field_82']=null;$p=svContratoPlan($folio,[$c]);check($p[0]['total']===null,'sin total inventado');
foreach(['PENDIENTE VOBO','PENDIENTE COBRANZA','CORRECCION'] as $status){
    $c['fields']['field_1']=$status;check(!svContratoPrepararCorreo($folio,[$c])['adjuntos'],'no emitir en '.$status);
}
$c=fixture('SERVICIO','CHURUBUSCO','PREVISION');$c['fields']['VoBo_Estatus']='CORRECCION';
check(!svContratoPrepararCorreo($folio,[$c])['adjuntos'],'rechaza VoBo contradictorio');
check(!svContratoPrepararCorreo($folio,[fixture('NICHO','PANTEON','PREVISION')])['adjuntos'],'nicho sin asignación certificada');
check(!svContratoPrepararCorreo($folio,[fixture('SERVICIO','','PREVISION')])['adjuntos'],'sucursal desconocida');
check(!svContratoPrepararCorreo($folio,[$a])['adjuntos'],'grupo incompleto');
$x=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,2,60000);$x['fields']['field_63']=100000;
check(!svContratoPrepararCorreo($folio,[$x,$x])['adjuntos'],'grupo duplicado');
$endpoint=file_get_contents(__DIR__.'/../../api/solicitud-venta/notificar-expediente-final.php');
check(str_contains($endpoint,'svContratoGrupoAprobado($folio, $grupo)')&&str_contains($endpoint,'svContratoPrepararCorreo($folio, $grupo, $corridaPdf)')&&str_contains($endpoint,"'contratosAvisos'"),'conexión de notificación final');
check(svContratoApariencia(str_repeat('W',300),20,8,6.3,0,0)===null,'no truncar dato extenso');
check(svContratoLetra(6000000)==='SESENTA MIL PESOS 00/100 M.N.','importe con letra');

$z=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,1,116000);
$v=svContratoValores($folio,svContratoPlan($folio,[$z])[0]);
check($v['subtotal']==='$100,000.00'&&$v['iva']==='$16,000.00'&&$v['intereses']==='$0.00'&&$v['total']==='$116,000.00','IVA incluido 16% contado');

function qaCorrida(array $header,array $rows,array $footer):string{
    // Minimal non-sensitive jsPDF-style text streams, exact lengths.
    $encode=static function(array $items):string{
        return implode("\n",array_map(static fn($s)=>'BT ('.str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s).') Tj ET',$items));
    };
    $table=['#','Fecha','Saldo inicial (sin IVA)','Abono capital','Interes','IVA','Pago','Saldo final'];
    $page1=$encode(array_merge($header,$table,$rows[0]));
    $page2=$encode(array_merge($table,array_merge(...array_slice($rows,1)),$footer));
    return "%PDF-1.3\n1 0 obj\n<< /Length ".strlen($page1)." >>\nstream\n".$page1."\nendstream\nendobj\n2 0 obj\n<< /Length ".strlen($page2)." >>\nstream\n".$page2."\nendstream\nendobj\n3 0 obj\n<< /Producer (jsPDF 2.5.1) >>\nendobj\n%%EOF";
}
$credit=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,1,116000);
$credit['fields']=array_replace($credit['fields'],['field_62'=>'CREDITO','field_64'=>23200,'field_76'=>116000,'field_78'=>92800,'field_79'=>12.5,'field_82'=>104400]);
$h=['VENTA CON FINANCIAMIENTO','Pago Inicial:','$23,200.00','Monto a financiar (con IVA):','$92,800.00','Monto a financiar (sin IVA):','$80,000.00','Tasa anual:','12.50%','Total (suma de pagos):','$104,400.00'];
$rows=[['1','01 ene 2027','$80,000.00','$40,000.00','$6,000.00','$7,360.00','$53,360.00','$40,000.00'],['2','01 feb 2027','$40,000.00','$40,000.00','$4,000.00','$7,040.00','$51,040.00','$0.00']];
$foot=['','TOTALES','','','$10,000.00','$14,400.00','$104,400.00',''];
$corrida=qaCorrida($h,$rows,$foot);
$d=svCorridaDesglose($corrida,$credit['fields']);
check($d===['subtotal'=>10000000,'iva'=>1760000,'intereses'=>1000000,'total'=>12760000],'crédito: intereses reales, IVA de pagos y enganche');
$v=svContratoValores($folio,svContratoPlan($folio,[$credit],$d)[0]);
check($v['subtotal']==='$100,000.00'&&$v['iva']==='$17,600.00'&&$v['intereses']==='$10,000.00'&&$v['total']==='$127,600.00','desglose aplicado al contrato');
$attachment=svContratoPrepararCorreo($folio,[$credit],$corrida);
check(count($attachment['adjuntos'])===1&&str_contains($attachment['adjuntos'][0]['name'],'CH_PREVISION'),'crédito: adjunto correcto al correo');
file_put_contents($dir.'/CH_PREVISION_CREDITO.pdf',$attachment['adjuntos'][0]['contenidoLocal']);
$bad=$credit;$bad['fields']['field_82']=104401;
check(str_contains(implode(' ' ,svContratoPrepararCorreo($folio,[$bad],$corrida)['avisos']),'No se confirmó el desglose'),'corrida discordante no inventa IVA');
$badFoot=$foot;$badFoot[4]='$10,001.00';
try{svCorridaDesglose(qaCorrida($h,$rows,$badFoot),$credit['fields']);throw new LogicException('Debió rechazar totales alterados.');}catch(RuntimeException $e){check(true,'totales discordantes bloqueados');}
$rejected=$credit;$rejected['fields']['field_1']='CORRECCION';$rejected['fields']['Cobranza_Estatus']='CORRECCION';
check(!svContratoPrepararCorreo($folio,[$rejected],$corrida)['adjuntos'],'ningún PDF final mientras está rechazada');
