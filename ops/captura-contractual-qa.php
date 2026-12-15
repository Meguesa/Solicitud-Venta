<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
require_once __DIR__.'/lib/consulta-aprobadas.php';
require_once __DIR__.'/lib/captura-contractual-lib.php';
svSolicitudRequireAuthentication();
if(!svSolicitudEstaAutenticado()||!svConsultaAprobadasPermisos(svSolicitudUsuario())['documentos']){http_response_code(403);exit('Acceso exclusivo a perfiles de revisión autorizados.');}
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);exit;}
$tpl=$method==='POST'?($_POST['tipo']??''):($_GET['tipo']??'AF_PREVISION');
if(!is_string($tpl)||!isset(svContratoMapas()[$tpl])){http_response_code(400);exit('Formato inválido.');}
$input=$method==='POST'?($_POST['dato']??[]):svccEjemplos();
if(!is_array($input)){http_response_code(400);exit('Datos inválidos.');}
$groups=['captura'=>'Información de la solicitud','operacion'=>'Servicio por componente','corporativo'=>'Configuración corporativa (Sistemas/Dirección)','firma'=>'Formalización del contrato','procap'=>'Identificador de ProcaP'];
$defs=svccControles($tpl);$r=svccRender($tpl,$input);$total=count(svContratoMapas()[$tpl]['campos']);
function svccEsc(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function svccNum($v):string{return svContratoPdfNum((float)$v);}
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Captura complementaria de contratos · QA</title><link rel="stylesheet" href="./inicio.css"><style>
.cc-wrap{max-width:1050px;margin:20px auto;padding:0 16px}.cc-card{background:#fffaf2;border:1px solid #ded1c1;border-radius:14px;padding:20px;margin:16px 0}.cc-warning{background:#fff3d9;border-left:4px solid #b6781c;padding:12px}.cc-tabs{display:flex;gap:8px;flex-wrap:wrap}.cc-tabs a{padding:9px 12px;border:1px solid #d0bca8;border-radius:8px;color:#254e6a;text-decoration:none}.cc-tabs .active{background:#254e6a;color:white}.cc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}.cc-grid label{display:grid;gap:5px;font-weight:600}.cc-grid input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cdbdaa;border-radius:7px;font:inherit}.cc-sheet{position:relative;aspect-ratio:612/1008;max-width:920px;margin:15px auto;background:white;box-shadow:0 2px 10px #0003;overflow:hidden}.cc-sheet img,.cc-sheet svg{position:absolute;inset:0;width:100%;height:100%}.cc-demo{position:absolute;right:12px;top:12px;z-index:3;color:#9e2b1b;border:2px solid #9e2b1b;background:#fff;padding:4px 8px;font-size:12px;font-weight:800}.cc-print{display:none}@media print{body>*:not(.cc-print){display:none!important}.cc-print{display:block!important}}
</style></head><body><header class="seller-header"><div class="seller-shell seller-header-inner"><div class="seller-header-title"><h1>Captura complementaria de contratos</h1><p>Propuesta funcional · ambiente QA</p></div><a class="secondary-link" href="./expedientes-aprobados.php">Volver a expedientes</a></div></header>
<main class="cc-wrap"><div class="cc-warning"><strong>DEMOSTRACIÓN CON DATOS FICTICIOS</strong><p>No guarda información, no modifica solicitudes reales, no genera contratos oficiales ni envía correos. Los datos notariales y de firma son ficticios. No ingresar datos personales.</p></div>
<section class="cc-card"><h2>Tipo de contrato</h2><nav class="cc-tabs"><?php foreach(svContratoMapas() as $k=>$map):?><a class="<?=$tpl===$k?'active':''?>" href="?tipo=<?=svccEsc($k)?>"><?=svccEsc(svContratoEtiquetaPlantilla($k))?></a><?php endforeach;?></nav></section>
<section class="cc-card"><h2><?=svccEsc(svContratoEtiquetaPlantilla($tpl))?></h2><p>Campos complementarios por formato. Los demás datos tendrán origen en la solicitud aprobada. Aquí se muestran las diferentes etapas juntas únicamente para probar el llenado.</p><form method="post" action="./captura-contractual-qa.php"><input type="hidden" name="tipo" value="<?=svccEsc($tpl)?>">
<?php foreach($groups as $group=>$label):$subset=array_filter($defs,static fn($d)=>$d[0]===$group);if(!$subset)continue;?>
<h3><?=svccEsc($label)?></h3><div class="cc-grid"><?php foreach($subset as $key=>$d):?><label><?=svccEsc($d[1])?><input name="dato[<?=svccEsc($key)?>]" type="<?=svccEsc($d[2])?>" value="<?=svccEsc($r['captura'][$key]??'')?>" maxlength="120"><?php if(isset($r['errores'][$key])):?><small><?=svccEsc($r['errores'][$key])?></small><?php endif;?></label><?php endforeach;?></div><?php endforeach;?>
<p><button class="request-pdf-button" type="submit">Comprobar llenado de ejemplo</button> <a class="secondary-link" href="?tipo=<?=svccEsc($tpl)?>">Restablecer ejemplo</a></p></form></section>
<section class="cc-card"><h2>Contrato con información de ejemplo</h2><p><strong><?= $total-count($r['pendientes']) ?> de <?= $total ?> campos con texto imprimible</strong> · Datos ficticios.</p>
<?php if($r['pendientes']):?><p class="cc-warning">Pendientes o requieren revisar longitud: <?=svccEsc(implode(', ',str_replace('_',' ',$r['pendientes'])))?>.</p><?php endif;?>
<?php foreach($r['vista'] as $pg=>$lines):?><p>Página <?= (int)$pg ?> de <?= count($r['vista']) ?></p><div class="cc-sheet"><img loading="lazy" src="./fondo.php?tipo=<?=svccEsc($tpl)?>&amp;pagina=<?=(int)$pg?>" alt="Escaneo del contrato"><svg viewBox="0 0 612 1008" xmlns="http://www.w3.org/2000/svg"><?php foreach($lines as $line):if($line['texto']===''||$line['width']<=0)continue;?><text x="<?=svccNum($line['x'])?>" y="<?=svccNum($line['y'])?>" font-size="<?=svccNum($line['size'])?>" textLength="<?=svccNum($line['width'])?>" lengthAdjust="spacingAndGlyphs" font-family="Helvetica,Arial,sans-serif" fill="#000" xml:space="preserve"><?=svccEsc($line['texto'])?></text><?php endforeach;?></svg><span class="cc-demo">FICTICIO — NO IMPRIMIR</span></div><?php endforeach;?></section></main><div class="cc-print">Demostración QA. No es un contrato oficial.</div></body></html>
