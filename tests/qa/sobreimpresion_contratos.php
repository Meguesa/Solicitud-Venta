<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/contratos-procap.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$folio='SV-2026-999999';$dir=$argv[1]??sys_get_temp_dir().'/sv-contratos-qa';
if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('output dir');
$maps=svContratoMapas();
$counts=['AF_PREVISION'=>32,'AF_UI'=>33,'CH_PREVISION'=>27,'CH_UI'=>33,'LOTE'=>36,'TOTAL_SERVICE'=>31];
check(count($maps)===6&&array_sum(array_map(static fn($m)=>count($m['campos']),$maps))===192,'mapa V3 192 campos exactos (SHA-256)');
$mapaCalibrado=file_get_contents(__DIR__.'/../../api/solicitud-venta/contratos-plantillas-v3.txt');
$restoMapas=substr($mapaCalibrado,0,strpos($mapaCalibrado,'CH_UI|2')).substr($mapaCalibrado,strpos($mapaCalibrado,'LOTE|2'));
check(hash('sha256',$restoMapas)==='1efa7858ad37c1110198ce765c472705dc30d834defc882a198e8a117f8c0deb','otras cinco plantillas intactas byte a byte');
function fixture(string $tipo,string $suc,string $op,int $i=1,int $n=1,int $monto=60000):array{
    global $folio;
    return ['id'=>(string)$i,'fields'=>['Title'=>$folio,'Solicitud_Grupo'=>$folio,'field_1'=>'APROBADA','VoBo_Estatus'=>'APROBADO','Cobranza_Estatus'=>'APROBADO','Cobranza_Fecha'=>'2026-12-15T02:30:00Z','Componente_Numero'=>$i,'Componente_Total'=>$n,'Tipo_Componente'=>$tipo,'field_49'=>$suc,'field_47'=>$op,'field_62'=>'CONTADO','field_63'=>$monto,'Monto_Componente'=>$monto,'field_8'=>'ÁLVARO QA','field_9'=>'MUÑOZ PÉREZ','Cliente_Apellido_Paterno'=>'MUÑOZ','Cliente_Apellido_Materno'=>'PÉREZ','Cliente_Nacionalidad'=>'MEXICANA','field_10'=>'1985-06-15','field_11'=>41,'field_15'=>'CALLE FICTICIA','field_16'=>'25','field_17'=>'CENTRO','field_18'=>'MONTERREY','field_19'=>'NUEVO LEÓN','field_20'=>'64000','field_21'=>'8100000000','field_22'=>'prueba@example.invalid','field_6'=>'TEST850615AA1','field_41'=>'SUSTITUTO FICTICIO','field_4'=>$tipo==='LOTE'?'ORO-10-A':'VC-ATMADLX-'.(9000+$i),'field_52'=>'CREMACION','field_53'=>'ATAUD MADERA DE LUJO','field_55'=>'12 HORAS','field_89'=>'FINADO FICTICIO','field_90'=>'QA','Propiedad_Subtipo'=>'LOTE JARDIN','field_57'=>'ORO','field_58'=>'A','field_59'=>'10','field_60'=>$tipo==='LOTE'?'ORO-10-A':'']];
}
$expected=[];
foreach([['SERVICIO','CHURUBUSCO','PREVISION','CH_PREVISION'],['SERVICIO','CHURUBUSCO','USO INMEDIATO','CH_UI'],['SERVICIO','AGUA FRÍA','PREVISION','AF_PREVISION'],['SERVICIO','APODACA','USO INMEDIATO','AF_UI'],['LOTE','PANTEON','PREVISION','LOTE'],['TOTAL SERVICE','PANTEON','PREVISION','TOTAL_SERVICE']] as [$tipo,$suc,$op,$template]){
    $r=svContratoPrepararCorreo($folio,[fixture($tipo,$suc,$op)]);
    check(count($r['adjuntos'])===1,'adjunto único '.$template);
    $a=$r['adjuntos'][0];
    $nombres=['CH_PREVISION'=>'CHURUBUSCO_PREVISION','CH_UI'=>'CHURUBUSCO_UI','AF_PREVISION'=>'AGUA_FRIA_PREVISION','AF_UI'=>'AGUA_FRIA_UI','LOTE'=>'LOTE','TOTAL_SERVICE'=>'TOTAL_SERVICE'];
    check($a['name']==='SOBREIMPRESION_'.$folio.'_01_'.$nombres[$template].'.pdf'&&$a['size']===strlen($a['contenidoLocal'])&&$a['plantilla']===$template,'nombre legible y tamaño '.$template);
    check(count($maps[$template]['campos'])===$counts[$template],'campos '.$template);
    check(!str_contains(implode(' ',$r['avisos']),'subtotal')&&!str_contains(implode(' ',$r['avisos']),'iva'),'desglose contado '.$template);
    check(substr_count($a['contenidoLocal'],'/FT /Tx')===$counts[$template]&&substr_count($a['contenidoLocal'],'/MediaBox [0 0 612 1008]')===$maps[$template]['paginas'],'formulario Legal '.$template);
    file_put_contents($dir.'/'.$template.'.pdf',$a['contenidoLocal']);
    $preview=svContratoPrepararCorreo($folio,[fixture($tipo,$suc,$op)],null,false,true)['adjuntos'][0];
    check($preview['contenidoLocal']===$a['contenidoLocal'],'vista integrada no modifica bytes de impresión '.$template);
    check(count($preview['vista'])===$maps[$template]['paginas'],'vista integrada páginas exactas '.$template);
    $visible=0;foreach($preview['vista'] as $pg=>$lines)foreach($lines as $line){
        if(!is_string($line['texto'])||$line['texto']===''||$line['x']<0||$line['x']+$line['width']>612.5||$line['y']<0||$line['y']>1008||$line['size']<4.4)throw new RuntimeException('Vista fuera de coordenadas '.$template);
        $visible++;
    }
    check($visible>0,'vista integrada contiene los datos reales del formulario '.$template);
    $fechaEsperada=['dia_firma'=>'14','mes_firma'=>$template==='CH_UI'?'12':'DICIEMBRE','ano_firma'=>'2026'];
    check(svContratoFechaAprobacionFinal(fixture($tipo,$suc,$op)['fields'],$template)===$fechaEsperada,'fecha final de Cobranza en Monterrey '.$template);
    $lineasFecha=[];foreach($preview['vista'] as $pageLines)foreach($pageLines as $line)$lineasFecha[$line['campo']]=$line['texto'];
    foreach($fechaEsperada as $campo=>$valor)check(($lineasFecha[$campo]??'')===$valor,'fecha en visualización con fondo '.$template.' '.$campo);
    // Los datos notariales y de firma confirmados son únicos para todos los
    // formatos; nunca confundir el lugar de firma con el domicilio del cliente.
    $fijos=['escritura_fecha'=>'9-mayo-2018','notario'=>'Gustavo Escamilla Flores','notario_no'=>'No. 26',
        'ciudad_firma'=>'Monterrey','estado_firma'=>'Nuevo Leon'];
    $casoDomicilio=fixture($tipo,$suc,$op);
    $casoDomicilio['fields']['field_18']='GUADALAJARA';
    $casoDomicilio['fields']['field_19']='JALISCO';
    $valoresFijos=svContratoValores($folio,svContratoPlan($folio,[$casoDomicilio])[0]);
    check($valoresFijos['municipio']==='GUADALAJARA'&&$valoresFijos['estado']==='JALISCO','domicilio independiente del lugar de firma '.$template);
    $camposDelFormato=array_column($maps[$template]['campos'],1);
    foreach($fijos as $campo=>$valor){
        check($valoresFijos[$campo]===$valor,'dato fijo contractual '.$template.' '.$campo);
        if(in_array($campo,$camposDelFormato,true))check(($lineasFecha[$campo]??null)===$valor,'dato fijo visible '.$template.' '.$campo);
        else check(!isset($lineasFecha[$campo]),'no inventar campo ajeno al formato '.$template.' '.$campo);
    }
    check(($valoresFijos['escritura']??'')==='','número de escritura no proporcionado '.$template);
    $expected[$template]=['pages'=>$maps[$template]['paginas'],'fields'=>$maps[$template]['campos'],'referencia'=>$tipo==='SERVICIO'?'VC-ATMADLX-9001':($tipo==='LOTE'?'ORO-10-A':''),'fechaAprobacion'=>$fechaEsperada];
}
// Calibración exclusivamente opt-in: no modificar ninguna plantilla oficial.
$original=svContratoPrepararCorreo($folio,[fixture('SERVICIO','CHURUBUSCO','PREVISION')]);
$prueba=svContratoPrepararCorreo($folio,[fixture('SERVICIO','CHURUBUSCO','PREVISION')],null,true);
check(count($prueba['adjuntos'])===1&&$prueba['adjuntos'][0]['name']==='PRUEBA_ALINEACION_'.$folio.'_01_CHURUBUSCO_PREVISION.pdf','prueba CH identificada sin confundir contrato oficial');
check($prueba['adjuntos'][0]['contenidoLocal']!==$original['adjuntos'][0]['contenidoLocal']&&str_contains($prueba['adjuntos'][0]['contenidoLocal'],'/PrintScaling /None'),'ajuste preliminar distinto y sin escalado');
check(svContratoPrepararCorreo($folio,[fixture('SERVICIO','CHURUBUSCO','PREVISION')])===$original,'generación oficial sin cambios después de prueba');
$previewPrueba=svContratoPrepararCorreo($folio,[fixture('SERVICIO','CHURUBUSCO','PREVISION')],null,true,true)['adjuntos'][0];
check($previewPrueba['contenidoLocal']===$prueba['adjuntos'][0]['contenidoLocal']&&count($previewPrueba['vista'])===4,'vista calibrada coincide con PDF de prueba independiente');
check(!svContratoPrepararCorreo($folio,[fixture('SERVICIO','CHURUBUSCO','USO INMEDIATO')],null,true)['adjuntos'],'prueba no aplica a CH UI');
file_put_contents($dir.'/CH_PREVISION_PRUEBA_ALINEACION.pdf',$prueba['adjuntos'][0]['contenidoLocal']);
file_put_contents($dir.'/expected.json',json_encode($expected,JSON_THROW_ON_ERROR));
// Expediente legado: apellidos guardados por separado en el estado original
// pero únicamente unidos en SharePoint. Datos sintéticos, no de clientes.
$legado=fixture('SERVICIO','AGUA FRIA','PREVISION');
$legado['fields']['field_9']='DE LA CRUZ DEL RIO';
unset($legado['fields']['Cliente_Apellido_Paterno'],$legado['fields']['Cliente_Apellido_Materno']);
$legado['fields']['Cliente_Telefono']='N/A';
$estado=['version'=>2,'folio'=>$folio,'itemId'=>$legado['id'],'estado'=>['controles'=>[
    'clienteNombres'=>['tipo'=>'value','valor'=>'ÁLVARO QA'],
    'clienteApellidoPaterno'=>['tipo'=>'value','valor'=>'DE LA CRUZ'],
    'clienteApellidoMaterno'=>['tipo'=>'value','valor'=>'DEL RIO'],
]]];
$enriched=svContratoEnriquecerEstado($folio,[$legado],$estado);
$datos=svContratoValores($folio,svContratoPlan($folio,$enriched)[0]);
check($datos['paterno']==='DE LA CRUZ'&&$datos['materno']==='DEL RIO','apellidos compuestos exactos de estado original');
check($datos['telefono']==='8100000000','teléfono N/A no desplaza celular aprobado');
check($datos['cliente_nombre']==='ÁLVARO QA DE LA CRUZ DEL RIO','nombre completo aprobado no cambia');
$vistaLegado=svContratoPrepararCorreo($folio,$enriched,null,false,true);
$view=$vistaLegado['adjuntos'][0];$allLines=array_merge(...array_values($view['vista']));
foreach(['paterno'=>'DE LA CRUZ','materno'=>'DEL RIO','telefono'=>'8100000000'] as $k=>$v){
    check(count(array_filter($allLines,static fn($l)=>$l['campo']===$k&&$l['texto']===$v))===1,'campo en vista integrada '.$k);
    check(!in_array($k,array_column($view['camposPendientes'],'campo'),true),'campo no figura pendiente '.$k);
}
foreach(['beneficiario_1','beneficiario_2','entre_calles'] as $k)
    check(in_array($k,array_column($view['camposPendientes'],'campo'),true),'sin inventar dato no capturado '.$k);
