<?php
declare(strict_types=1);
// Incluido exclusivamente después de autorizar y comprobar el folio.
if(!isset($pdfUrl,$tituloVisor,$backUrl,$folio,$vistaPrueba)||!function_exists('svcaEsc')){http_response_code(404);exit;}
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; worker-src 'self' blob:; connect-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; font-src 'self' blob: data:; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Visualizar sobreimpresión | <?=svcaEsc($tituloVisor)?></title>
<link rel="stylesheet" href="./inicio.css?v=20261210-borradores-1"><link rel="stylesheet" href="./visor-sobreimpresion.css?v=20261215-1">
</head><body><header class="seller-header visor-no-print"><div class="seller-shell seller-header-inner"><div class="seller-header-left"><img class="seller-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo"><div class="seller-header-title"><h1>Vista con fondo</h1><p>Revisión de sobreimpresión</p></div></div><div class="seller-header-context"><?=svcaEsc($tituloVisor)?></div><div class="seller-header-actions"><a class="secondary-link" href="<?=svcaEsc($backUrl)?>">Volver al expediente</a></div></div></header>
<main class="seller-shell seller-main visor-no-print"><section class="intro-card"><div><span class="seller-pill">VISTA DE VERIFICACIÓN</span><h2><?=svcaEsc($tituloVisor)?></h2><p><?=svcaEsc($folio)?> · El fondo es solamente una referencia visual.</p></div><a id="visorPrint" class="request-pdf-button" href="<?=svcaEsc($pdfUrl)?>" target="_blank" rel="noopener noreferrer">Abrir PDF para imprimir (sin fondo)</a></section>
<?php if($vistaPrueba):?><p class="visor-aviso">Calibración preliminar: imprimir únicamente en fotocopia o papel de prueba.</p><?php endif;?>
<section class="panel visor-panel" id="visor" data-pdf="<?=svcaEsc($pdfUrl)?>">
<div class="visor-controles"><label>Contrato original en blanco (PDF)<input id="visorFile" type="file" accept=".pdf,application/pdf"></label><label class="visor-toggle"><input id="visorFondo" type="checkbox" checked disabled> Mostrar fondo</label><label>Opacidad del fondo <input id="visorOpacidad" type="range" min="15" max="100" step="5" value="100" disabled></label></div>
<p class="visor-ayuda">Selecciona el original del tipo de contrato indicado. Se procesa localmente en este navegador: no se sube, no se guarda ni se agrega al expediente. No uses un contrato llenado o firmado. Si el tamaño o número de páginas no coincide, se bloquea la superposición.</p>
<div class="visor-navegacion"><button id="visorPrev" class="secondary-button" type="button" disabled>Anterior</button><span id="visorPagina">Página —</span><button id="visorNext" class="secondary-button" type="button" disabled>Siguiente</button></div>
<p id="visorEstado" role="status" aria-live="polite">Cargando PDF sin fondo…</p>
<div id="visorEscena" class="visor-escena" hidden><div id="visorHoja" class="visor-hoja"><canvas id="visorBase" class="visor-base" aria-label="Fondo de contrato original"></canvas><canvas id="visorCampos" class="visor-campos" aria-label="Información de la solicitud aprobada"></canvas></div></div>
<p class="visor-aviso">Para imprimir, abre el PDF de impresión sin fondo. El navegador no puede garantizar la escala de una impresión directa desde esta vista de verificación.</p></section></main>
<div class="visor-solo-print">Esta es una vista de verificación, no un documento para imprimir. Regresa y utiliza “Abrir PDF para imprimir (sin fondo)”.</div>
<script type="module" src="./visor-sobreimpresion.mjs?v=20261215-1"></script></body></html>
