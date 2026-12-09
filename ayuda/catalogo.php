<?php
declare(strict_types=1);
function svAyudaEscenarios(): array
{
    return [
        'servicio'=>['titulo'=>'Servicio funerario a previsión','grupo'=>'Ventas paso a paso','detalle'=>'Captura de servicio, documentación, firma y revisión hasta la aprobación.','etiquetas'=>'servicio previsión contado presencial comercial cobranza'],
        'paquete'=>['titulo'=>'Paquete: servicio y lote a crédito','grupo'=>'Ventas paso a paso','detalle'=>'Componentes múltiples, corrida financiera, firma remota y autorizaciones.','etiquetas'=>'paquete lote servicio crédito financiamiento remota comercial cobranza'],
        'ui'=>['titulo'=>'Servicio de uso inmediato','grupo'=>'Ventas paso a paso','detalle'=>'Selección del servicio del catálogo y captura de datos de uso inmediato.','etiquetas'=>'uso inmediato UI finado catálogo contado'],
        'nicho'=>['titulo'=>'Venta de nicho a previsión','grupo'=>'Ventas paso a paso','detalle'=>'Captura de propiedad, pago, firma y aprobaciones.','etiquetas'=>'nicho previsión propiedad comercial cobranza'],
        'autoguardado'=>['titulo'=>'Autoguardado y recuperación de borradores','grupo'=>'Captura y solución de incidencias','detalle'=>'Conservar los datos y recuperar una captura interrumpida.','etiquetas'=>'guardar recuperar borrador recargar'],
        'excepciones-captura'=>['titulo'=>'Corregir identificación, documentos y firma','grupo'=>'Captura y solución de incidencias','detalle'=>'Validaciones de datos incompletos, carga documental y requisitos de firma.','etiquetas'=>'RFC CURP INE documentos firma campos'],
        'excepciones-componentes'=>['titulo'=>'Corregir componentes y distribución de importes','grupo'=>'Captura y solución de incidencias','detalle'=>'Revisar los componentes y las validaciones de sus importes.','etiquetas'=>'componentes manual promoción distribución monto'],
        'excepciones-financiamiento'=>['titulo'=>'Financiamiento: corregir la corrida','grupo'=>'Captura y solución de incidencias','detalle'=>'Revisar condiciones de crédito y recalcular cuando cambian los datos.','etiquetas'=>'crédito mensualidades anualidades enganche corrida PDF'],
        'excepciones-enlace'=>['titulo'=>'Firma remota: incidencias con el enlace','grupo'=>'Firmas y autorizaciones','detalle'=>'Gestionar las incidencias del enlace enviado para firma.','etiquetas'=>'remota enlace firma cliente pendiente'],
        'excepciones-correccion'=>['titulo'=>'Atender una solicitud de corrección','grupo'=>'Firmas y autorizaciones','detalle'=>'Abrir una solicitud devuelta a corrección y continuar su captura.','etiquetas'=>'corrección vendedor Vo.Bo. Comercial Cobranza']
    ];
}
// La cabecera PHP impide la entrega directa aun si una regla de reescritura
// del servidor intercepta las respuestas de .htaccess.
const SV_AYUDA_MEDIA_HEADER = '<?php http_response_code(403); exit; __halt_compiler();';

function svAyudaVideos(): array
{
    $raw=@file_get_contents(__DIR__.'/media/catalogo.json');
    $manifest=is_string($raw)?json_decode($raw,true):null;
    $videos=[]; $scenarios=svAyudaEscenarios();
    foreach(($manifest['videos']??[]) as $video){
        if(!is_array($video))continue;
        $id=(string)($video['id']??'');$esc=(string)($video['escenario']??'');
        if(!isset($scenarios[$esc])||!preg_match('/^'.preg_quote($esc,'/').'-[0-9]{2}$/D',$id))continue;
        $path=__DIR__.'/media/'.$id.'.php';
        $bytes=(int)($video['bytes']??0);$offset=strlen(SV_AYUDA_MEDIA_HEADER);
        if($bytes<=0||!is_file($path)||is_link($path)||filesize($path)!==$bytes+$offset)continue;
        $header=@file_get_contents($path,false,null,0,$offset);
        if($header!==SV_AYUDA_MEDIA_HEADER)continue;
        $videos[$esc][]=['id'=>$id,'path'=>$path,'bytes'=>$bytes,'offset'=>$offset,'part'=>max(1,(int)($video['parte']??1)),'duration'=>max(0,(int)($video['segundos']??0))];
    }
    foreach($videos as &$parts)usort($parts,static fn($a,$b)=>$a['part']<=>$b['part']);
    unset($parts);return $videos;
}
function svAyudaRange(string $range,int $size): ?array
{
    if($size<=0)return null;
    if($range==='')return [0,$size-1];
    if(!preg_match('/^bytes=(\d*)-(\d*)$/D',trim($range),$m)||($m[1]===''&&$m[2]===''))return null;
    if($m[1]===''){
        $suffix=(int)$m[2];if($suffix<=0)return null;
        return [max(0,$size-$suffix),$size-1];
    }
    $start=(int)$m[1];$end=$m[2]===''?$size-1:min((int)$m[2],$size-1);
    return $start<$size&&$end>=$start?[$start,$end]:null;
}