// Si falta la fecha de Cobranza, no sustituirla por captura ni Vo.Bo. Comercial.
$sinFecha=fixture('SERVICIO','CHURUBUSCO','PREVISION');
unset($sinFecha['fields']['Cobranza_Fecha']);
$sinFecha['fields']['VoBo_Fecha']='2026-12-12T15:00:00Z';
$sinFecha['fields']['field_2']='2026-12-10';
$sinFechaValues=svContratoValores($folio,svContratoPlan($folio,[$sinFecha])[0]);
foreach(['dia_firma','mes_firma','ano_firma'] as $k)check(!array_key_exists($k,$sinFechaValues),'sin fecha confirmada no inventar '.$k);
$sinFechaPdf=svContratoPrepararCorreo($folio,[$sinFecha],null,false,true)['adjuntos'][0];
foreach(['dia_firma','mes_firma','ano_firma'] as $k)check(in_array($k,array_column($sinFechaPdf['camposPendientes'],'campo'),true),'fecha faltante visible como pendiente '.$k);
check(str_contains(implode(' ',svContratoPrepararCorreo($folio,[$sinFecha])['avisos']),'aprobación final de Cobranza'),'aviso de fecha faltante');
$invalida=fixture('SERVICIO','CHURUBUSCO','PREVISION')['fields'];
foreach(['2026-02-30T10:00:00Z','2026-12-15T25:00:00Z','ayer','2026-12-15T02:30:00'] as $bad){
    $invalida['Cobranza_Fecha']=$bad;
    check(svContratoFechaAprobacionFinal($invalida,'CH_PREVISION')===[],'fecha inválida rechazada');
}
$invalida['Cobranza_Fecha']='2027-01-01T01:00:00Z';
check(svContratoFechaAprobacionFinal($invalida,'LOTE')===['dia_firma'=>'31','mes_firma'=>'DICIEMBRE','ano_firma'=>'2026'],'conversión de año a Monterrey');
$invalida['Cobranza_Fecha']='2026-12-15';$invalida['Cobranza_Estatus']='CORRECCION';
check(svContratoFechaAprobacionFinal($invalida,'CH_PREVISION')===[],'no usar fecha de devolución');
$invalida['Cobranza_Estatus']='APROBADO';$invalida['field_1']='CORRECCION';
check(svContratoFechaAprobacionFinal($invalida,'CH_PREVISION')===[],'no usar fecha si la solicitud no está aprobada');
foreach($maps as $tpl=>$map){
    $f=fixture('SERVICIO','CHURUBUSCO','PREVISION')['fields'];
    for($month=1;$month<=12;$month++){
        $f['Cobranza_Fecha']=sprintf('2026-%02d-28T18:00:00Z',$month);
        $date=svContratoFechaAprobacionFinal($f,$tpl);
        foreach($map['campos'] as [$pg,$key,$x0,$y0,$x1,$y1,$size,$align,$flags]){
            if(!in_array($key,['dia_firma','mes_firma','ano_firma'],true))continue;
            check(isset($date[$key])&&svContratoApariencia($date[$key],$x1-$x0,$y1-$y0,$size,$align,$flags)!==null,'fecha cabe '.$tpl.' '.$key.' mes '.$month);
        }
    }
}
foreach(['folio'=>'SV-2026-111111','itemId'=>'98765'] as $k=>$v)
    check(svContratoEnriquecerEstado($folio,[$legado],array_replace($estado,[$k=>$v]))===[$legado],'rechazar estado ajeno '.$k);
