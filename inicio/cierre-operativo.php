<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/cierre-operativo.php';
svSolicitudRequireAuthentication();
$user=svSolicitudUsuario();
if(!svSolicitudEstaAutenticado()||session_status()!==PHP_SESSION_ACTIVE){http_response_code(401);exit('Inicia sesión.');}
if(empty($_SESSION['sv_cierre_csrf'])||!is_string($_SESSION['sv_cierre_csrf']))$_SESSION['sv_cierre_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['sv_cierre_csrf'];
function svcEsc(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function svcParam(array $data,string $key):string{return is_string($data[$key]??null)?trim($data[$key]):'';}
function svcFecha(string $fecha):string{
    try{return (new DateTimeImmutable($fecha))->setTimezone(new DateTimeZone('America/Monterrey'))->format('d/m/Y H:i');}
    catch(Throwable $e){return 'Fecha no disponible';}
}
function svcUrl(array $params=[]): string {return './cierre-operativo.php'.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');}
$method=(string)($_SERVER['REQUEST_METHOD']??'');
if(!in_array($method,['GET','POST'],true)){http_response_code(405);exit('Método no permitido.');}
if($method==='POST'&&!hash_equals($csrf,svcParam($_POST,'csrf'))){http_response_code(403);exit('No se confirmó la sesión. Regresa al cierre operativo e intenta nuevamente.');}
$folio=strtoupper(svcParam($method==='POST'?$_POST:$_GET,'folio'));
if($folio!==''&&!svHistFolio($folio)){http_response_code(400);exit('Folio inválido.');}
$buscar=mb_substr(svcParam($_GET,'buscar'),0,100,'UTF-8');
$filtro=svcParam($_GET,'estado');if(!in_array($filtro,['pendientes','impreso','procap','entregado','completados','todos'],true))$filtro='pendientes';
if($folio!=='')$filtro='todos';
$page=max(1,min(1000,(int)svcParam($_GET,'pagina')));
$error='';$schema='no-disponible';$grupos=[];$result=[];$visible=[];$counts=['impreso'=>0,'procap'=>0,'entregado'=>0,'completados'=>0,'pendientes'=>0,'todos'=>0];
$notice='';
if($method==='GET'&&is_string($_SESSION['sv_cierre_flash']??null)){$notice=$_SESSION['sv_cierre_flash'];unset($_SESSION['sv_cierre_flash']);}
try{
    $ctx=svSolicitudAuthorizationContext($method==='POST');$cfg=svConfig();
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $schema=svCierreEsquema($token,$cfg);
    if($method==='POST'){
        $accion=svcParam($_POST,'accion');
        if($accion==='activar'){
            svCierreCrearColumna($token,$cfg,$user);
            $_SESSION['sv_cierre_flash']='Almacenamiento de cierre activado.';
            header('Location: '.svcUrl(['estado'=>'todos']),true,303);exit;
        }
        if($accion!=='validar'||$schema!=='listo')throw new DomainException('ESQUEMA');
        if($folio==='')throw new DomainException('NO_APROBADA');
        $grupos=svCierreListarGrupos($token,$cfg);
        $ok=svCierreConfirmar($token,$cfg,$folio,svcParam($_POST,'paso'),svcParam($_POST,'revision'),$grupos,$user,$ctx);
        $_SESSION['sv_cierre_flash']=$ok?'Validación registrada correctamente.':'El paso ya estaba validado; se conservó el registro original.';
        header('Location: '.svcUrl(['folio'=>$folio]),true,303);exit;
    }
    if($schema==='listo'){
        $grupos=svCierreListarGrupos($token,$cfg);$result=svCierreBandeja($grupos,$user,$ctx);
        foreach($result as $r){
            $done=$r['estado']['pasos'];$counts['todos']++;
            if($r['error']){$counts['pendientes']++;continue;}
            if(count($done)===3){$counts['completados']++;continue;}
            $counts['pendientes']++;
            foreach(['impreso','procap'] as $p)if(!isset($done[$p]))$counts[$p]++;
            if(isset($done['impreso'],$done['procap'])&&!isset($done['entregado']))$counts['entregado']++;
        }
        $visible=array_values(array_filter($result,static function($r)use($folio,$buscar,$filtro){
            if($folio!==''&&$r['folio']!==$folio)return false;
            if($buscar!==''&&mb_stripos($r['folio'].' '.$r['cliente'].' '.$r['vendedor'].' '.$r['tipos'],$buscar,0,'UTF-8')===false)return false;
            if($filtro==='todos')return true;
            $d=$r['estado']['pasos'];
            if($filtro==='completados')return !$r['error']&&count($d)===3;
            if($filtro==='pendientes')return $r['error']||count($d)<3;
            if($r['error'])return false;
            return !isset($d[$filtro])&&($filtro!=='entregado'||isset($d['impreso'],$d['procap']));
        }));
    }
}catch(DomainException $e){
    http_response_code(in_array($e->getMessage(),['PERMISO','NO_APROBADA'],true)?403:409);
    $error=match($e->getMessage()){
        'PERMISO','NO_APROBADA'=>'El folio o esta acción no están disponibles para tu cuenta.',
        'CAMBIO'=>'El expediente cambió durante la validación. Actualiza y vuelve a intentar.',
        'ORDEN'=>'Primero confirma la impresión y la captura en ProcaP.',
        'ESQUEMA'=>'El almacenamiento de cierre aún no está disponible.',
        'ESTADO'=>'El registro de cierre requiere revisión de Sistemas; no se modificó.',
        default=>'No se pudo confirmar la validación.',
    };
}catch(Throwable $e){
    http_response_code(502);error_log('Solicitud Venta cierre operativo: '.$e->getMessage());
    $error='No fue posible verificar el cierre en SharePoint. Actualiza antes de volver a validar.';
}
$total=count($visible);$page=min($page,max(1,(int)ceil($total/30)));$visible=array_slice($visible,($page-1)*30,30);
$canGlobal=isset($ctx)&&svCierreGlobal($user,$ctx);
$labels=['pendientes'=>'Pendientes de cierre','impreso'=>'Por imprimir','procap'=>'Por capturar en ProcaP','entregado'=>'Listos para entrega','completados'=>'Cierre completo','todos'=>'Todos'];
$acciones=['impreso'=>'Confirmar impresión','procap'=>'Confirmar captura','entregado'=>'Confirmar entrega'];
$requisitos=['impreso'=>'Ventas US / Cobranza','procap'=>'Ventas US / Cobranza','entregado'=>'Vendedor de la solicitud / Gerencia Comercial'];
$qa=basename(dirname(__DIR__))==='solicitud-venta-qa';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cierre de contratos | Jardines de Juan Pablo</title>
<link rel="stylesheet" href="./inicio.css?v=<?=svcEsc(substr((string)hash_file('sha256',__DIR__.'/inicio.css'),0,20))?>">
<link rel="stylesheet" href="/assets/css/account-menu.css">
<style id="svHelpLinkStyle">
.sv-help-link{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:none;min-height:44px;padding:0 11px;color:#19496f;background:#fff;border:1px solid #c9dbea;border-radius:10px;font:700 13px/1.2 "Segoe UI",Arial,sans-serif;text-decoration:none;white-space:nowrap}
.sv-help-link>span:first-child{display:grid;place-items:center;border:1.5px solid currentColor;border-radius:50%;width:18px;height:18px;font-size:13px}
.sv-help-link:hover{background:#eef5fb}.sv-help-link:focus-visible{outline:3px solid #225b8a;outline-offset:2px}
@media(max-width:720px){.sv-help-link{width:44px;min-width:44px;padding:0}.sv-help-link>span:last-child{display:none}}
</style>
<style>
.seller-tool-return{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 16px}.seller-tool-return .secondary-link{display:inline-flex;min-height:44px;align-items:center;justify-content:center}.seller-tool-return .secondary-link:focus-visible{outline:3px solid #225b8a;outline-offset:2px}
.cierre-main{max-width:1180px;margin:0 auto;padding:24px 16px 40px}.cierre-intro{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:18px}.cierre-intro h2{margin:0 0 6px;font-size:24px}.cierre-intro p,.cierre-muted{color:#625c56;line-height:1.45;margin:4px 0}.cierre-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:18px 0}.cierre-stat{display:block;text-decoration:none;color:#233645;background:#fff;border:1px solid #e4dcd2;border-radius:12px;padding:14px}.cierre-stat strong{display:block;font-size:27px;margin:0 0 4px}.cierre-stat.active{border:2px solid #245674;background:#f4f8fb}.cierre-filter{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin:18px 0}.cierre-filter label{display:grid;gap:5px;font-size:13px;font-weight:700;flex:1;min-width:170px}.cierre-filter input,.cierre-filter select{font:inherit;padding:10px;border-radius:8px;border:1px solid #d6cdc4;background:#fff;width:100%}.cierre-list{display:grid;gap:13px}.cierre-card{background:#fff;border:1px solid #e3d9cd;border-radius:12px;padding:17px}.cierre-card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:13px}.cierre-card h3{font-size:17px;margin:0 0 4px}.cierre-card small{color:#615b55;display:block;overflow-wrap:anywhere}.cierre-progress{width:111px;flex:none;display:grid;gap:5px;text-align:right;font-size:12px}.cierre-progress progress{width:100%;height:9px;accent-color:#418355}.cierre-steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.cierre-step{border:1px solid #e2d9d1;border-radius:10px;background:#faf8f5;padding:11px;display:flex;flex-direction:column;gap:6px;min-width:0}.cierre-step.done{border-color:#b9d7c5;background:#f1f8f3}.cierre-step strong{font-size:14px;color:#233645}.cierre-step .estado{font-size:12px;font-weight:700;color:#635e58}.cierre-step.done .estado{color:#257348}.cierre-step form{margin-top:auto}.cierre-button{cursor:pointer;padding:10px 12px;border:0;border-radius:8px;background:#235773;color:white;font:700 13px system-ui;min-height:40px;width:100%}.cierre-button:hover{background:#194760}.cierre-alert{padding:13px;border-radius:9px;margin:12px 0;background:#fff6df;border:1px solid #e8c777;color:#654413}.cierre-alert.ok{background:#eaf7ef;border-color:#abd2b9;color:#205b37}.cierre-pagination{display:flex;gap:13px;align-items:center;justify-content:end;margin:15px 0}.cierre-badge{padding:6px 9px;background:#f5eddf;color:#6c532e;font-size:12px;font-weight:800;border-radius:999px}.cierre-badge.done{background:#e5f4e9;color:#20673a}@media(max-width:780px){.cierre-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.cierre-steps{grid-template-columns:1fr}.cierre-intro{flex-wrap:wrap}.cierre-card{padding:14px}}
</style></head>
<body>
<header class="seller-header">
    <div class="seller-shell seller-header-inner">
      <div class="seller-header-left">
        <img class="seller-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
        <div class="seller-header-title">
          <h1>Cierre de contratos</h1>
          <p>Portal Interno JdJP · Jardines de Juan Pablo</p>
        </div>
      </div>

      <div class="seller-header-context">Seguimiento posterior a la aprobación</div>

      <div class="seller-header-actions">
        <a class="secondary-link jdjp-portal-link" href="/" aria-label="Regresar al portal" title="Regresar al portal"><svg class="jdjp-portal-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9.5 21v-7h5v7"></path></svg><span class="jdjp-portal-label" aria-hidden="true">Portal</span></a>
        <a class="sv-help-link" href="/solicitud-venta/ayuda/" target="_blank" rel="noopener" aria-label="Ayuda: videoinstructivos (nueva pestaña)" title="Ayuda: videoinstructivos"><span aria-hidden="true">?</span><span>Ayuda</span></a>
        <details class="account-menu">
          <summary class="account-trigger" aria-label="Abrir menu de usuario" title="<?= svcEsc((string) ($user['name'] ?? 'Usuario')) ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="12" cy="8" r="4" fill="currentColor" />
              <path d="M4 20c0-4.1 3.6-6 8-6s8 1.9 8 6v1H4z" fill="currentColor" />
            </svg>
          </summary>
          <div class="account-menu-panel">
            <div class="account-menu-info"><strong><?= svcEsc((string) ($user['name'] ?? 'Usuario')) ?></strong><span><?= svcEsc((string) ($user['email'] ?? '')) ?></span></div>
            <a class="account-menu-logout" href="/logout.php">Cerrar sesión</a>
          </div>
        </details>
      </div>
    </div>
  </header>
<main class="cierre-main">
<nav class="seller-tool-return" aria-label="Navegación de la herramienta"><a class="secondary-link" href="./">← Regresar a Mis solicitudes</a><?php if($canGlobal):?><a class="secondary-link" href="./expedientes-aprobados.php">Expedientes aprobados</a><?php endif;?></nav>
<?php if($qa):?><p class="cierre-alert"><strong>QA · Solo datos ficticios. No modifica producción.</strong></p><?php endif;?>
<div class="cierre-intro"><div><h2>Seguimiento posterior a la aprobación</h2><p><?= $canGlobal?'Solicitudes aprobadas de todas las áreas autorizadas.':'Consulta el cierre de tus solicitudes aprobadas.' ?> La aprobación comercial y de Cobranza permanece intacta.</p></div></div>
<?php if($error!==''):?><div class="cierre-alert" role="alert"><?=svcEsc($error)?> <a href="<?=svcEsc(svcUrl($folio!==''?['folio'=>$folio]:[]))?>">Actualizar</a></div><?php endif;?>
<?php if($notice!==''&&$error===''):?><div class="cierre-alert ok" role="status"><?=svcEsc($notice)?></div><?php endif;?>
<?php if($schema==='faltante'||$schema==='incompatible'):?>
<section class="panel"><h3>Almacenamiento de validaciones pendiente</h3><p>Se utiliza una columna de la lista de Solicitudes de Venta de este ambiente. No se crea otra lista ni se cambian los folios existentes.</p>
<?php if($schema==='faltante'&&svCierreConfigura($user)):?><form method="post" action="./cierre-operativo.php"><input type="hidden" name="csrf" value="<?=svcEsc($csrf)?>"><input type="hidden" name="accion" value="activar"><button type="submit" class="secondary-button">Activar almacenamiento de cierre</button></form><?php else:?><p>Solicita a Sistemas verificar la configuración.</p><?php endif;?></section>
<?php elseif($schema==='listo'&&$error===''):?>
<div class="cierre-stats">
<?php foreach(['impreso','procap','entregado','completados'] as $k):?><a class="cierre-stat <?=$filtro===$k?'active':''?>" href="<?=svcEsc(svcUrl(['estado'=>$k]))?>"><strong><?= (int)$counts[$k] ?></strong><?=svcEsc($labels[$k])?></a><?php endforeach;?>
</div>
<form method="get" action="./cierre-operativo.php" class="cierre-filter"><label>Buscar folio, cliente o vendedor<input name="buscar" value="<?=svcEsc($folio?:$buscar)?>" placeholder="Ej. SV-2026-000084"></label><label>Estado<select name="estado"><?php foreach($labels as $k=>$label):?><option value="<?=svcEsc($k)?>" <?=$filtro===$k?'selected':''?>><?=svcEsc($label)?> (<?= (int)$counts[$k] ?>)</option><?php endforeach;?></select></label><button type="submit" class="secondary-button">Buscar</button><a class="secondary-link" href="./cierre-operativo.php">Ver pendientes</a></form>
<p class="cierre-muted"><?= $total ?> solicitud(es) · Confirma la impresión y captura de todos los componentes antes de confirmar la entrega de todos los contratos.</p>
<div class="cierre-list">
<?php if(!$visible):?><section class="panel"><p>No hay solicitudes visibles que coincidan con la consulta.</p></section><?php endif;?>
<?php foreach($visible as $r):$pasos=$r['estado']['pasos'];$n=count($pasos);$completo=!$r['error']&&$n===3;?>
<article class="cierre-card"><div class="cierre-card-head"><div><h3><?=svcEsc($r['folio'])?> · <?=svcEsc($r['cliente'])?></h3><small><?=svcEsc($r['vendedor'])?> · <?=svcEsc(substr($r['fecha'],0,10))?> · <?= (int)$r['componentes'] ?> componente(s) · <?=svcEsc($r['tipos'])?></small>
<?php if($canGlobal):?><a class="secondary-link" style="display:inline-flex;margin-top:7px" href="./expedientes-aprobados.php?folio=<?=rawurlencode($r['folio'])?>">Consultar expediente</a><?php endif;?></div><div class="cierre-progress"><span class="cierre-badge <?=$completo?'done':''?>"><?=$r['error']?'REVISIÓN':($completo?'CIERRE COMPLETO':'APROBADA · EN CIERRE')?></span><progress max="3" value="<?=$n?>" aria-label="<?=$n?> de 3 pasos validados"></progress><span><?=$n?> de 3 pasos</span></div></div>
<?php if($r['error']):?><p class="cierre-alert">El registro requiere revisión de Sistemas. No se pueden añadir validaciones hasta resolverlo.</p><?php else:?>
<div class="cierre-steps">
<?php foreach(SV_CIERRE_PASOS as $k=>$label):$done=$pasos[$k]??null;$puede=svCierreDisponible($k,$r['permisos'],$r['estado'])&&$r['revision']!=='';?>
<section class="cierre-step <?=$done?'done':''?>"><strong><?=svcEsc($label)?></strong>
<?php if($done):?><span class="estado">✓ VALIDADO</span><small><?=svcEsc($done['correo'])?></small><small><?=svcEsc(svcFecha($done['fecha']))?></small>
<?php elseif($puede):?><span class="estado">PENDIENTE</span><small><?=svcEsc($requisitos[$k])?></small><form method="post" action="./cierre-operativo.php"><input type="hidden" name="csrf" value="<?=svcEsc($csrf)?>"><input type="hidden" name="accion" value="validar"><input type="hidden" name="folio" value="<?=svcEsc($r['folio'])?>"><input type="hidden" name="paso" value="<?=svcEsc($k)?>"><input type="hidden" name="revision" value="<?=svcEsc($r['revision'])?>"><button class="cierre-button" type="submit"><?=svcEsc($acciones[$k])?></button></form>
<?php else:?><span class="estado"><?= $k==='entregado'&&(!isset($pasos['impreso'])||!isset($pasos['procap']))?'ESPERA IMPRESIÓN Y CAPTURA':'PENDIENTE' ?></span><small><?=svcEsc($requisitos[$k])?></small><?php endif;?>
</section><?php endforeach;?></div><?php endif;?>
</article><?php endforeach;?>
</div>
<div class="cierre-pagination"><?php if($page>1):?><a class="secondary-link" href="<?=svcEsc(svcUrl(['folio'=>$folio,'buscar'=>$buscar,'estado'=>$filtro,'pagina'=>$page-1]))?>">Anterior</a><?php endif;?><span><?=$page?> / <?=max(1,(int)ceil($total/30))?></span><?php if($page*30<$total):?><a class="secondary-link" href="<?=svcEsc(svcUrl(['folio'=>$folio,'buscar'=>$buscar,'estado'=>$filtro,'pagina'=>$page+1]))?>">Siguiente</a><?php endif;?></div>
<?php endif;?>
</main></body></html>
