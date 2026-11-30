<?php
declare(strict_types=1);

/**
 * Prototipo QA de formatos de captura para ProcaP.
 * Solo coordenadas y campos, derivados de las áreas de impresión de los XLS.
 * Ningún dato histórico, firma, número de contrato ni apoderado se incorpora.
 * La alineación física, el IVA y el desglose financiero requieren validación.
 */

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
    if($tipo==='LOTE')return 'LOTE';
    if($tipo!=='SERVICIO')return 'SIN_FORMATO';
    $suc=svContratoNorm(svContratoTexto($f,'field_49'));
    if($suc==='CHURUBUSCO')return $op==='PREVISION'?'CH_PREVISION':'CH_UI';
    if($suc==='AGUA FRIA')return $op==='PREVISION'?'AF_PREVISION_CANDIDATO':'AF_UI';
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
{"CH_UI":{"hoja":"INMEDIATOS","paginas":2,"campos":[["folio",1,314.7,148.8,83.1,7.5,"C","HB"],["nombre",1,47,216.5,195.6,7,"L","HB"],["nacionalidad",1,152.7,614.9,89.8,7,"C","HB"],["telefono",1,286.2,633.1,83.1,7,"C","HB"],["calle",1,181.2,646.2,188.1,7.5,"C","HB"],["numero",1,428.7,646,109.3,7,"L","HB"],["colonia",1,18.5,658.4,131.8,7,"C","HB"],["cp",1,181.2,658.6,61.4,7.5,"L","HB"],["municipio",1,245,658.6,152.8,7.5,"C","HB"],["estado",1,400.2,658.6,97.3,7.5,"C","HB"],["finado",1,18.5,815.7,160.3,7.5,"C","HB"],["hora_servicio",1,286.2,815.5,83.1,7,"R","HB"],["fecha_servicio",1,371.7,815.7,91.3,7.5,"C","HB"],["subtotal",1,18.5,873.1,131.8,7.5,"L","HB"],["iva",1,181.2,873.1,131.1,7.5,"L","HB"],["total",1,343.2,873.1,119.8,7.5,"L","HB"],["letra",1,18.5,885.6,479.1,7.5,"C","HB"],["dia_contrato",2,245,767.2,38.9,7.5,"L","HB"],["mes_contrato",2,286.2,767.2,54.6,7.5,"C","HB"],["ano_contrato",2,343.2,767.2,26.1,7.5,"R","HB"],["nombre",2,343.2,865.1,218.8,7.5,"L","HB"],["nombre",2,343.2,973.6,218.8,7.5,"L","HB"]]},"CH_PREVISION":{"hoja":"PREVISION","paginas":2,"campos":[["folio",1,375.2,153.3,43.4,7.5,"C","HB"],["nombre",1,408.2,195.9,119.1,6.5,"L","HB"],["nacionalidad",1,181.7,632.3,98.1,7,"C","HB"],["telefono",1,421,644.7,106.3,7,"C","HB"],["calle",1,196,665.3,237.6,7,"C","HB"],["numero",1,436,665.3,91.3,7,"R","HB"],["colonia",1,44.5,675.1,149.1,7,"C","HB"],["cp",1,224.5,675.1,83.8,7,"C","HB"],["municipio",1,310.7,675.1,122.8,7,"C","HB"],["estado",1,436,675.1,91.3,7,"C","HB"],["subtotal",1,44.5,885,88.3,7.5,"L","HB"],["iva",1,181.7,885,98.1,7.5,"L","HB"],["intereses",1,310.7,885,84.6,7.5,"L","HB"],["total",1,408.2,885,119.1,7.5,"C","HB"],["letra",1,44.5,899,432.6,7.5,"C","HB"],["dia_contrato",2,310.7,620.3,41.1,7.5,"L","HB"],["mes_contrato",2,375.2,620.3,43.4,7.5,"C","HB"],["ano_contrato",2,421,620.3,106.3,7.5,"L","HB"],["nombre",2,354.2,762.5,173.1,7.5,"C","HB"],["nombre",2,354.2,896.3,173.1,7.5,"C","HB"]]},"AF_UI":{"hoja":"USO INMEDIATO","paginas":2,"campos":[["folio",1,276.2,156.6,115.3,6.1,"C","HB"],["nombre",1,41.5,202.3,288.7,5.7,"L","HB"],["telefono",1,374.9,541.1,61.3,5.7,"C","HB"],["colonia",1,41.5,551.6,216.4,5.7,"R","HB"],["calle",1,260.3,551.7,176,6.1,"C","HB"],["numero",1,485.3,551.6,88.9,5.7,"C","HB"],["cp",1,175.7,561.8,82.2,6.1,"R","HB"],["municipio",1,332.6,561.8,126.9,6.1,"L","HB"],["estado",1,462,561.8,79.1,6.1,"C","HB"],["finado",1,18.2,697.9,239.7,6.1,"C","HB"],["hora_servicio",1,374.9,697.8,61.3,5.7,"C","HB"],["fecha_servicio",1,438.7,697.9,74.2,6.1,"C","HB"],["subtotal",1,18.2,723.2,182.7,6.1,"C","HB"],["iva",1,203.3,723.2,169.2,6.1,"L","HB"],["total",1,276.2,731.4,136.7,6.1,"L","HB"],["letra",1,18.2,739.6,522.9,6.1,"C","HB"],["dia_contrato",2,203.3,487.5,54.6,6.1,"L","HB"],["mes_contrato",2,260.3,487.5,69.9,6.1,"C","HB"],["ano_contrato",2,332.6,487.5,39.9,6.1,"C","HB"],["nombre",2,276.2,580.9,160,6.1,"C","HB"],["nombre",2,276.2,670,160,6.1,"C","HB"]]},"AF_PREVISION_CANDIDATO":{"hoja":"IMPRESION ENFRENTE / IMPRESION REVERSO (por confirmar)","paginas":2,"campos":[["folio",1,272.5,153.3,110.3,8.1,"R","TB"],["nombres",1,28.2,216.5,133.3,8.1,"R","TB"],["paterno",1,240.1,216.5,142.7,8.1,"R","TB"],["materno",1,385.3,216.5,101.5,8.1,"R","TB"],["nac_dia",1,108.5,242.4,22.6,8.1,"C","TB"],["nac_mes",1,133.5,242.4,59,8.1,"C","TB"],["nac_ano",1,194.9,242.4,21.2,8.1,"C","TB"],["edad",1,309,242.4,73.9,8.1,"R","TB"],["calle",1,28.2,296.8,133.3,8.1,"R","TB"],["numero",1,211.8,296.8,58.4,8.1,"C","TB"],["colonia",1,28.2,313.5,133.3,8.1,"C","TB"],["municipio",1,163.9,313.5,106.3,8.1,"C","TB"],["estado",1,272.5,313.5,85.3,8.1,"R","HB"],["cp",1,385.3,313.5,73.2,8.1,"R","TB"],["telefono",1,460.9,313.5,69.8,8.1,"R","TB"],["tipo_servicio",1,163.9,578.6,194,7.2,"R","TB"],["ataud",1,360.3,578.6,98.2,7.2,"C","TB"],["descripcion",1,28.2,601.4,480.9,7.2,"C","TB"],["subtotal",1,47.1,675.6,84,9.9,"R","TB"],["iva",1,133.5,675.6,136.7,9.9,"R","TB"],["intereses",1,272.5,675.6,110.3,9.9,"R","TB"],["total",1,405.5,675.6,104.2,9.9,"R","TB"],["letra",1,68,694.8,441.1,9.9,"C","TB"],["nombre",2,321.1,933.9,202.8,8.1,"L","TB"],["nombre",2,349.5,944.9,174.5,8.1,"C","TB"],["dia_contrato",2,53.8,963.5,40.8,7.2,"R","TB"],["mes_contrato",2,97,963.5,55.6,7.2,"C","TB"],["ano_contrato",2,155.1,963.5,38.1,7.2,"R","TB"],["sustituto",2,349.5,963.5,174.5,7.2,"C","TB"]]},"LOTE":{"hoja":"TS-PLN-14BX","paginas":3,"campos":[["folio",1,314.4,156,160.9,6.3,"L","HB"],["nombre",1,15.4,207.9,541,7.2,"L","HB"],["nacionalidad",1,70,944.7,187.3,6.3,"L","HB"],["correo",1,70,955.1,187.3,6.3,"L","HB"],["telefono",1,259.7,955.1,127.2,6.3,"L","HB"],["rfc",2,178.7,67.6,208.2,6.3,"L","HB"],["calle",2,124,77.4,262.9,6.3,"L","HB"],["numero",2,389.3,77.4,167,6.3,"L","HB"],["colonia",2,15.4,88.5,161,6.3,"L","HB"],["cp",2,178.7,88.5,78.6,6.3,"R","HB"],["municipio",2,314.4,88.5,72.5,6.3,"L","HB"],["estado",2,477.7,88.5,78.6,6.3,"L","HB"],["subtotal",2,15.4,317.1,106.3,6.3,"L","HB"],["iva",2,124,317.1,133.3,6.3,"L","HB"],["intereses",2,314.4,317.1,160.9,6.3,"L","HB"],["total",2,477.7,317.1,78.6,6.3,"L","HB"],["letra",2,15.4,329.3,460,6.3,"C","HB"],["dia_contrato",3,178.7,838,133.3,6.3,"L","HB"],["mes_contrato",3,314.4,838,72.5,6.3,"L","HB"],["ano_contrato",3,389.3,838.3,86,7.2,"L","HB"],["nombre",3,314.4,877.4,241.9,6.3,"C","HB"],["nombre",3,314.4,978.2,241.9,6.3,"C","HB"]]}}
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
        'folio'=>$folio,'nombre'=>$nombre,'nombres'=>$nombres,'paterno'=>$paterno,'materno'=>$materno,
        'nacionalidad'=>$t('Cliente_Nacionalidad'),'telefono'=>$t('Cliente_Telefono')?:$t('field_21'),
        'calle'=>$t('field_15'),'numero'=>$t('field_16'),'colonia'=>$t('field_17'),'cp'=>$t('field_20'),
        'municipio'=>$t('field_18'),'estado'=>$t('field_19'),'correo'=>$t('field_22'),'rfc'=>$t('field_6'),
        'edad'=>$t('field_11'),'finado'=>$finado,'sustituto'=>$p['operacion']==='PREVISION'?$t('field_41'):'',
        'tipo_servicio'=>svContratoTexto($c,'field_52'),'ataud'=>svContratoTexto($c,'field_53'),
        'descripcion'=>implode(' / ',array_filter([svContratoTexto($c,'field_52'),svContratoTexto($c,'field_53'),svContratoTexto($c,'field_54'),svContratoTexto($c,'field_55')])),
        'subtotal'=>'','iva'=>'','intereses'=>$p['interes']===null?'':svContratoMoneda($p['interes']),
        'total'=>$p['total']===null?'':svContratoMoneda($p['total']),'letra'=>svContratoLetra($p['total']),
        'hora_servicio'=>'','fecha_servicio'=>'','dia_contrato'=>'','mes_contrato'=>'','ano_contrato'=>'',
    ],$nacParts);
}
/** PDF puro, tamaño legal, sin dependencias ni acceso a red. */
final class SvContratoPdfQa {
    private array $pages=[];private string $stream='';
    public function page(): void {
        if($this->stream!=='')$this->pages[]=$this->stream;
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
        $this->page();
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
    $v=svContratoValores($folio,$p);$c=$p['campos'];$f=$p['principal'];$map=svContratoMapas()[$p['plantilla']]??null;
    $pdf=new SvContratoPdfQa();$y=0;
    $header=static function()use($pdf,$folio,$p,&$y):void{
        $pdf->text(36,37,'JARDINES DE JUAN PABLO',11,540,'L','HB','0.12 0.32 0.49');
        $pdf->text(36,59,'BORRADOR QA - FICHA DE CAPTURA ProcaP',16,540,'L','HB');
        $pdf->text(36,78,$folio.' | Componente '.(string)$p['numero'].' | '.$p['tipo'].' | '.$p['operacion'],10,540);
        $pdf->line(89);$y=112;
    };
    $header();
    $row=static function(string $label,string $value)use($pdf,&$y,$header):void{
        if($y>938){$pdf->page();$header();}
        $pdf->text(36,$y,$label,9,540,'L','HB','0.27 0.33 0.40');$y+=14;
        $value=trim($value)?:'Pendiente de captura';
        foreach(explode("\n",wordwrap($value,86,"\n",true)) as $part){
            if($y>958){$pdf->page();$header();}
            $pdf->text(36,$y,$part,11,540);$y+=14;
        }
        $y+=6;
    };
    $row('Formato de origen',$map['hoja']??'Sin formato físico confirmado');
    $row('Sucursal del componente',$p['sucursal']);
    $row('Titular',$v['nombre']);
    $row('RFC / CURP',implode(' / ',array_filter([$v['rfc'],svContratoTexto($f,'field_7')])));
    $row('Fecha de nacimiento / nacionalidad',implode(' / ',array_filter([svContratoTexto($f,'field_10'),$v['nacionalidad']])));
    $row('Domicilio',implode(', ',array_filter([$v['calle'].' '.$v['numero'],$v['colonia'],$v['municipio'],$v['estado'],$v['cp']])));
    $row('Teléfono / correo',implode(' / ',array_filter([$v['telefono'],$v['correo']])));
    $row('Titular sustituto / parentesco',$p['operacion']==='PREVISION'?implode(' / ',array_filter([$v['sustituto'],svContratoTexto($f,'field_45')])):'No aplica');
    if($p['tipo']==='SERVICIO')$row('Servicio / ataúd / urna / duración',$v['descripcion']);
    if(in_array($p['tipo'],['LOTE','NICHO'],true)){
        $row('Propiedad / sección / manzana / número / clave',implode(' / ',array_filter([svContratoTexto($c,'Propiedad_Subtipo'),svContratoTexto($c,'field_57'),svContratoTexto($c,'field_58'),svContratoTexto($c,'field_59'),svContratoTexto($c,'field_60')])));
    }
    if($p['operacion']==='USO INMEDIATO')$row('Nombre del finado',$v['finado']);
    $row('Importe aprobado de este componente',svContratoMoneda($p['monto']));
    $row('Valor total de este componente',$p['total']===null?'Pendiente de desglose individual (no repetir total del paquete)':svContratoMoneda($p['total']));
    $row('Forma de pago / total global de la solicitud',$p['pago'].' / '.svContratoMoneda($p['global']));
    if($p['pago']==='CREDITO')$row('Financiamiento global (no es un desglose por contrato)', 'Enganche '.svContratoMoneda(svContratoCentavos($f['field_64']??null)).' | Pagos financiados '.svContratoMoneda(svContratoCentavos($f['field_82']??null)).' | Mensualidades '.svContratoTexto($f,'field_66').' | Primer vencimiento '.svContratoTexto($f,'field_75'));
    $row('Pendientes antes de imprimir','Número/referencia definitiva de ProcaP, fecha contractual, apoderados y firmas; validar IVA/subtotal, formato y anexos. Las páginas siguientes son una prueba de ubicación, no el contrato definitivo.');
    if($map)for($pg=1;$pg<=$map['paginas'];$pg++){
        $pdf->page();
        $pdf->text(36,17,'VISTA PREVIA QA - NO IMPRIMIR EN PAPEL CONTRACTUAL',8,540,'C','HB','0.55 0.1 0.1');
        $pdf->text(36,29,$p['plantilla'].' | '.$folio.' | Hoja '.$pg.' de '.$map['paginas'],7,540,'C','H','0.45 0.45 0.45');
        foreach($map['campos'] as [$key,$page,$x,$yy,$width,$size,$align,$font]){
            if($page===$pg)$pdf->text($x,$yy,$v[$key]??'',$size,$width,$align,$font);
        }
    }
    return $pdf->finish();
}
function svContratoAdjuntos(string $folio,array $grupo): array {
    $out=[];
    foreach(svContratoPlan($folio,$grupo) as $p){
        $pdf=svContratoRender($folio,$p);
        $name='BORRADOR_PROCAP_'.$folio.'_'.str_pad((string)$p['numero'],2,'0',STR_PAD_LEFT).'_'.$p['plantilla'].'.pdf';
        $out[]=['id'=>'','name'=>$name,'contentType'=>'application/pdf','size'=>strlen($pdf),'contenidoLocal'=>$pdf];
    }
    return $out;
}