$wrong=$estado;$wrong['estado']['controles']['clienteApellidoMaterno']['valor']='OTRO';
check(svContratoEnriquecerEstado($folio,[$legado],$wrong)===[$legado],'rechazar apellidos discordantes');
$wrong=$legado;$wrong['fields']['Cliente_Apellido_Paterno']='OTRO';
check(svContratoEnriquecerEstado($folio,[$wrong],$estado)===[$wrong],'no sobrescribir apellido explícito aprobado');
// Datos ya capturados: recuperar columnas opcionales del expediente
// corroborado sin pedir datos adicionales ni cambiar el registro aprobado.
$datosGuardados=$estado;
$datosGuardados['estado']['controles']['clienteNacionalidad']=['tipo'=>'value','valor'=>'MEXICANA'];
$datosGuardados['estado']['controles']['clienteTelefono']=['tipo'=>'value','valor'=>'8181112222'];
$legadoExtra=$legado;
unset($legadoExtra['fields']['Cliente_Nacionalidad'],$legadoExtra['fields']['Cliente_Telefono']);
$extra=svContratoEnriquecerEstado($folio,[$legadoExtra],$datosGuardados);
check($extra[0]['fields']['Cliente_Nacionalidad']==='MEXICANA'&&$extra[0]['fields']['Cliente_Telefono']==='8181112222','recuperar datos de captura existente sin formulario adicional');
check(!isset($legadoExtra['fields']['Cliente_Telefono']),'registro fuente sin modificaciones');
$legadoExtra['fields']['Cliente_Nacionalidad']='EXTRANJERA';
$legadoExtra['fields']['Cliente_Telefono']='N/A';
$extra=svContratoEnriquecerEstado($folio,[$legadoExtra],$datosGuardados);
check($extra[0]['fields']['Cliente_Nacionalidad']==='EXTRANJERA'&&$extra[0]['fields']['Cliente_Telefono']==='N/A','no reemplazar valores explícitos aprobados por estado anterior');
check(svContratoTelefono($extra[0]['fields'])==='8100000000','celular automático si teléfono aprobado no aplica');
$phone=$legado['fields'];$phone['Cliente_Telefono']='8181234567';
check(svContratoTelefono($phone)==='8181234567','conservar teléfono fijo válido');
$phone['field_21']='N/A';$phone['Cliente_Telefono']='NO APLICA';
check(svContratoTelefono($phone)==='','no imprimir datos de teléfono inexistentes');
$refA=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,2,60000);
$refB=fixture('SERVICIO','AGUA FRIA','PREVISION',2,2,40000);
$refA['fields']['field_63']=100000;
$refPlan=svContratoPlan($folio,[$refB,$refA]);
check(svContratoValores($folio,$refPlan[0])['cliente_no']==='VC-ATMADLX-9001'&&svContratoValores($folio,$refPlan[1])['cliente_no']==='VC-ATMADLX-9002','No. Contratante de cada componente, no del principal');
$sinRef=fixture('SERVICIO','CHURUBUSCO','PREVISION');unset($sinRef['fields']['field_4']);
check(svContratoValores($folio,svContratoPlan($folio,[$sinRef])[0])['cliente_no']==='','referencia faltante queda editable, sin inventar');
$legacy=fixture('SERVICIO','CHURUBUSCO','PREVISION');$legacy['fields']['field_4']='VC-ATMADLU-9001';
check(svContratoValores($folio,svContratoPlan($folio,[$legacy])[0])['cliente_no']==='VC-ATMADLU-9001','no alterar referencia aprobada');
check(str_contains(implode(' ',svContratoPrepararCorreo($folio,[$legacy])['avisos']),'referencia histórica ATMADLU'),'advertencia de referencia histórica');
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
check($v['subtotal']==='$100,000.00'&&$v['iva']==='$16,000.00'&&$v['intereses']==='$11,600.00'&&$v['total']==='$127,600.00','desglose aplicado al contrato');
$attachment=svContratoPrepararCorreo($folio,[$credit],$corrida);
check(count($attachment['adjuntos'])===1&&str_contains($attachment['adjuntos'][0]['name'],'CHURUBUSCO_PREVISION'),'crédito: adjunto correcto al correo');
file_put_contents($dir.'/CH_PREVISION_CREDITO.pdf',$attachment['adjuntos'][0]['contenidoLocal']);
$bad=$credit;$bad['fields']['field_82']=104401;
check(str_contains(implode(' ' ,svContratoPrepararCorreo($folio,[$bad],$corrida)['avisos']),'No se confirmó el desglose'),'corrida discordante no inventa IVA');
$badFoot=$foot;$badFoot[4]='$10,001.00';
try{svCorridaDesglose(qaCorrida($h,$rows,$badFoot),$credit['fields']);throw new LogicException('Debió rechazar totales alterados.');}catch(RuntimeException $e){check(true,'totales discordantes bloqueados');}
$rejected=$credit;$rejected['fields']['field_1']='CORRECCION';$rejected['fields']['Cobranza_Estatus']='CORRECCION';
check(!svContratoPrepararCorreo($folio,[$rejected],$corrida)['adjuntos'],'ningún PDF final mientras está rechazada');


