<?php
declare(strict_types=1);
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/consulta-aprobadas.php';
svSolicitudRequireAuthentication();
if(!svSolicitudEstaAutenticado()){http_response_code(401);exit('Inicia sesión.');}
$permisos=svConsultaAprobadasPermisos(svSolicitudUsuario());
if(!$permisos['consulta']){http_response_code(403);exit('Tu cuenta no tiene autorización para consultar expedientes aprobados de otros vendedores.');}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit('Método no permitido.');}
function svcaEsc(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function svcaParam(string $name):string{$v=$_GET[$name]??'';return is_string($v)?trim($v):'';}
function svcaLink(array $params=[]):string{return './expedientes-aprobados.php'.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');}
function svcaEnviar(string $name,string $mime,string $bytes,bool $download=false):void{
    header('Content-Type: '.$mime);
    header("Content-Disposition: ".($download?'attachment':'inline')."; filename*=UTF-8''".rawurlencode($name));
    header('Content-Length: '.strlen($bytes));echo $bytes;exit;
}
$folio=strtoupper(svcaParam('folio'));$accion=svcaParam('accion')?:'consulta';
if(!in_array($accion,['consulta','archivo','contrato','prueba','vista'],true)||($folio!==''&&!svHistFolio($folio))||($accion!=='consulta'&&$folio==='')){
    http_response_code(400);exit('Consulta inválida.');
}
if($accion==='archivo'&&!$permisos['documentos']){http_response_code(403);exit('Tu permiso permite consultar sobreimpresiones, no descargar documentos personales del expediente.');}
if(in_array($accion,['contrato','prueba','vista'],true)&&!$permisos['sobreimpresion']){http_response_code(403);exit('Sin autorización de sobreimpresión.');}
$vistaPrueba=$accion==='vista'&&svcaParam('modo')==='prueba';
$buscar=mb_substr(svcaParam('buscar'),0,100,'UTF-8');
$page=max(1,min(200,(int)svcaParam('pagina')));
$error='';$result=[];$summary=[];$files=[];$contracts=['adjuntos'=>[],'avisos'=>[]];$total=0;
try{
    $cfg=svConfig();$token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $groups=svConsultaAprobadasListarGrupos($token,$cfg);
    if($folio===''){
        $all=svConsultaAprobadasBandeja($groups,$buscar);$total=count($all);
        $page=min($page,max(1,(int)ceil($total/40)));$result=array_slice($all,($page-1)*40,40);
    }else{
        $grupo=svConsultaAprobadasLeerGrupo($token,$cfg,$folio,$groups);
        $summary=svConsultaAprobadasResumen($folio,svConsultaAprobadasValidar($folio,$grupo));
        $drive=svConsultaAprobadasDrive($token,$cfg);
        $files=svConsultaAprobadasArchivos($token,$drive,$folio);
        if($accion==='archivo'){
            $requested=svcaParam('archivo');$found=null;
            foreach($files as $a)if($requested!==''&&hash_equals((string)$a['id'],$requested)){$found=$a;break;}
            if($found===null){http_response_code(404);exit('Documento no disponible en este expediente.');}
            $d=svConsultaAprobadasContenido($token,$drive,$found);svcaEnviar($d['name'],$d['mime'],$d['bytes'],svcaParam('descarga')==='1');
        }
        $contracts=svConsultaAprobadasContratos($token,$drive,$folio,$grupo,$files,$accion==='prueba'||$vistaPrueba);
        if(in_array($accion,['contrato','prueba','vista'],true)){
            $n=filter_var(svcaParam('numero'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
            $tpl=svcaParam('tipo');
            foreach($contracts['adjuntos'] as $a){
                if($n!==false&&(int)$a['numero']===$n&&$a['plantilla']===$tpl&&is_string($a['contenidoLocal'])&&str_starts_with($a['contenidoLocal'],'%PDF-')){
                    if($accion==='vista'){
                        $pdfUrl=svcaLink(['folio'=>$folio,'accion'=>$vistaPrueba?'prueba':'contrato','numero'=>$n,'tipo'=>$tpl]);
                        $backUrl=svcaLink(['folio'=>$folio]);
                        $tituloVisor=$a['tipoContrato'].($vistaPrueba?' — prueba de alineación':'');
                        require __DIR__.'/visor-sobreimpresion.php';
                        exit;
                    }
                    svcaEnviar($a['name'],'application/pdf',$a['contenidoLocal'],svcaParam('descarga')==='1');
                }
            }
            http_response_code(404);exit('Sobreimpresión no disponible para este componente. Consulta el expediente y revisa sus avisos.');
        }
    }
}catch(DomainException $e){
    http_response_code(409);$error=$e->getMessage()==='CAMBIO'?'La solicitud cambió durante la consulta. Actualiza y vuelve a intentar.':'El folio no tiene confirmada la aprobación final de todos sus componentes.';
}catch(Throwable $e){
    error_log('Solicitud Venta: consulta de expedientes aprobados no disponible.');
    http_response_code(502);$error='No fue posible consultar el expediente o su documentación. No se modificó ninguna solicitud.';
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Expedientes aprobados | Jardines de Juan Pablo</title>
<link rel="stylesheet" href="./inicio.css?v=20261210-borradores-1">
<style>.consulta-toolbar{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin:16px 0}.consulta-toolbar label{flex:1;min-width:180px;display:grid;gap:5px;font-size:.85rem;font-weight:700}.consulta-toolbar input{padding:12px;border:1px solid #d8cec3;border-radius:9px;font:inherit;width:100%}.consulta-section{margin-top:18px}.consulta-table-wrap{overflow-x:auto}.consulta-table{width:100%;border-collapse:collapse;text-align:left;font-size:.9rem}.consulta-table th,.consulta-table td{padding:12px;border-bottom:1px solid #eee5dd;vertical-align:middle}.consulta-table th{background:#faf6f1}.consulta-card{border:1px solid #e7ded6;border-radius:12px;padding:14px;margin:10px 0;display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center}.consulta-card h3{margin:0 0 5px}.consulta-card small,.consulta-muted{color:#706259;overflow-wrap:anywhere}.consulta-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.consulta-warning{border-left:3px solid #dca12b;padding:10px 14px;background:#fffaf0;line-height:1.5}.consulta-warning ul{padding-left:20px}.consulta-pagination{display:flex;gap:10px;align-items:center;justify-content:flex-end;margin-top:15px}@media(max-width:650px){.consulta-card{align-items:stretch}.consulta-actions{width:100%}.consulta-actions a{flex:1;text-align:center}.consulta-table{min-width:660px}}</style></head>
<body><header class="seller-header"><div class="seller-shell seller-header-inner"><div class="seller-header-left"><img class="seller-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo"><div class="seller-header-title"><h1>Expedientes aprobados</h1><p>Portal Interno JdJP · Consulta e impresión</p></div></div><div class="seller-header-context">Solo lectura · Vo.Bo. Comercial y Cobranza</div><div class="seller-header-actions"><a class="secondary-link" href="./">Mis solicitudes</a></div></div></header>
<main class="seller-shell seller-main">
<section class="intro-card"><div><span class="seller-pill">CONSULTA AUTORIZADA</span><h2><?= $folio===''?'Solicitudes aprobadas':svcaEsc($folio) ?></h2><p>Consulta los expedientes con aprobación final. No permite editar, autorizar, reenviar correos ni cambiar estatus.</p></div>
<?php if($folio!==''):?><a class="secondary-link" href="<?=svcaEsc(svcaLink())?>">Volver a aprobadas</a><?php endif;?></section>
<?php if($error!==''):?><div class="message" role="alert"><?=svcaEsc($error)?></div>
<?php elseif($folio===''):?>
<section class="panel consulta-section"><form class="consulta-toolbar" method="get" action="./expedientes-aprobados.php"><label>Buscar folio, cliente, asesor o contrato<input type="search" name="buscar" value="<?=svcaEsc($buscar)?>" maxlength="100"></label><button class="secondary-button" type="submit">Buscar</button><a class="secondary-link" href="<?=svcaEsc(svcaLink())?>">Actualizar / limpiar</a></form>
<p class="consulta-muted"><?= $total ?> solicitud(es) aprobada(s) · página <?= $page ?></p>
<?php if(!$result):?><p class="empty-state">No hay solicitudes aprobadas que coincidan.</p><?php else:?>
<div class="consulta-table-wrap"><table class="consulta-table"><thead><tr><th>Folio / fecha</th><th>Cliente</th><th>Asesor</th><th>Tipo de contrato</th><th>Estatus</th><th>Expediente</th></tr></thead><tbody>
<?php foreach($result as $r):?><tr><td><strong><?=svcaEsc($r['folio'])?></strong><br><small><?=svcaEsc(substr($r['fecha'],0,10))?></small></td><td><?=svcaEsc($r['cliente'])?></td><td><?=svcaEsc($r['vendedor'])?></td><td><?=svcaEsc($r['tipos'])?></td><td><span class="status-badge approved">APROBADA</span></td><td><a class="request-pdf-button" href="<?=svcaEsc(svcaLink(['folio'=>$r['folio']]))?>">Consultar</a></td></tr><?php endforeach;?>
</tbody></table></div>
<div class="consulta-pagination"><?php if($page>1):?><a class="secondary-link" href="<?=svcaEsc(svcaLink(['buscar'=>$buscar,'pagina'=>$page-1]))?>">Anterior</a><?php endif;?><span><?= $page ?> / <?= max(1,(int)ceil($total/40)) ?></span><?php if($page*40<$total):?><a class="secondary-link" href="<?=svcaEsc(svcaLink(['buscar'=>$buscar,'pagina'=>$page+1]))?>">Siguiente</a><?php endif;?></div>
<?php endif;?></section>
<?php else:?>
<section class="panel consulta-section"><div class="panel-heading"><div><h2><?=svcaEsc($summary['cliente'])?></h2><p><?=svcaEsc($summary['vendedor'])?> · <?=svcaEsc(substr($summary['fecha'],0,10))?></p></div><span class="status-badge approved">APROBADA</span></div>
<h2>Sobreimpresión de contratos</h2>
<p class="consulta-muted">PDF editables regenerados a partir de la solicitud aprobada y su corrida financiera guardada, sin firmas ni fondo. Las ediciones manuales realizadas fuera del portal no se recuperan. Revisar el tipo de contrato y campos pendientes antes de imprimir.</p>
<?php if(!$contracts['adjuntos']):?><p class="consulta-warning">No hay un formato de sobreimpresión confirmado para este expediente. Contacta a Sistemas; no utilizar otro contrato como sustituto.</p><?php endif;?>
<?php foreach($contracts['adjuntos'] as $a):
    $params=['folio'=>$folio,'accion'=>'contrato','numero'=>$a['numero'],'tipo'=>$a['plantilla']];
?><article class="consulta-card"><div><h3><?=svcaEsc($a['tipoContrato'])?> · Componente <?= (int)$a['numero'] ?></h3><small><?=svcaEsc($a['name'])?></small></div><div class="consulta-actions"><a class="request-pdf-button" href="<?=svcaEsc(svcaLink($params))?>" target="_blank" rel="noopener noreferrer">Abrir para imprimir</a><a class="secondary-link" href="<?=svcaEsc(svcaLink(array_replace($params,['accion'=>'vista'])))?>">Visualizar con fondo</a><a class="secondary-link" href="<?=svcaEsc(svcaLink($params+['descarga'=>'1']))?>">Descargar PDF</a></div>
<?php if($a['plantilla']==='CH_PREVISION'):?><div class="consulta-warning" style="width:100%"><strong>Calibración pendiente de confirmación física.</strong> El archivo oficial mantiene las coordenadas anteriores. <a href="<?=svcaEsc(svcaLink(array_replace($params,['accion'=>'prueba','descarga'=>'1'])))?>" class="secondary-link">Descargar prueba de alineación</a> <a href="<?=svcaEsc(svcaLink(array_replace($params,['accion'=>'vista','modo'=>'prueba'])))?>" class="secondary-link">Visualizar prueba con fondo</a><p>Prueba preliminar de Churubusco Previsión: imprimir en fotocopia, no en contrato definitivo. El PDF tiene tamaño Legal (215.9 × 355.6 mm); confirmar las medidas del papel físico y usar escala real 100%, sin ajustar a página. No cambia datos ni fechas.</p></div><?php endif;?>
</article><?php endforeach;?>
<?php if($contracts['avisos']):?><div class="consulta-warning"><strong>Revisión antes de imprimir</strong><ul><?php foreach($contracts['avisos'] as $aviso):?><li><?=svcaEsc($aviso)?></li><?php endforeach;?></ul></div><?php endif;?>
<?php if($permisos['documentos']):?>
<h2>Documentos guardados del expediente</h2>
<?php if(!$files):?><p class="consulta-muted">No hay documentos visibles guardados para este folio.</p><?php endif;?>
<?php foreach($files as $a):$params=['folio'=>$folio,'accion'=>'archivo','archivo'=>$a['id']];?><article class="consulta-card"><div><strong><?=svcaEsc($a['name'])?></strong><br><small><?=number_format((int)$a['size']/1024,1)?> KB</small></div><div class="consulta-actions"><a class="secondary-link" href="<?=svcaEsc(svcaLink($params))?>" target="_blank" rel="noopener noreferrer">Abrir archivo</a><a class="secondary-link" href="<?=svcaEsc(svcaLink($params+['descarga'=>'1']))?>">Descargar</a></div></article><?php endforeach;?>
<?php else:?><p class="consulta-muted">Perfil de impresión: consulta y descarga de sobreimpresiones. Los demás archivos del expediente están reservados a los perfiles de revisión autorizados.</p><?php endif;?>
</section><?php endif;?></main></body></html>
