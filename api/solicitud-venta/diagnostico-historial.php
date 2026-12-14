<?php
declare(strict_types=1);
// Diagnostico temporal: no recibe IDs, rutas ni contenido arbitrarios.
// Utiliza solamente la aplicacion backend existente y la biblioteca verificada.
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
ini_set('display_errors', '0');
if (time() >= strtotime('2026-12-22T00:00:00Z')) { http_response_code(410); exit('Diagnóstico temporal concluido.'); }

require_once __DIR__ . '/autorizacion.php';
svSolicitudRequireAuthentication();
$context = svSolicitudAuthorizationContext(true);
if (empty($context['resolved']) || !svSolicitudTieneRol('ADMINISTRADOR', $context)
    || session_status() !== PHP_SESSION_ACTIVE) {
    http_response_code(403); exit('Acceso exclusivo de administradores.');
}
const SVH_SITE = 'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10';
const SVH_LIST = '5669d421-e7ed-4533-a242-d6aa8687598c';
const SVH_DRIVE = 'b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BAh1GlW7eczRaJC1qqGh1mM';

function svhEsc(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Descarga exclusivamente el archivo ficticio creado por esta prueba.
 * Nunca reenvia la autorizacion de Graph al host de descarga.
 */
function svhGetBytes(string $url, array $headers): array {
    $ch = curl_init($url);
    if ($ch === false) throw new RuntimeException('CURL_INIT');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_TIMEOUT=>12,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_MAXFILESIZE=>16384,
    ]);
    try {
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        if (!is_string($body)) throw new RuntimeException('DOWNLOAD_FAILED');
        return [$code,$body,$redirect];
    } finally { curl_close($ch); }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method,['GET','POST'],true)) { http_response_code(405); exit('Método no permitido.'); }