// Caso de control económico SV-2026-000071, sin datos personales.
// Fila principal $137,800; lote $108,000 y servicio AF $29,800.
// Condiciones verificadas en SharePoint: tasa 14.92%, 48 meses, cero enganche/anualidades.
$controlA=fixture('LOTE','PARQUE','PREVISION',1,2,108000);
$controlB=fixture('SERVICIO','AGUA FRIA','PREVISION',2,2,29800);
$controlA['fields']=array_replace($controlA['fields'],['field_62'=>'CREDITO','field_63'=>137800,
    'field_64'=>0,'field_66'=>48,'field_73'=>48,'field_75'=>'2026-12-09T06:00:00Z','field_76'=>137800,
    'field_78'=>137800,'field_79'=>14.92,'field_80'=>'MENSUAL','field_81'=>0,'field_82'=>183815.59]);
$controlA['fields']=array_replace($controlA['fields'],['field_4'=>'ORO-831-Q','field_60'=>'ORO-831-Q','field_57'=>'ORO','field_58'=>'Q','field_59'=>'831']);
$controlB['fields']['field_62']='CREDITO';$controlB['fields']['field_4']='VI-ATMETBA-4409';
check(svContratoCorridaIndividual(13780000,0,48,14.92)['total']===18381559,'SV-2026-000071 reproduce monto global');
check(svContratoCorridaIndividual(10800000,0,48,14.92)['total']===14406464,'SV-2026-000071 corrida individual lote');
check(svContratoCorridaIndividual(2980000,0,48,14.92)['total']===3975132,'SV-2026-000071 corrida individual servicio');
$controlPlan=svContratoPlan($folio,[$controlB,$controlA]);
check(count($controlPlan)===2&&array_sum(array_column($controlPlan,'total'))===18381559,'SV-2026-000071 suma exacta');
check($controlPlan[0]['desglose']===['subtotal'=>9310345,'iva'=>1489655,'intereses'=>3606435,'total'=>14406435],'SV-2026-000071 lote cuatro importes');
check($controlPlan[1]['desglose']===['subtotal'=>2568966,'iva'=>411034,'intereses'=>995124,'total'=>3975124],'SV-2026-000071 servicio cuatro importes');
check($controlPlan[0]['ajusteIntereses']===-29&&$controlPlan[1]['ajusteIntereses']===-8,'SV-2026-000071 ajuste exacto 37 centavos');
$control=svContratoPrepararCorreo($folio,[$controlA,$controlB],null,false,true);
check(count($control['adjuntos'])===2,'SV-2026-000071 dos adjuntos');
foreach($control['adjuntos'] as $i=>$a){
    $values=[];foreach($a['vista'] as $lines)foreach($lines as $line)$values[$line['campo']]=$line['texto'];
    check(($values['cliente_no']??'')===($i===0?'ORO-831-Q':'VI-ATMETBA-4409'),'SV-2026-000071 referencia propia '.$a['plantilla']);
    foreach($controlPlan[$i]['desglose'] as $campo=>$valor)check(($values[$campo]??null)===svContratoMoneda($valor),'SV-2026-000071 vista '.$a['plantilla'].' '.$campo);
    check(($values['letra']??'')===svContratoLetra($controlPlan[$i]['total']),'SV-2026-000071 total con letra '.$a['plantilla']);
    file_put_contents($dir.'/CONTROL_000071_'.$a['plantilla'].'.pdf',$a['contenidoLocal']);
}
$alterado=$controlA;$alterado['fields']['field_82']=183815.60;
check(!svContratoPrepararCorreo($folio,[$alterado,$controlB])['adjuntos'],'global discordante por un centavo bloquea emisión');
$sinTasa=$controlA;unset($sinTasa['fields']['field_79']);
check(!svContratoPrepararCorreo($folio,[$sinTasa,$controlB])['adjuntos'],'sin condiciones verificadas no emitir contratos financiados');
$sinAnual=$controlA;$sinAnual['fields']['field_81']=1;
check(!svContratoPrepararCorreo($folio,[$sinAnual,$controlB])['adjuntos'],'anualidad sin detalle bloquea emisión');
check(svContratoRepartirCentavos(37,[1=>3606464,2=>995132])===[1=>29,2=>8],'distribución exacta de 37 centavos');
check(svContratoRepartirCentavos(2,[1=>1,2=>1,3=>1])===[1=>1,2=>1,3=>0],'empate determinista tres componentes');
check(svContratoRepartirCentavos(100000000000,[1=>99999999999,2=>1])===[1=>99999999999,2=>1],'reparto sin desbordamiento de enteros');
$msiA=$controlA;$msiA['fields']['field_79']=0;$msiA['fields']['field_73']=1;$msiA['fields']['field_66']=1;
$msiA['fields']['field_82']=137800;
$msi=svContratoPlan($folio,[$msiA,$controlB]);check(array_column($msi,'interes')===[0,0]&&array_sum(array_column($msi,'total'))===13780000,'MSI sin intereses artificiales');
$msiA['fields']['field_82']=137800.01;
check(!svContratoPrepararCorreo($folio,[$msiA,$controlB])['adjuntos'],'MSI con total incompatible no crea interés');
check(svContratoCorridaIndividual(11600000,2320000,24,12,1160000,[13])['total']===12812689,'motor anualidad coincide con calculadora');
check(svContratoCorridaIndividual(6960000,1392000,24,12,696000,[13])['total']===7687621,'anualidad individual 60%');
check(svContratoCorridaIndividual(4640000,928000,24,12,464000,[13])['total']===5125068,'anualidad individual 40%');
$threeA=fixture('LOTE','PARQUE','PREVISION',1,3,58000);$threeB=fixture('SERVICIO','CHURUBUSCO','PREVISION',2,3,29000);$threeC=fixture('SERVICIO','AGUA FRIA','PREVISION',3,3,29000);
$threeA['fields']=array_replace($threeA['fields'],['field_62'=>'CREDITO','field_63'=>116000,'field_64'=>23200,'field_66'=>12,'field_73'=>12,'field_76'=>116000,'field_78'=>92800,'field_79'=>12,'field_80'=>'MENSUAL','field_81'=>0,'field_82'=>98941.96]);
$three=svContratoPlan($folio,[$threeC,$threeA,$threeB]);
check(count($three)===3&&array_sum(array_column($three,'total'))===12214196,'tres componentes concilian enganche y financiamiento');
echo "PASS CONTROL SV-2026-000071: 144064.35 + 39751.24 = 183815.59; diferencia 0.00\n";


