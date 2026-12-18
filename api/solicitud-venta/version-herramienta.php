<?php
declare(strict_types=1);

/** Huella de los recursos propios y del código que sirve las solicitudes.
 * No lee SharePoint ni datos de clientes; solo los archivos publicados.
 */
function svVersionHerramienta(string $uiRoot, string $apiRoot = __DIR__): string {
    $files = [];
    foreach ([
        'ui' => [$uiRoot, '{php,html,js,css}'],
        'inicio' => [$uiRoot . '/inicio', '{php,js,css}'],
        'vobo' => [$uiRoot . '/vobo', '{php,js,css}'],
        'api' => [$apiRoot, '{php,txt}'],
    ] as $area => [$dir, $ext]) {
        foreach (glob($dir . '/*.' . $ext, GLOB_BRACE) ?: [] as $path) {
            if (is_file($path)) $files[$area . '/' . basename($path)] = @hash_file('sha256', $path) ?: 'no-disponible';
        }
    }
    ksort($files, SORT_STRING);
    return substr(hash('sha256', json_encode($files)), 0, 24);
}

function svVersionRecurso(string $file): string {
    return substr(@hash_file('sha256', $file) ?: 'no-disponible', 0, 20);
}

/** Aviso informativo de la versión ya cargada; no recarga ni toca el borrador.
 * Se recuerda únicamente la versión reconocida, por navegador y entorno.
 */
function svVersionAviso(string $version): string {
    $safe = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
    return <<<HTML
<aside id="svAvisoVersionVigente" role="status" data-version="{$safe}" style="margin:12px auto;padding:12px 16px;max-width:960px;box-sizing:border-box;border:1px solid #bfd7e8;border-radius:10px;background:#f0f7fc;color:#163d59;font:14px/1.45 system-ui,sans-serif;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
  <div><strong>Herramienta actualizada</strong><div>Ya estás utilizando la versión vigente de Solicitud de Venta.</div></div>
  <button id="svEntendidoVersion" type="button" style="min-height:40px;padding:7px 14px;border:1px solid #9bbcd5;background:#fff;border-radius:7px;color:#163d59;font:600 14px system-ui,sans-serif;cursor:pointer">Entendido</button>
</aside>
<script>
(() => {
  const aviso = document.getElementById('svAvisoVersionVigente');
  if (!aviso) return;
  const key = 'sv:version-reconocida:' + location.pathname.split('/')[1];
  try { if (localStorage.getItem(key) === aviso.dataset.version) aviso.style.display = 'none'; } catch (_) {}
  document.getElementById('svEntendidoVersion').addEventListener('click', () => {
    try { localStorage.setItem(key, aviso.dataset.version); } catch (_) {}
    aviso.style.display = 'none';
  });
})();
</script>
HTML;
}