$result = null;
$pending = '';
if ($method === 'POST') {
    $expected = (string)($_SESSION['svh_probe_csrf'] ?? '');
    $provided = $_POST['csrf'] ?? '';
    if ($expected === '' || !is_string($provided) || !hash_equals($expected,$provided)) {
        http_response_code(403); exit('Sesión de prueba inválida. Abre nuevamente la página.');
    }
    unset($_SESSION['svh_probe_csrf']);
    if ((int)($_SESSION['svh_probe_last'] ?? 0) > time()-120) {
        http_response_code(429); exit('Ya se ejecutó una prueba recientemente.');
    }
    $_SESSION['svh_probe_last'] = time();
    session_write_close();
    $result = [
        'Autenticación de la aplicación'=>'Pendiente',
        'Identificación y lectura de la biblioteca'=>'Pendiente',
        'Creación de archivo ficticio'=>'Pendiente',
        'Lectura y verificación de contenido'=>'Pendiente',
        'Retiro del archivo ficticio'=>'Pendiente',
    ];
    $stage = 'Autenticación de la aplicación';
    $id = ''; $etag = ''; $created = false;
    $name = 'PRUEBA-HISTORIAL-' . bin2hex(random_bytes(16)) . '.txt';
    $body = "Prueba tecnica sin datos personales. " . bin2hex(random_bytes(16)) . "\n";
    $root = 'https://graph.microsoft.com/v1.0/drives/' . rawurlencode(SVH_DRIVE);
    $headers = [];
    try {
        $cfg = svConfig();
        if (strcasecmp($cfg['siteId'], SVH_SITE) !== 0) throw new RuntimeException('SITE_MISMATCH');
        $token = svGraphToken($cfg['tenantId'], $cfg['clientId'], $cfg['clientSecret']);
        $headers = ['Authorization: Bearer '.$token, 'Accept: application/json'];
        $result[$stage] = 'Correcto';
        $stage = 'Identificación y lectura de la biblioteca';
        $lib = svCurlJson('https://graph.microsoft.com/v1.0/sites/'.rawurlencode(SVH_SITE).'/lists/'.rawurlencode(SVH_LIST).'/drive?$select=id,name', 'GET', $headers);
        if (($lib['id']??'') !== SVH_DRIVE || ($lib['name']??'') !== 'Historial_Correcciones_Ventas')
            throw new RuntimeException('LIBRARY_MISMATCH');
        $r = svCurlJson($root.'/root?$select=id,folder','GET',$headers);
        if (empty($r['id']) || !isset($r['folder'])) throw new RuntimeException('ROOT_INVALID');
        $result[$stage] = 'Correcto';
        $stage = 'Creación de archivo ficticio';
        // Nombre aleatorio irrepetible; no existe ninguna ruta de expediente aqui.
        // No reintentar una escritura cuyo resultado sea desconocido.
        $pending = $name;
        $file = svCurlJson($root.'/root:/'.rawurlencode($name).':/content?@microsoft.graph.conflictBehavior=fail','PUT',
            array_merge($headers,['Content-Type: text/plain; charset=utf-8','If-None-Match: *']),$body);
        if (($file['name']??'') !== $name || ($file['parentReference']['driveId']??'') !== SVH_DRIVE
            || ($file['parentReference']['id']??'') !== $r['id'] || empty($file['file'])
            || empty($file['id']) || empty($file['eTag']))
            throw new RuntimeException('UPLOAD_NOT_VERIFIED');
        $id = (string)$file['id']; $etag = (string)$file['eTag']; $created = true;
        $result[$stage] = 'Correcto';
        $stage = 'Lectura y verificación de contenido';
        [$code,$bytes,$redirect] = svhGetBytes($root.'/items/'.rawurlencode($id).'/content',$headers);
        if ($code===302) {
            $u = parse_url($redirect);
            if (!is_array($u) || ($u['scheme']??'') !== 'https' || empty($u['host'])
                || isset($u['user']) || isset($u['pass'])) throw new RuntimeException('BAD_REDIRECT');
            [$code,$bytes] = svhGetBytes($redirect,[]);
        }
        if ($code!==200 || !hash_equals(hash('sha256',$body),hash('sha256',$bytes)))
            throw new RuntimeException('CONTENT_MISMATCH');
        $result[$stage] = 'Correcto';
    } catch (Throwable $e) {
        $result[$stage] = 'No comprobado';
        if (preg_match('/HTTP ([45][0-9]{2})/', $e->getMessage(), $m)) $result[$stage] .= ' (HTTP '.$m[1].')';
        error_log('SV historial diagnóstico: fallo en etapa '.$stage);
    } finally {
        if ($created && $id !== '' && $etag !== '') {
            try {
                // Solo el ID confirmado que devolvio la propia escritura; si
                // alguien lo modifica, If-Match evita eliminarlo.
                svCurlJson($root.'/items/'.rawurlencode($id),'DELETE',array_merge($headers,['If-Match: '.$etag]));
                $result['Retiro del archivo ficticio']='Correcto';
                $pending='';
            } catch (Throwable $e) {
                $result['Retiro del archivo ficticio']='No comprobado';
                error_log('SV historial diagnóstico: retiro no confirmado');
            }
        }
    }
} else {
    $_SESSION['svh_probe_csrf'] = bin2hex(random_bytes(32));
    $csrf = $_SESSION['svh_probe_csrf'];
}
?>
<!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Diagnóstico de historial | Solicitud de Venta</title>
<style>body{font:16px system-ui;color:#30221b;background:#f5f2ee;margin:0;padding:24px}main{max-width:720px;margin:auto;padding:25px;background:white;border:1px solid #ddd5cb;border-radius:14px}h1{font-size:24px}p{line-height:1.5}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid #eee}button{background:#3a1109;color:#fff;padding:12px 18px;border:0;border-radius:8px;font:inherit;cursor:pointer}.ok{color:#196b40}.pending{color:#985322}</style>
<main><h1>Diagnóstico de Historial de Correcciones</h1>
<p>Biblioteca: <strong>Historial_Correcciones_Ventas</strong>. Comprobación temporal exclusiva de administradores. No modifica expedientes de venta ni utiliza datos de clientes.</p>
<?php if ($result===null): ?>
<p>La prueba crea un archivo ficticio, verifica su contenido y retira exclusivamente ese archivo a la papelera de SharePoint. No modifica permisos.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=svhEsc($csrf)?>"><button type="submit">Ejecutar prueba de lectura y escritura</button></form>
<?php else: ?>
<table><thead><tr><th>Verificación</th><th>Resultado</th></tr></thead><tbody>
<?php foreach ($result as $key=>$value): ?><tr><td><?=svhEsc($key)?></td><td class="<?=$value==='Correcto'?'ok':'pending'?>"><?=svhEsc($value)?></td></tr><?php endforeach; ?>
</tbody></table>
<p><strong><?=count(array_filter($result,static fn($v)=>$v==='Correcto'))?> de <?=count($result)?> verificaciones correctas.</strong></p>
<?php if ($pending!==''): ?><p class="pending">Retiro no confirmado. Comprueba en la biblioteca si existe el archivo de prueba <strong><?=svhEsc($pending)?></strong>. No se contiene información de clientes.</p><?php endif; ?>
<p>Este diagnóstico no certifica aún la funcionalidad completa ni las políticas de conservación.</p>
<?php endif; ?>
</main></html>