// Referencia exacta de Parque, sin rellenar ni reformatear.
$lote=fixture('LOTE','PARQUE','PREVISION');
$lote['fields']=array_replace($lote['fields'],['field_4'=>'PLATINO-001-A','field_60'=>'PLATINO-001-A','field_57'=>'PLATINO','field_58'=>'A','field_59'=>'001']);
check(svContratoValores($folio,svContratoPlan($folio,[$lote])[0])['cliente_no']==='PLATINO-001-A','lote conserva ceros iniciales');
$legacyLote=$lote;unset($legacyLote['fields']['field_60']);
check(svContratoValores($folio,svContratoPlan($folio,[$legacyLote])[0])['cliente_no']==='PLATINO-001-A','lote legado referencia field_4 corroborada');
$soloClave=$lote;unset($soloClave['fields']['field_4']);
check(svContratoValores($folio,svContratoPlan($folio,[$soloClave])[0])['cliente_no']==='PLATINO-001-A','lote clave de propiedad sin field_4');
$conflicto=$lote;$conflicto['fields']['field_4']='PLATINO-002-A';
check(svContratoValores($folio,svContratoPlan($folio,[$conflicto])[0])['cliente_no']==='','lote referencias discordantes no se imprimen');
check(str_contains(implode(' ',svContratoPrepararCorreo($folio,[$conflicto])['avisos']),'referencia de Parque ausente o discordante'),'lote conflicto advertido');
$ubicacion=$lote;$ubicacion['fields']['field_58']='B';
check(svContratoValores($folio,svContratoPlan($folio,[$ubicacion])[0])['cliente_no']==='','lote referencia incompatible con manzana');
$sinClave=$lote;unset($sinClave['fields']['field_4'],$sinClave['fields']['field_60']);
check(svContratoValores($folio,svContratoPlan($folio,[$sinClave])[0])['cliente_no']==='','lote sin referencia no inventar');
$legacyLote['fields']['field_4']='VC-ATMADLX-9001';
check(svContratoValores($folio,svContratoPlan($folio,[$legacyLote])[0])['cliente_no']==='','lote no admite clave de servicio');
$multipleA=fixture('SERVICIO','AGUA FRIA','PREVISION',1,2,60000);
$multipleB=fixture('LOTE','PARQUE','PREVISION',2,2,40000);
$multipleA['fields']['field_63']=100000;
$multipleB['fields']=array_replace($multipleB['fields'],['field_4'=>'PLATINO-1745-A2','field_60'=>'PLATINO-1745-A2','field_57'=>'PLATINO','field_58'=>'A2','field_59'=>'1745']);
$multi=svContratoPlan($folio,[$multipleB,$multipleA]);
check(svContratoValores($folio,$multi[0])['cliente_no']==='VC-ATMADLX-9001'&&svContratoValores($folio,$multi[1])['cliente_no']==='PLATINO-1745-A2','referencia del lote secundario no confunde componente principal');

