<?php

declare(strict_types=1);

require_once rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/api/solicitud-venta/autorizacion.php';
require_once rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/api/solicitud-venta/version-herramienta.php';
svSolicitudRequireAuthentication();
header('Cache-Control: private, no-store, max-age=0');

$user = svSolicitudUsuario();
$name = htmlspecialchars((string) ($user['name'] ?? 'Usuario'), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$voboRole = svSolicitudVoboRole();
$cobranzaVobo = svSolicitudCanCobranzaVobo();
// El módulo nuevo no es una dependencia obligatoria de Mis solicitudes.
$consultaAprobadas = false;
try {
    $consultaPath = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/api/solicitud-venta/consulta-aprobadas.php';
    if (is_file($consultaPath)) {
        require_once $consultaPath;
        $consultaAprobadas = svConsultaAprobadasPermitida($user);
    }
} catch (Throwable $error) {
    error_log('Solicitud Venta: consulta de expedientes no disponible; mantener inicio operativo.');
}
?>
<!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <title>Mis Solicitudes | Jardines de Juan Pablo</title>
  <link rel="stylesheet" href="/assets/css/account-menu.css">
  <link rel="stylesheet" href="./inicio.css?v=<?= svVersionRecurso(__DIR__ . '/inicio.css') ?>">
<style id="svHelpLinkStyle">
.sv-help-link{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:none;min-height:44px;padding:0 11px;color:#19496f;background:#fff;border:1px solid #c9dbea;border-radius:10px;font:700 13px/1.2 "Segoe UI",Arial,sans-serif;text-decoration:none;white-space:nowrap}
.sv-help-link>span:first-child{display:grid;place-items:center;border:1.5px solid currentColor;border-radius:50%;width:18px;height:18px;font-size:13px}
.sv-help-link:hover{background:#eef5fb}.sv-help-link:focus-visible{outline:3px solid #225b8a;outline-offset:2px}
@media(max-width:720px){.sv-help-link{width:44px;min-width:44px;padding:0}.sv-help-link>span:last-child{display:none}}
</style>
</head>
<body>
  <header class="seller-header">
    <div class="seller-shell seller-header-inner">
      <div class="seller-header-left">
        <img class="seller-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
        <div class="seller-header-title">
          <h1>Solicitud de Venta</h1>
          <p>Portal Interno JdJP · Jardines de Juan Pablo</p>
        </div>
      </div>

      <div class="seller-header-context">Captura y seguimiento de solicitudes comerciales</div>

      <div class="seller-header-actions">
        <a class="secondary-link jdjp-portal-link" href="/" aria-label="Regresar al portal" title="Regresar al portal"><svg class="jdjp-portal-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9.5 21v-7h5v7"></path></svg><span class="jdjp-portal-label" aria-hidden="true">Portal</span></a>
        <a class="sv-help-link" href="/solicitud-venta/ayuda/" target="_blank" rel="noopener" aria-label="Ayuda: videoinstructivos (nueva pestaña)" title="Ayuda: videoinstructivos"><span aria-hidden="true">?</span><span>Ayuda</span></a>
        <details class="account-menu">
          <summary class="account-trigger" aria-label="Abrir menu de usuario" title="<?= $name ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="12" cy="8" r="4" fill="currentColor" />
              <path d="M4 20c0-4.1 3.6-6 8-6s8 1.9 8 6v1H4z" fill="currentColor" />
            </svg>
          </summary>
          <div class="account-menu-panel">
            <div class="account-menu-info"><strong><?= $name ?></strong><span><?= $email ?></span></div>
            <a class="account-menu-logout" href="/logout.php">Cerrar sesión</a>
          </div>
        </details>
      </div>
    </div>
  </header>

  <main class="seller-shell seller-main">
    <?= svVersionAviso(svVersionHerramienta(dirname(__DIR__))) ?>
    <section class="intro-card">
      <div>
        <span class="seller-pill">SOLICITUD DE VENTA</span>
        <h2>Mis solicitudes</h2>
        <p>Crea una solicitud nueva, consulta su seguimiento o revisa autorizaciones cuando tu perfil tenga acceso.</p>
      </div>
      <button id="btnRecargar" type="button" class="secondary-button">Actualizar</button>
    </section>

    <section class="menu-grid" aria-label="Opciones de Solicitud de Venta">
      <a id="newRequestLink" class="menu-card menu-card-new" href="/solicitud-venta/?nuevo=1">
        <span class="menu-icon">＋</span>
        <div><strong>Nueva solicitud</strong><span>Iniciar una nueva captura de venta.</span></div>
      </a>
      <button class="menu-card menu-card-filter active" type="button" data-view="pendientes">
        <span class="menu-icon">◷</span>
        <div><strong>Solicitudes pendientes</strong><span><b id="countPendientes">0</b> en seguimiento.</span></div>
      </button>
      <button class="menu-card menu-card-filter" type="button" data-view="aprobadas">
        <span class="menu-icon">✓</span>
        <div><strong>Solicitudes aprobadas</strong><span><b id="countAprobadas">0</b> con aprobación final.</span></div>
      </button>
      <a class="menu-card" href="./cierre-operativo.php">
        <span class="menu-icon" aria-hidden="true">✓</span>
        <div><strong>Cierre de contratos</strong><span>Validar impresión, captura en ProcaP y entrega de solicitudes aprobadas.</span></div>
      </a>
      <?php if ($consultaAprobadas): ?>
      <a class="menu-card menu-card-vobo" href="./expedientes-aprobados.php">
        <span class="menu-icon" aria-hidden="true">✓</span>
        <div><strong>Expedientes aprobados</strong><span>Consultar las solicitudes con aprobación final y sobreimpresiones según tu permiso.</span></div>
      </a>
      <?php endif; ?>
      <a class="menu-card" href="/solicitud-venta/ayuda/" target="_blank" rel="noopener">
        <span class="menu-icon" aria-hidden="true">?</span>
        <div><strong>Ayuda y capacitación</strong><span>Videoinstructivos de captura, financiamiento, firmas y Vo.Bo.</span></div>
      </a>
      <?php if ($voboRole !== ''): ?>
      <a class="menu-card menu-card-vobo" href="/solicitud-venta/vobo/?etapa=comercial">
        <span class="menu-icon">✓</span>
        <div><strong>Vo.Bo. Comercial</strong><span>Revisar solicitudes pendientes como <?= htmlspecialchars($voboRole, ENT_QUOTES, 'UTF-8') ?>.</span></div>
      </a>
      <?php endif; ?>
      <?php if ($cobranzaVobo): ?>
      <a class="menu-card menu-card-vobo" href="/solicitud-venta/vobo/?etapa=cobranza">
        <span class="menu-icon">$</span>
        <div><strong>Vo.Bo. Cobranza</strong><span>Revisar solicitudes autorizadas por Comercial y pendientes de Cobranza.</span></div>
      </a>
      <?php endif; ?>
    </section>

    <div id="message" class="message" role="status"></div>

    <section class="panel">
      <div class="panel-heading">
        <div>
          <h2 id="listTitle">Solicitudes pendientes</h2>
          <p id="listSubtitle">Cargando tus solicitudes...</p>
        </div>
      </div>
      <div id="requestsList" class="requests-list"></div>
      <div id="emptyState" class="empty-state" hidden>No hay solicitudes en esta sección.</div>
    </section>
  </main>

  <script src="./inicio.js?v=<?= svVersionRecurso(__DIR__ . '/inicio.js') ?>"></script>
</body>
</html>
