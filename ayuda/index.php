<?php
declare(strict_types=1);
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
svSolicitudRequireAuthentication();
$user=svSolicitudUsuario();
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/catalogo.php';
$catalogo=svAyudaEscenarios();$videos=svAyudaVideos();
$h=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
$groups=array_values(array_unique(array_column($catalogo,'grupo')));
?>
<!doctype html>
<html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Ayuda y capacitación | Solicitud de Venta · JdJP</title>
<link rel="stylesheet" href="../inicio/inicio.css?v=<?= $h(substr((string)hash_file('sha256',__DIR__.'/../inicio/inicio.css'),0,20)) ?>">
<link rel="stylesheet" href="/assets/css/account-menu.css">
<link rel="stylesheet" href="styles.css?v=20261209">
<style>.seller-tool-return{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 16px}.seller-tool-return .secondary-link{display:inline-flex;min-height:44px;align-items:center;justify-content:center}.seller-tool-return .secondary-link:focus-visible{outline:3px solid #225b8a;outline-offset:2px}</style>
</head><body>
  <header class="seller-header">
    <div class="seller-shell seller-header-inner">
      <div class="seller-header-left">
        <img class="seller-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
        <div class="seller-header-title">
          <h1>Ayuda y capacitación</h1>
          <p>Portal Interno JdJP · Jardines de Juan Pablo</p>
        </div>
      </div>

      <div class="seller-header-context">Videoinstructivos de Solicitud de Venta</div>

      <div class="seller-header-actions">
        <a class="secondary-link jdjp-portal-link" href="/" aria-label="Regresar al portal" title="Regresar al portal"><svg class="jdjp-portal-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9.5 21v-7h5v7"></path></svg><span class="jdjp-portal-label" aria-hidden="true">Portal</span></a>
        <details class="account-menu">
          <summary class="account-trigger" aria-label="Abrir menu de usuario" title="<?= $h((string) ($user['name'] ?? 'Usuario')) ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="12" cy="8" r="4" fill="currentColor" />
              <path d="M4 20c0-4.1 3.6-6 8-6s8 1.9 8 6v1H4z" fill="currentColor" />
            </svg>
          </summary>
          <div class="account-menu-panel">
            <div class="account-menu-info"><strong><?= $h((string) ($user['name'] ?? 'Usuario')) ?></strong><span><?= $h((string) ($user['email'] ?? '')) ?></span></div>
            <a class="account-menu-logout" href="/logout.php">Cerrar sesión</a>
          </div>
        </details>
      </div>
    </div>
  </header>
<main class="shell">
<nav class="seller-tool-return" aria-label="Navegación de la herramienta"><a class="secondary-link" href="../inicio/">← Regresar a Mis solicitudes</a></nav>
<section class="hero"><p class="eyebrow">CENTRO DE AYUDA</p><h1>¿Cómo realizar una solicitud?</h1><p>Consulta el caso que necesitas, reproduce los videos y vuelve a tu captura sin perder la pantalla original.</p><p class="note">Grabaciones del 8 de diciembre de 2026, con datos ficticios y sesión simulada. Algunos detalles visuales pueden diferir de la versión actual. No certifican la entrega real de correo.</p></section>
<div class="search"><label for="buscar">Buscar por tema</label><input id="buscar" type="search" placeholder="Ej. crédito, firma remota, corregir..." autocomplete="off"><div id="conteo" role="status" aria-live="polite"><?= count($catalogo) ?> temas de ayuda</div></div>
<?php foreach($groups as $group): ?>
<section class="group" aria-label="<?= $h($group) ?>"><h2><?= $h($group) ?></h2><div class="grid">
<?php foreach($catalogo as $key=>$item):if($item['grupo']!==$group)continue;$parts=$videos[$key]??[]; ?>
<article class="topic" id="<?= $h($key) ?>" data-search="<?= $h(implode(' ',[$item['titulo'],$item['grupo'],$item['detalle'],$item['etiquetas']])) ?>">
<div class="topic-head"><span class="play" aria-hidden="true">▶</span><div><h3><?= $h($item['titulo']) ?></h3><p><?= $h($item['detalle']) ?></p></div></div>
<?php if(!$parts): ?><p class="pending">Video pendiente de publicación.</p>
<?php else: ?><details><summary>Ver video<?= count($parts)>1?'s ('.count($parts).' partes)':'' ?></summary><div class="players">
<?php foreach($parts as $part): ?><div class="part"><p>Parte <?= $part['part'] ?><?= $part['duration']>0?' · '.gmdate('i:s',$part['duration']):'' ?></p>
<video controls playsinline preload="none" aria-label="<?= $h($item['titulo'].' parte '.$part['part']) ?>" data-src="video.php?v=<?= $h($part['id']) ?>"></video>
<a class="open" href="video.php?v=<?= $h($part['id']) ?>" target="_blank" rel="noopener">Abrir video en otra pestaña</a></div><?php endforeach; ?>
</div></details><?php endif; ?>
</article><?php endforeach; ?>
</div></section><?php endforeach; ?>
<p id="sin-resultados" hidden>No se encontraron temas con esa búsqueda.</p>
<section class="support"><h2>¿Necesitas más ayuda?</h2><p>Si el problema persiste, registra el folio, el paso y el mensaje de error; repórtalo a Sistemas por el canal interno habitual. Evita compartir datos personales en capturas de pantalla innecesarias.</p></section>
</main><script src="ayuda.js?v=20261209"></script></body></html>