// Regresión de emisión completa: no basta conciliar el plan; generar N PDFs
// y comprobar que cada vista coincide con su propio archivo de impresión.
$cuatroA=fixture('SERVICIO','CHURUBUSCO','PREVISION',1,4,40000);
$cuatroB=fixture('LOTE','PARQUE','PREVISION',2,4,30000);
$cuatroC=fixture('SERVICIO','AGUA FRIA','PREVISION',3,4,20000);
$cuatroD=fixture('SERVICIO','CHURUBUSCO','PREVISION',4,4,10000);
$cuatroA['fields']=array_replace($cuatroA['fields'],['field_62'=>'CREDITO','field_63'=>100000,'field_64'=>20000,
    'field_66'=>12,'field_73'=>12,'field_76'=>100000,'field_78'=>80000,'field_79'=>12,'field_80'=>'MENSUAL','field_81'=>0,'field_82'=>85294.85]);
foreach([
    [3,[$threeC,$threeA,$threeB],12214196,[6107095,3053550,3053551]],
    [4,[$cuatroD,$cuatroB,$cuatroA,$cuatroC],10529485,[4211792,3158847,2105896,1052950]],
] as [$n,$group,$global,$totales]){
    // En SharePoint la fila principal contiene el total de la venta.
    // Los componentes adicionales incluso pueden repetir ese importe.
    $groupTotal=0;
    foreach($group as $item)if($item['fields']['Componente_Numero']===1)$groupTotal=$item['fields']['field_63'];
    foreach($group as &$item){
        $item['fields']['field_62']='CREDITO';
        $item['fields']['field_63']=$groupTotal;
    }
    unset($item);
    $plan=svContratoPlan($folio,$group);
    check(array_column($plan,'total')===$totales&&array_sum($totales)===$global,'crédito '.$n.' componentes, totales individuales al centavo');
    $print=svContratoPrepararCorreo($folio,$group);
    $view=svContratoPrepararCorreo($folio,$group,null,false,true);
    check(count($print['adjuntos'])===$n&&count($view['adjuntos'])===$n,'crédito '.$n.' PDFs independientes');
    foreach($print['adjuntos'] as $i=>$adjunto){
        check($adjunto['numero']===$i+1&&$adjunto['contenidoLocal']===$view['adjuntos'][$i]['contenidoLocal'],'PDF y vista idénticos '.$n.'/'.($i+1));
        $lineas=[];foreach($view['adjuntos'][$i]['vista'] as $lines)foreach($lines as $line)$lineas[$line['campo']]=$line['texto'];
        foreach($plan[$i]['desglose'] as $campo=>$valor)check(($lineas[$campo]??'')===svContratoMoneda($valor),'importe propio '.$n.'/'.($i+1).' '.$campo);
        check(($lineas['letra']??'')===svContratoLetra($totales[$i]),'letra individual '.$n.'/'.($i+1));
        file_put_contents($dir.'/MULTI_'.$n.'_'.($i+1).'.pdf',$adjunto['contenidoLocal']);
    }
}

