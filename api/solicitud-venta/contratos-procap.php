<?php
declare(strict_types=1);

/**
 * Candidatos de sobreimpresión Legal derivados de los seis escaneos originales.
 * Sin fondo, encabezados, firma ni número preimpreso. Solo texto variable.
 * Coordenadas normalizadas desde rejilla 768x1024, no calibradas físicamente.
 * No habilitar correo real hasta aprobar alineación, campos fiscales y anexos.
 */

// Bloqueo explícito de publicación de contratos no calibrados.
const SV_CONTRATOS_SOBREIMPRESION_CERTIFICADOS = false;

function svContratoTexto(array $f,string $key): string {
    $v=$f[$key]??'';
    return is_scalar($v)?trim((string)$v):'';
}
function svContratoNorm(string $s): string {
    return strtr(mb_strtoupper(trim($s),'UTF-8'),['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U']);
}
function svContratoCentavos(mixed $v): ?int {
    if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>1000000000)return null;
    return (int)round((float)$v*100,0,PHP_ROUND_HALF_UP);
}
function svContratoMoneda(?int $c): string {
    return $c===null?'Pendiente de validar':'$'.number_format($c/100,2,'.',',');
}
function svContratoDestinatarios(array $actuales): array {
    $out=[];
    foreach(array_merge($actuales,['ventas.us@juanpablo.com.mx']) as $v) {
        if(!is_string($v))continue;
        $email=strtolower(trim($v));
        if(filter_var($email,FILTER_VALIDATE_EMAIL))$out[$email]=$email;
    }
    return array_values($out);
}
function svContratoPlantilla(array $f): string {
    $tipo=svContratoNorm(svContratoTexto($f,'Tipo_Componente')?:svContratoTexto($f,'Tipo_Solicitud'));
    $op=svContratoNorm(svContratoTexto($f,'field_47'));
    if(!in_array($op,['PREVISION','USO INMEDIATO'],true))return 'SIN_FORMATO';
    if(($tipo==='TOTAL SERVICE'||svContratoNorm(svContratoTexto($f,'field_48'))==='TOTAL SERVICE')&&$op==='PREVISION')return 'TOTAL_SERVICE';
    if($tipo==='LOTE')return 'LOTE';
    if($tipo!=='SERVICIO')return 'SIN_FORMATO';
    $suc=svContratoNorm(svContratoTexto($f,'field_49'));
    if($suc==='CHURUBUSCO')return $op==='PREVISION'?'CH_PREVISION':'CH_UI';
    if($suc==='AGUA FRIA')return $op==='PREVISION'?'AF_PREVISION':'AF_UI';
    return 'SIN_FORMATO';
}
function svContratoPlan(string $folio,array $grupo): array {
    if(!preg_match('/^SV-\d{4}-\d{6,}$/D',$folio)||!$grupo)throw new RuntimeException('Grupo de contratos inválido.');
    $rows=[];$n=count($grupo);$principal=null;
    foreach($grupo as $item){
        $f=$item['fields']??null;
        if(!is_array($f)||svContratoNorm(svContratoTexto($f,'field_1'))!=='APROBADA')throw new RuntimeException('Todos los componentes deben estar APROBADA.');
        $g=svContratoTexto($f,'Solicitud_Grupo');
        if($g!==$folio&&($g!==''||$n!==1||svContratoTexto($f,'Title')!==$folio))throw new RuntimeException('Componente de otro folio.');
        $i=(int)($f['Componente_Numero']??($n===1?1:0));
        if($i<1||$i>$n||isset($rows[$i]))throw new RuntimeException('Numeración de componentes incompleta o duplicada.');
        $rows[$i]=$f;
        if($i===1)$principal=$f;
    }
    if(!$principal||(int)($principal['Componente_Total']??$n)!==$n)throw new RuntimeException('Cantidad de componentes distinta de la autorizada.');
    ksort($rows,SORT_NUMERIC);
    $venta=svContratoCentavos($principal['field_63']??null);
    if($venta===null)throw new RuntimeException('Precio aprobado no disponible.');
    $pago=svContratoNorm(svContratoTexto($principal,'field_62'));
    if(!in_array($pago,['CONTADO','CREDITO'],true))throw new RuntimeException('Forma de pago no reconocida.');
    $enganche=svContratoCentavos($principal['field_64']??null);
    $pagos=svContratoCentavos($principal['field_82']??null);
    $global=$pago==='CONTADO'?$venta:($enganche!==null&&$pagos!==null&&$enganche+$pagos>=$venta?$enganche+$pagos:null);
    $plan=[];$sum=0;
    foreach($rows as $i=>$f){
        $monto=svContratoCentavos($f['Monto_Componente']??($n===1?($principal['field_63']??null):null));
        if($monto===null)throw new RuntimeException('Importe aprobado faltante en componente '.$i.'.');
        $sum+=$monto;
        // En crédito multicomponente no existe desglose individual aprobado:
        // nunca repetir el total global ni inventar un prorrateo de intereses.
        $individual=$pago==='CONTADO'?$monto:($n===1?$global:null);
        $plan[]=['numero'=>$i,'tipo'=>svContratoNorm(svContratoTexto($f,'Tipo_Componente')?:svContratoTexto($f,'Tipo_Solicitud')),
            'sucursal'=>svContratoTexto($f,'field_49'),'operacion'=>svContratoTexto($f,'field_47'),
            'plantilla'=>svContratoPlantilla($f),'monto'=>$monto,'total'=>$individual,'global'=>$global,'venta'=>$venta,
            'interes'=>$individual!==null?$individual-$monto:null,'pago'=>$pago,'principal'=>$principal,'campos'=>$f];
    }
    if($sum!==$venta)throw new RuntimeException('La suma de los importes individuales no coincide con el precio aprobado.');
    return $plan;
}
function svContratoNumeroLetra(int $n): string {
    if($n===0)return 'CERO';
    $u=['','UN','DOS','TRES','CUATRO','CINCO','SEIS','SIETE','OCHO','NUEVE','DIEZ','ONCE','DOCE','TRECE','CATORCE','QUINCE','DIECISÉIS','DIECISIETE','DIECIOCHO','DIECINUEVE','VEINTE','VEINTIÚN','VEINTIDÓS','VEINTITRÉS','VEINTICUATRO','VEINTICINCO','VEINTISÉIS','VEINTISIETE','VEINTIOCHO','VEINTINUEVE'];
    if($n<30)return $u[$n];
    if($n<100){$d=[3=>'TREINTA',4=>'CUARENTA',5=>'CINCUENTA',6=>'SESENTA',7=>'SETENTA',8=>'OCHENTA',9=>'NOVENTA'];return $d[intdiv($n,10)].($n%10?' Y '.$u[$n%10]:'');}
    if($n===100)return 'CIEN';
    if($n<1000){$h=[1=>'CIENTO',2=>'DOSCIENTOS',3=>'TRESCIENTOS',4=>'CUATROCIENTOS',5=>'QUINIENTOS',6=>'SEISCIENTOS',7=>'SETECIENTOS',8=>'OCHOCIENTOS',9=>'NOVECIENTOS'];return $h[intdiv($n,100)].($n%100?' '.svContratoNumeroLetra($n%100):'');}
    if($n<1000000){$m=intdiv($n,1000);return ($m===1?'MIL':svContratoNumeroLetra($m).' MIL').($n%1000?' '.svContratoNumeroLetra($n%1000):'');}
    $m=intdiv($n,1000000);return ($m===1?'UN MILLÓN':svContratoNumeroLetra($m).' MILLONES').($n%1000000?' '.svContratoNumeroLetra($n%1000000):'');
}
function svContratoLetra(?int $c): string {
    if($c===null)return '';
    $n=intdiv($c,100);
    return svContratoNumeroLetra($n).($n===1?' PESO':' PESOS').' '.str_pad((string)($c%100),2,'0',STR_PAD_LEFT).'/100 M.N.';
}
function svContratoMapas(): array {
    $json=<<<'JSON'
{"CH_PREVISION":{"archivo":"CHURUBUSCO_PREVISION.pdf","paginas":4,"campos":[[1,"folio",444,154,110],[1,"proveedor",76,194,173],[1,"nombre",524,194,166],[1,"proveedor",106,390,213],[1,"nacionalidad",242,606,83],[1,"correo",213,617,301],[1,"telefono",563,617,141],[1,"rfc",378,628,134],[1,"calle",314,638,294],[1,"numero",648,638,45],[1,"colonia",86,647,144],[1,"cp",286,647,87],[1,"municipio",396,647,108],[1,"estado",511,647,204],[1,"subtotal",93,904,125],[1,"iva",260,904,132],[1,"intereses",449,904,127],[1,"total",615,904,115],[1,"letra",136,922,591],[3,"dia",387,628,18],[3,"mes",472,628,75],[3,"ano",582,628,28],[3,"proveedor",70,763,298],[3,"nombre",405,763,310]]},"CH_UI":{"archivo":"CHURUBUSCO_USO INMEDIATO.pdf","paginas":2,"campos":[[1,"folio",444,157,110],[1,"proveedor",283,209,170],[1,"nombre",54,218,162],[1,"proveedor",548,401,156],[1,"nacionalidad",235,629,82],[1,"correo",194,638,156],[1,"telefono",400,638,131],[1,"rfc",365,648,129],[1,"calle",287,657,329],[1,"numero",663,657,21],[1,"colonia",57,667,145],[1,"cp",259,667,88],[1,"municipio",371,667,156],[1,"estado",535,667,150],[1,"finado",102,831,332],[1,"hora_servicio",492,831,37],[1,"fecha_servicio",586,831,106],[1,"subtotal",99,876,196],[1,"iva",328,876,167],[1,"total",532,876,189],[1,"letra",143,891,578],[2,"dia",351,768,18],[2,"mes",431,768,80],[2,"ano",548,768,28],[2,"proveedor",65,869,306],[2,"nombre",402,869,307]]},"AF_PREVISION":{"archivo":"APODACA_PREVISION.pdf","paginas":2,"campos":[[1,"folio",447,153,115],[1,"nombres",101,225,273],[1,"paterno",444,225,116],[1,"materno",571,225,164],[1,"nac_dia",171,247,47],[1,"nac_mes",235,247,51],[1,"nac_ano",301,247,65],[1,"edad",428,247,60],[1,"calle",65,296,195],[1,"numero",302,296,51],[1,"colonia",83,316,125],[1,"municipio",279,316,75],[1,"estado",411,316,106],[1,"cp",562,316,46],[1,"telefono",652,316,88],[1,"descripcion",52,611,676],[1,"subtotal",98,688,124],[1,"iva",260,688,133],[1,"intereses",452,688,125],[1,"total",620,688,116],[1,"letra",137,706,596],[1,"sustituto",154,838,576],[2,"proveedor",40,962,325],[2,"nombre",412,962,308],[2,"dia",111,997,43],[2,"mes",164,997,49],[2,"ano",221,997,51],[2,"sustituto",411,998,309]]},"AF_UI":{"archivo":"APODACA_USO INMEDIATO.pdf","paginas":2,"campos":[[1,"folio",443,159,111],[1,"proveedor",280,214,174],[1,"nombre",54,224,161],[1,"proveedor",106,416,172],[1,"nacionalidad",233,654,129],[1,"correo",189,663,180],[1,"telefono",416,663,120],[1,"rfc",361,673,132],[1,"calle",287,683,315],[1,"numero",641,683,44],[1,"colonia",55,692,172],[1,"cp",283,692,73],[1,"municipio",375,692,158],[1,"estado",539,692,124],[1,"finado",106,838,414],[1,"hora_servicio",491,838,32],[1,"fecha_servicio",585,838,111],[1,"subtotal",99,874,218],[1,"iva",353,874,139],[1,"total",535,874,184],[1,"letra",143,890,576],[2,"dia",337,759,20],[2,"mes",424,759,101],[2,"ano",563,759,35],[2,"proveedor",65,879,305],[2,"nombre",402,879,305]]},"LOTE":{"archivo":"LOTES.pdf","paginas":2,"campos":[[1,"folio",447,150,115],[1,"nombres",101,220,273],[1,"paterno",444,220,116],[1,"materno",571,220,164],[1,"nac_dia",171,242,47],[1,"nac_mes",235,242,51],[1,"nac_ano",301,242,65],[1,"edad",428,242,60],[1,"calle",65,292,195],[1,"numero",302,292,51],[1,"colonia",83,312,125],[1,"municipio",279,312,75],[1,"estado",411,312,106],[1,"cp",562,312,46],[1,"telefono",652,312,88],[1,"propiedad",523,589,215],[1,"manzana",177,622,115],[1,"seccion",352,622,123],[1,"lote",518,622,135],[1,"subtotal",95,766,121],[1,"iva",257,766,130],[1,"intereses",449,766,127],[1,"total",616,766,116],[1,"letra",136,783,598],[2,"dia",303,310,47],[2,"mes",356,310,54],[2,"ano",415,310,52],[2,"proveedor",38,359,316],[2,"nombre",415,359,310]]},"TOTAL_SERVICE":{"archivo":"TOTAL SERVICE.pdf","paginas":4,"campos":[[1,"folio",449,156,109],[1,"proveedor",185,202,195],[1,"nombre",53,212,159],[1,"proveedor",118,514,194],[1,"nacionalidad",228,976,85],[1,"correo",183,986,156],[1,"telefono",383,986,130],[2,"rfc",362,53,136],[2,"calle",288,63,335],[2,"numero",666,63,26],[2,"colonia",47,74,161],[2,"cp",269,74,76],[2,"municipio",366,74,165],[2,"estado",539,74,155],[2,"subtotal",93,302,125],[2,"iva",257,302,132],[2,"intereses",448,302,127],[2,"total",614,302,115],[2,"letra",136,319,593],[3,"dia",302,828,20],[3,"mes",386,828,77],[3,"ano",490,828,40],[3,"proveedor",54,881,319],[3,"nombre",406,881,310]]}}
JSON;
    return json_decode($json,true,512,JSON_THROW_ON_ERROR);
}
function svContratoValores(string $folio,array $p): array {
    $f=$p['principal'];$c=$p['campos'];$t=static fn($k)=>svContratoTexto($f,$k);
    $nombres=$t('field_8');
    $paterno=$t('Cliente_Apellido_Paterno');$materno=$t('Cliente_Apellido_Materno');
    $nombre=trim($nombres.' '.$t('field_9'));
    if($t('field_9')==='')$nombre=trim($nombres.' '.$paterno.' '.$materno);
    $finado=$p['operacion']==='USO INMEDIATO'?trim($t('field_89').' '.$t('field_90')):'';
    $nac=$t('field_10');$nacParts=[];
    if(preg_match('/^(\d{4})-(\d{2})-(\d{2})/',$nac,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]))$nacParts=['nac_ano'=>$m[1],'nac_mes'=>$m[2],'nac_dia'=>$m[3]];
    return array_merge([
        'folio'=>$folio,'proveedor'=>'Ing. Gabriel Guerra Meyer','nombre'=>$nombre,'nombres'=>$nombres,'paterno'=>$paterno,'materno'=>$materno,
        'nacionalidad'=>$t('Cliente_Nacionalidad'),'telefono'=>$t('Cliente_Telefono')?:$t('field_21'),
        'calle'=>$t('field_15'),'numero'=>$t('field_16'),'colonia'=>$t('field_17'),'cp'=>$t('field_20'),
        'municipio'=>$t('field_18'),'estado'=>$t('field_19'),'correo'=>$t('field_22'),'rfc'=>$t('field_6'),
        'edad'=>$t('field_11'),'finado'=>$finado,'sustituto'=>$p['operacion']==='PREVISION'?$t('field_41'):'',
        'tipo_servicio'=>svContratoTexto($c,'field_52'),'ataud'=>svContratoTexto($c,'field_53'),
        'descripcion'=>implode(' / ',array_filter([svContratoTexto($c,'field_52'),svContratoTexto($c,'field_53'),svContratoTexto($c,'field_54'),svContratoTexto($c,'field_55')])),
        'subtotal'=>'','iva'=>'','intereses'=>$p['interes']===null?'':svContratoMoneda($p['interes']),
        'total'=>$p['total']===null?'':svContratoMoneda($p['total']),'letra'=>svContratoLetra($p['total']),
        'hora_servicio'=>'','fecha_servicio'=>'','dia'=>'','mes'=>'','ano'=>'',
        'propiedad'=>svContratoTexto($c,'Propiedad_Subtipo'),'manzana'=>svContratoTexto($c,'field_58'),
        'seccion'=>svContratoTexto($c,'field_57'),'lote'=>svContratoTexto($c,'field_59'),
    ],$nacParts);
}
/** PDF puro, tamaño legal, sin dependencias ni acceso a red. */
final class SvContratoPdfQa {
    private array $pages=[];private string $stream='';
    public function page(): void {
        $this->pages[]=$this->stream;
        $this->stream='';
    }
    public function text(float $x,float $y,string $text,float $size=10,float $w=520,string $align='L',string $font='H',string $rgb='0 0 0'): void {
        $text=preg_replace('/[\x00-\x1F\x7F]+/u',' ',trim($text))??'';
        if($text==='')return;
        $b=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text);
        if($b===false)return;
        $font=in_array($font,['H','HB','T','TB'],true)?$font:'H';
        // Conservative text extent keeps QA overlays inside their mapped bounds.
        $units=0.0;foreach(str_split($b) as $ch)$units+=str_contains(' MW@%m',$ch)?0.91:(str_contains("ilI.,:;'!",$ch)?0.36:0.65);
        $width=max(0.1,$units*$size);$scale=min(100.0,100.0*$w/$width);
        $shown=min($w,$width);if($align==='C')$x+=($w-$shown)/2;elseif($align==='R')$x+=$w-$shown;
        $escaped=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$b);
        $this->stream.=sprintf("BT /%s %.2F Tf %.2F Tz %s rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",$font,$size,$scale,$rgb,$x,1008-$y,$escaped);
    }
    public function line(float $y):void{$this->stream.=sprintf("0.82 0.85 0.88 RG 0.7 w 36 %.2F m 576 %.2F l S\n",1008-$y,1008-$y);}
    public function finish(): string {
        if(!$this->pages)throw new RuntimeException('PDF sin páginas.');
        $o=[1=>'<< /Type /Catalog /Pages 2 0 R >>',
            3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>',
            6=>'<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>'];
        $kids=[];$i=7;foreach($this->pages as $stream){$pg=$i++;$st=$i++;$kids[]=$pg.' 0 R';$o[$pg]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 1008] /Resources << /Font << /H 3 0 R /HB 4 0 R /T 5 0 R /TB 6 0 R >> >> /Contents '.$st.' 0 R >>';$o[$st]='<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';}
        $o[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        ksort($o);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$off=[0];
        foreach($o as $id=>$obj){$off[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$obj."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".count($off)."\n0000000000 65535 f \n";for($j=1;$j<count($off);$j++)$pdf.=sprintf("%010d 00000 n \n",$off[$j]);
        return $pdf."trailer\n<< /Size ".count($off)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
function svContratoRender(string $folio,array $p): string {
    $map=svContratoMapas()[$p['plantilla']]??null;
    if(!$map)throw new RuntimeException('No hay formato físico confirmado para el componente '.$p['numero'].'.');
    return svContratoRenderMapa($p['plantilla'],svContratoValores($folio,$p));
}
function svContratoRenderMapa(string $plantilla,array $valores): string {
    $map=svContratoMapas()[$plantilla]??null;
    if(!$map)throw new RuntimeException('Plantilla no encontrada.');
    $pdf=new SvContratoPdfQa();
    for($pg=1;$pg<=$map['paginas'];$pg++){
        foreach($map['campos'] as [$page,$key,$x,$y,$w]){
            if($page!==$pg)continue;
            $pdf->text($x*612/768,$y*1008/1024-1.2,svContratoTexto($valores,$key),7.5,$w*612/768,'L','H');
        }
        // Mantener la página aunque no haya campos (orden del papel físico).
        $pdf->page();
    }
    return $pdf->finish();
}
function svContratoAdjuntos(string $folio,array $grupo): array {
    $out=[];
    foreach(svContratoPlan($folio,$grupo) as $p){
        $pdf=svContratoRender($folio,$p);
        $name='SOBREIMPRESION_'.$folio.'_'.str_pad((string)$p['numero'],2,'0',STR_PAD_LEFT).'_'.$p['plantilla'].'.pdf';
        $out[]=['id'=>'','name'=>$name,'contentType'=>'application/pdf','size'=>strlen($pdf),'contenidoLocal'=>$pdf];
    }
    return $out;
}
