<?php
declare(strict_types=1);
$dir=__DIR__.'/../../api/solicitud-venta/';
foreach(['pdf-final-lib.php','pdf-branding.php','pdf-final-layout.php','pdf-final-layout-v2.php','pdf-final-layout-v3.php'] as $name) require_once $dir.$name;
function check(bool $ok,string $label): void { if(!$ok)throw new RuntimeException('FAIL PDF/CORREO '.$label); }
$fallos=[];$n=0;
function caso(string $label,callable $fn): void {
    global $fallos,$n;
    try {$fn();$n++;echo "PASS PDF/CORREO | ".$label.PHP_EOL;}
    catch(Throwable $ex){$fallos[]=['caso'=>$label,'error'=>$ex->getMessage()];fwrite(STDERR,"FAIL PDF/CORREO | ".$label." | ".$ex->getMessage().PHP_EOL);}
}
exec('command -v pdftotext',$probe,$probeCode);
if($probeCode!==0)throw new RuntimeException('Falta Poppler pdftotext en el runner de pruebas.');
// Aislar funciones de plantillas reales sin ejecutar endpoints que envían correo.
function loadTemplate(string $path,string $name): void {
    $src=file_get_contents($path);
    $start=strpos($src,'function '.$name.'(');
    if($start===false)throw new RuntimeException('Plantilla no encontrada '.$name);
    $rest=substr($src,$start);
    $tokens=token_get_all('<?php '.$rest);$body='';$depth=0;$started=false;
    foreach(array_slice($tokens,1) as $token){
        $txt=is_array($token)?$token[1]:$token;$body.=$txt;
        if(!is_array($token)&&$txt==='{'){$depth++;$started=true;}
        if(!is_array($token)&&$txt==='}'&&$started){$depth--;if($depth===0)break;}
    }
    eval($body);
}
foreach(['notificaciones-flujo.php'=>'svNotificacionPlantillaComercial','notificar-cobranza.php'=>'ncbPlantillaCobranza','notificar-expediente-final.php'=>'nefPlantillaFinal'] as $name=>$fn)loadTemplate($dir.$name,$fn);
$folio='SV-2026-000001';
$claims=['oid'=>'qa-id','preferred_username'=>'qa@example.invalid','name'=>'Vendedor QA'];
$auth=svAutorizacionVendedorDatos($claims,$folio,'ENVIO_A_VOBO',['importe'=>100000],gmdate('c'));
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF2sAAAAASUVORK5CYII=');
$c=svCondicionesEnganche();
$e=['aceptado'=>true,'version'=>$c['version'],'texto'=>$c['texto'],'textoSha256'=>hash('sha256',$c['texto']),'firmaClienteSha256'=>hash('sha256',$png)];
foreach(['SERVICIO','LOTE','NICHO'] as $tipo)foreach(['PREVISION','USO INMEDIATO'] as $op)foreach(['CONTADO','CREDITO'] as $pago){
    $credito=$pago==='CREDITO';
    $fields=['Title'=>$folio,'Solicitud_Grupo'=>$folio,'Componente_Numero'=>1,'Componente_Total'=>1,'Es_Principal'=>true,'Vendedor_Nombre'=>'Vendedor QA','Vendedor_Correo'=>'qa@example.invalid','Tipo_Componente'=>$tipo,'field_47'=>$op,'field_48'=>$tipo.' '.$op,'field_8'=>'CLIENTE QA','field_9'=>'FICTICIO','field_62'=>$pago,'field_63'=>100000,'field_64'=>$credito?20000:100000,'field_65'=>$credito?80000:0,'field_76'=>$credito?100000:null,'field_82'=>$credito?96000:null,'field_103'=>'FIRMADO','field_102'=>'FIRMADO','field_18'=>'APODACA','Precio_Base_Componente'=>100000,'Monto_Componente'=>100000];
    $group=[['id'=>'1','fields'=>$fields]];
    foreach([true,false] as $pre){
        caso(($pre?'PDF preliminar ':'PDF final ').$tipo.' / '.$op.' / '.$pago,function()use($folio,$group,$png,$pre,$auth,$e,$tipo,$op,$pago,$credito){
        $r=svPdfConstruirFinalFisicoV3($folio,$group,[],'Revisor QA',gmdate('c'),$png,null,null,null,$pre,$auth,$e);
        if(!str_starts_with($r['contenido'],'%PDF-'))throw new RuntimeException('PDF inválido');
        $tmp=tempnam(sys_get_temp_dir(),'svqa-');file_put_contents($tmp,$r['contenido']);
        $cmd='pdftotext -layout '.escapeshellarg($tmp).' -';
        $lines=[];try {exec($cmd,$lines,$rc);if($rc!==0)throw new RuntimeException('pdftotext devolvió '.$rc);$txt=implode("\n",$lines);}finally{unlink($tmp);}
        $txt=preg_replace('/\s+/u',' ',$txt)??$txt;
        if(!is_string($txt)||!str_contains($txt,'AUTORIZACION ELECTRONICA DEL VENDEDOR')||!str_contains($txt,'enganche-2026-11-30-v1')||str_contains(strtolower($txt),'domicilio anterior'))throw new RuntimeException('Contenido PDF no certificado '.$tipo.' '.$op.' '.$pago.' '.substr((string)$txt,-700));
        if($credito&&!str_contains($txt,'116,000.00'))throw new RuntimeException('Total con intereses incorrecto');
        if($op==='USO INMEDIATO' && str_contains(mb_strtoupper($txt),'DATOS TITULAR SUBSTITUTO'))throw new RuntimeException('Titular sustituto no debe aparecer en UI');
        });
    }
    $data=['folio'=>$folio,'cliente'=>'CLIENTE QA','vendedor'=>'Vendedor QA','vendedorCorreo'=>'qa@example.invalid','tipoVenta'=>$tipo,'precio'=>'$100,000.00','componentes'=>'1','fecha'=>'2026-11-30','reviewUrl'=>'https://example.invalid','parte'=>'1','partes'=>'1','archivos'=>'QA.pdf',...svImportesVentaCorreo($fields)];
    foreach(['svNotificacionPlantillaComercial','ncbPlantillaCobranza','nefPlantillaFinal'] as $fn){
        caso($fn.' '.$tipo.' / '.$op.' / '.$pago,function()use($fn,$data,$credito){
        $html=$fn($data);
        check(str_contains($html,'Precio de lista')&&str_contains($html,'Valor total con intereses')&&str_contains($html,$credito?'$116,000.00':'$100,000.00 (sin intereses)'),$fn);
        });
    }
}
// Corrida ficticia con tasa cero: comprobar ambos PDF y los tres correos.
caso('Modalidad de pago sin intereses en PDF y correo',function()use($folio,$png,$auth,$e){
    $fields=['Title'=>$folio,'Solicitud_Grupo'=>$folio,'Componente_Numero'=>1,'Componente_Total'=>1,'Es_Principal'=>true,'Tipo_Componente'=>'SERVICIO','field_47'=>'PREVISION','field_48'=>'SERVICIO PREVISION','field_8'=>'CLIENTE QA','field_9'=>'FICTICIO','field_62'=>'CREDITO','field_63'=>42650,'field_64'=>2559,'field_65'=>40091,'field_66'=>24,'field_76'=>42650,'field_79'=>0,'field_82'=>40091.05,'Precio_Base_Componente'=>42650,'Monto_Componente'=>42650];
    foreach([true,false] as $pre){
        $r=svPdfConstruirFinalFisicoV3($folio,[['id'=>'1','fields'=>$fields]],[],'Revisor QA',gmdate('c'),$png,null,null,null,$pre,$auth,$e);
        $tmp=tempnam(sys_get_temp_dir(),'svqa-');file_put_contents($tmp,$r['contenido']);$lines=[];
        try {exec('pdftotext -layout '.escapeshellarg($tmp).' -',$lines,$rc);check($rc===0,'Extraccion PDF MSI');}finally{unlink($tmp);}
        $txt=preg_replace('/\s+/u',' ',implode(" ",$lines));
        check(str_contains(strtolower($txt),'24 meses sin intereses')&&str_contains($txt,'42,650.05'),'PDF MSI y total original');
    }
    $data=['folio'=>$folio,'cliente'=>'CLIENTE QA','precio'=>'$42,650.00',...svImportesVentaCorreo($fields)];
    foreach(['svNotificacionPlantillaComercial','ncbPlantillaCobranza','nefPlantillaFinal'] as $fn)check(str_contains($fn($data),'24 meses sin intereses')&&str_contains($fn($data),'42,650.05'),'Correo MSI '.$fn);
});
echo 'RESUMEN_PDF_CORREO '.json_encode(['aprobadas'=>$n,'fallidas'=>count($fallos),'fallos'=>$fallos,'alcance'=>'PDF generado y extraído; HTML de los 3 correos sin envío'],JSON_UNESCAPED_UNICODE).PHP_EOL;
if($fallos)exit(1);