// Cada campo de AF_UI debe renderear e imprimirse, incluso los campos cuya
// información todavía no está disponible en una solicitud real.
$valoresAFUI=[];
foreach($maps['AF_UI']['campos'] as $i=>$c)$valoresAFUI[$c[1]]=sprintf('Q%02d',$i+1);
$pruebaAFUI=svContratoRenderMapa('AF_UI',$valoresAFUI,false,true);
check(!$pruebaAFUI['pendientes']&&array_sum(array_map('count',$pruebaAFUI['vista']))===33,'AF_UI 33 campos visibles con datos ficticios');
file_put_contents($dir.'/AF_UI_33_CAMPOS_QA.pdf',$pruebaAFUI['pdf']);

// CH_UI 1025 V4: valores ficticios exclusivamente para contrastar las líneas base del PDF aportado.
$valoresCHUI=[
    'cliente_no'=>'QA-990003',
    'solicitud_no'=>'SV-2026-990003',
    'proveedor'=>'Ana Ríos Demo',
    'cliente_nombre'=>'Elena Luna Prueba',
    'proveedor_declaracion'=>'Ana Ríos Demo',
    'escritura'=>'24,680',
    'escritura_fecha'=>'12/01/2024',
    'notario'=>'Mario Sol Demo',
    'notario_no'=>'42',
    'nacionalidad'=>'Mexicana',
    'correo'=>'elena@example.com',
    'telefono'=>'000 000 0000',
    'rfc'=>'XAXX010101000',
    'calle'=>'Paseo de Prueba',
    'numero'=>'125',
    'colonia'=>'Colonia Demo',
    'cp'=>'00000',
    'municipio'=>'Monterrey',
    'estado'=>'Nuevo León',
    'finado'=>'David Luna Demo',
    'hora_servicio'=>'14:30',
    'fecha_servicio'=>'28/12/2026',
    'subtotal'=>'$25,000.00',
    'iva'=>'$4,000.00',
    'total'=>'$29,000.00',
    'letra'=>'VEINTINUEVE MIL PESOS 00/100 M.N.',
    'ciudad_firma'=>'Monterrey',
    'estado_firma'=>'Nuevo León',
    'dia_firma'=>'16',
    'mes_firma'=>'12',
    'ano_firma'=>'2026',
    'nombre_proveedor_firma'=>'Ana Ríos Demo',
    'nombre_cliente_firma'=>'Elena Luna Prueba',
];
$pruebaCHUI=svContratoRenderMapa('CH_UI',$valoresCHUI,false,true);
check(!$pruebaCHUI['pendientes']&&array_sum(array_map('count',$pruebaCHUI['vista']))===33,'CH_UI 1025 V4 33 campos visibles con datos ficticios');
file_put_contents($dir.'/CH_UI_33_CAMPOS_QA.pdf',$pruebaCHUI['pdf']);
file_put_contents($dir.'/CH_UI_vista.json',json_encode($pruebaCHUI['vista'],JSON_UNESCAPED_UNICODE));
