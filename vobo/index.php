<?php

declare(strict_types=1);

require_once rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/api/solicitud-venta/autorizacion.php';
require_once rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/api/solicitud-venta/version-herramienta.php';

$etapa = strtolower(trim((string) ($_GET['etapa'] ?? '')));
if ($etapa === '') {
    if (svSolicitudCanVobo()) {
        $etapa = 'comercial';
    } elseif (svSolicitudCanCobranzaVobo()) {
        $etapa = 'cobranza';
    } else {
        svSolicitudRequireAuthentication();
        http_response_code(403);
        exit('Tu cuenta no tiene autorización para revisar solicitudes.');
    }
}
if (!in_array($etapa, ['comercial', 'cobranza'], true)) {
    http_response_code(400);
    exit('La etapa de Vo.Bo. indicada no es válida.');
}
if ($etapa === 'cobranza') svSolicitudRequireCobranzaVobo();
else svSolicitudRequireVobo();

header('Cache-Control: no-store, max-age=0');
$user = svSolicitudUsuario();
if (session_status() !== PHP_SESSION_ACTIVE) {
    http_response_code(401);
    exit('La sesión de seguridad no está activa.');
}
if (empty($_SESSION['sv_notification_retry_csrf']) || !is_string($_SESSION['sv_notification_retry_csrf'])) {
    $_SESSION['sv_notification_retry_csrf'] = bin2hex(random_bytes(24));
}
$name = htmlspecialchars((string) ($user['name'] ?? 'Usuario'), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$isCobranza = $etapa === 'cobranza';
$role = htmlspecialchars($isCobranza ? 'COBRANZA' : svSolicitudVoboRole(), ENT_QUOTES, 'UTF-8');
$pageTitle = $isCobranza ? 'Vo.Bo. de Cobranza' : 'Vo.Bo. Comercial';
$introTitle = $isCobranza ? 'Solicitudes pendientes de Cobranza' : 'Solicitudes pendientes de revisión comercial';
$introText = $isCobranza
    ? 'Revisa la solicitud ya autorizada por Comercial antes de emitir el Vo.Bo. final de Cobranza.'
    : 'Revisa la información capturada por el vendedor y los componentes antes de autorizar su envío a Cobranza.';
$pendingStatus = $isCobranza ? 'PENDIENTE COBRANZA' : 'PENDIENTE VOBO';
$decisionTitle = $isCobranza ? 'Decisión de Cobranza' : 'Decisión de Vo.Bo. Comercial';
$decisionText = $isCobranza
    ? 'Aprueba la solicitud si la información y condiciones de cobro son correctas. Si requiere cambios, solicita una corrección indicando el motivo.'
    : 'Aprueba la solicitud si la información comercial es correcta. Al aprobarla pasará a Vo.Bo. de Cobranza.';
$approveLabel = $isCobranza ? 'Aprobar Cobranza' : 'Aprobar Vo.Bo. Comercial';
?>
<!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | Jardines de Juan Pablo</title>
  <link rel="stylesheet" href="/assets/css/account-menu.css">
  <link rel="stylesheet" href="./vobo.css?v=<?= svVersionRecurso(__DIR__ . '/vobo.css') ?>">
  <link rel="stylesheet" href="./vobo-expediente.css?v=<?= svVersionRecurso(__DIR__ . '/vobo-expediente.css') ?>">
<style id="svHelpLinkStyle">
.sv-help-link{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:none;min-height:44px;padding:0 11px;color:#19496f;background:#fff;border:1px solid #c9dbea;border-radius:10px;font:700 13px/1.2 "Segoe UI",Arial,sans-serif;text-decoration:none;white-space:nowrap}
.sv-help-link>span:first-child{display:grid;place-items:center;border:1.5px solid currentColor;border-radius:50%;width:18px;height:18px;font-size:13px}
.sv-help-link:hover{background:#eef5fb}.sv-help-link:focus-visible{outline:3px solid #225b8a;outline-offset:2px}
@media(max-width:720px){.sv-help-link{width:44px;min-width:44px;padding:0}.sv-help-link>span:last-child{display:none}}
</style>
</head>
<body>
  <header class="vobo-header">
    <div class="vobo-shell vobo-header-inner">
      <div class="vobo-header-left">
        <img class="vobo-header-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
        <div class="vobo-header-title">
          <h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
          <p>Portal Interno JdJP · Jardines de Juan Pablo</p>
        </div>
      </div>

      <div class="vobo-header-context"><?= $isCobranza ? 'Revisión financiera y autorización de cobranza' : 'Revisión comercial y autorización de solicitudes' ?></div>

      <div class="vobo-header-actions">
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
  <?= svVersionAviso(svVersionHerramienta(dirname(__DIR__))) ?>

  <main class="vobo-shell vobo-main">
    <section class="intro-card">
      <div><span class="role-pill"><?= $role ?></span><h2><?= htmlspecialchars($introTitle, ENT_QUOTES, 'UTF-8') ?></h2><p><?= htmlspecialchars($introText, ENT_QUOTES, 'UTF-8') ?></p></div>
      <div class="intro-actions"><a href="/solicitud-venta/inicio/" class="secondary-link">← Regresar a Mis solicitudes</a><button id="btnRecargar" type="button" class="secondary-button">Actualizar bandeja</button></div>
    </section>

    <div id="message" class="message" role="status"></div>

    <section id="listPanel" class="panel">
      <div class="panel-heading"><div><h2>Bandeja</h2><p id="listCount">Consultando solicitudes...</p></div></div>
      <div id="requestsList" class="requests-list"></div>
      <div id="emptyState" class="empty-state" hidden>No hay solicitudes pendientes en esta etapa.</div>
      <?php if (!$isCobranza && svSolicitudCanSeguimientoGerencial()): ?>
      <details id="seguimientoGerencial" class="detail-block seguimiento-gerencial">
        <summary><strong>Seguimiento de solicitudes</strong> — consulta gerencial</summary>
        <p class="muted">Una fila por folio. La última modificación no necesariamente coincide con el inicio de la etapa. Esta vista no autoriza ni modifica solicitudes.</p>
        <div class="seguimiento-filtros">
          <label>Buscar folio o asesor<input id="sgBuscar" type="search" placeholder="Folio, asesor"></label>
          <label>Etapa<select id="sgEtapa"><option value="TRAMITE">En trámite (todas)</option><option value="TODAS">Todas, incluidas aprobadas y canceladas</option></select></label>
          <label>Asesor<select id="sgAsesor"><option value="">Todos</option></select></label>
          <label>Sucursal<select id="sgSucursal"><option value="">Todas</option></select></label>
          <label>Fecha desde<input id="sgDesde" type="date"></label>
          <label>Fecha hasta<input id="sgHasta" type="date"></label>
          <button type="button" id="sgRecargar" class="secondary-button">Actualizar seguimiento</button>
        </div>
        <div id="sgResumen" class="summary-grid" aria-live="polite"></div>
        <p id="sgEstado" class="muted" role="status"></p>
        <div class="seguimiento-tabla-wrap"><table class="seguimiento-tabla"><thead><tr><th>Folio / fecha</th><th>Asesor</th><th>Sucursal</th><th>Etapa actual</th><th>Última modificación</th></tr></thead><tbody id="sgFilas"></tbody></table></div>
        <button type="button" id="sgMas" class="secondary-button" hidden>Mostrar más</button>
      </details>
      <?php endif; ?>
      <details class="detail-block" id="historialConsulta">
        <summary><strong>Historial de correcciones por folio</strong></summary>
        <p class="muted">Consulta de evidencia, incluso si la solicitud ya se aprobó. No cambia el estado.</p>
        <label for="historialFolio">Folio de solicitud</label>
        <input id="historialFolio" type="search" placeholder="SV-2026-000001" maxlength="32">
        <button id="historialBuscar" class="secondary-button" type="button">Consultar historial</button>
        <div id="historialResultado" aria-live="polite"></div>
      </details>
      <section class="detail-block" aria-label="Seguimiento de correcciones"><h3>Solicitudes en corrección</h3><p id="correccionesCount" class="muted">Consultando seguimiento...</p><div id="correccionesList" class="requests-list"></div></section>
    </section>

    <section id="detailPanel" class="panel" hidden>
      <div class="panel-heading detail-heading">
        <div><button id="btnBack" type="button" class="back-button">← Regresar a la bandeja</button><h2 id="detailFolio">Solicitud</h2><p id="detailClient"></p></div>
        <span id="detailStatus" class="status-pill"><?= htmlspecialchars($pendingStatus, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div id="summaryGrid" class="summary-grid"></div>
      <section class="detail-block"><h3>Componentes de la venta</h3><div id="componentsList" class="components-list"></div></section>
      <section class="detail-block"><h3>Documentación y firmas</h3><div id="documentsList" class="documents-grid"></div></section>
      <section class="detail-block"><h3>Historial de correcciones</h3><p class="muted">Versiones anteriores resguardadas y diferencias contra la versión actual.</p><button id="historialDetalleBtn" type="button" class="secondary-button">Ver versiones anteriores</button><div id="historialDetalleResultado" aria-live="polite"></div></section>
      <section class="detail-block"><h3>Información capturada</h3><p class="muted">Se muestran únicamente los campos capturados en la solicitud, con los mismos nombres utilizados por el vendedor.</p><div id="detailFields" class="detail-grid"></div></section>

      <?php if (!$isCobranza): ?>
      <section class="detail-block" aria-label="Notificación a Gerencia Comercial">
        <h3>Notificación de Vo.Bo. Comercial</h3>
        <p id="notificacionComercialEstado" class="muted" role="status">Consultando el estado del correo...</p>
        <button id="btnReintentarNotificacion" type="button" class="secondary-button" hidden>Reintentar aviso a Gerencia Comercial</button>
      </section>
      <?php endif; ?>
      <section class="decision-panel" aria-labelledby="decisionTitle">
        <div class="decision-copy"><strong id="decisionTitle"><?= htmlspecialchars($decisionTitle, ENT_QUOTES, 'UTF-8') ?></strong><p><?= htmlspecialchars($decisionText, ENT_QUOTES, 'UTF-8') ?></p></div>
        <div class="decision-actions">
          <button id="btnSolicitarCorreccion" type="button" class="correction-button">Solicitar corrección</button>
          <button id="btnAprobarVobo" type="button" class="approve-button"><?= htmlspecialchars($approveLabel, ENT_QUOTES, 'UTF-8') ?></button>
        </div>
        <div id="correctionPanel" class="correction-panel" hidden>
          <label for="correctionReason">Motivo de corrección</label>
          <textarea id="correctionReason" rows="4" maxlength="2000" placeholder="Describe exactamente qué debe corregir el vendedor."></textarea>
          <p class="correction-help">El motivo será obligatorio y quedará registrado en la solicitud.</p>
          <div class="correction-actions"><button id="btnCancelCorrection" type="button" class="secondary-button">Cancelar</button><button id="btnConfirmCorrection" type="button" class="correction-confirm-button">Enviar a corrección</button></div>
        </div>
      </section>
    </section>
  </main>

  <script>
    window.SOLICITUD_VOBO_ETAPA = <?= json_encode($etapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.SOLICITUD_RETRY_TOKEN = <?= json_encode((string) $_SESSION['sv_notification_retry_csrf']) ?>;
    (() => {
      const nativeFetch = window.fetch.bind(window);
      window.fetch = (input, init) => {
        let target = input;
        if (typeof target === 'string' && target.includes('/api/solicitud-venta/vobo.php') && !/[?&]etapa=/.test(target)) target += `${target.includes('?') ? '&' : '?'}etapa=${encodeURIComponent(window.SOLICITUD_VOBO_ETAPA || 'comercial')}`;
        return nativeFetch(target, init);
      };
    })();
  </script>
  <script src="./vobo.js?v=<?= svVersionRecurso(__DIR__ . '/vobo.js') ?>"></script>
  <script src="./vobo-expediente.js?v=<?= svVersionRecurso(__DIR__ . '/vobo-expediente.js') ?>"></script>
</body>
</html>
