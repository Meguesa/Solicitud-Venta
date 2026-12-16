<?php
declare(strict_types=1);
// Fuente: Meguesa/Solicitud-Venta, qa-pwa/sv-pilot.php. Solo datos sintéticos.
if (PHP_SAPI !== 'cli' && !defined('QA_AUTH_VERSION')) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}
const SVQA_VERSION = 1;
const SVQA_MAX_RECORDS = 500;
const SVQA_FIELDS = [
    'tipoSolicitud' => ['SERVICIO','LOTE','NICHO'],
    'tipoOperacion' => ['PREVISION','USO INMEDIATO'],
    'lugar' => ['CHURUBUSCO','AGUA FRIA','PARQUE'],
    'formaPago' => ['CONTADO','CREDITO'],
];

function svqa_payload($input): ?array {
    if (!is_array($input) || count($input) !== count(SVQA_FIELDS) + 2 ||
        ($input['schema'] ?? null) !== SVQA_VERSION ||
        !is_string($input['id'] ?? null) ||
        !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $input['id'])) return null;
    $result = ['schema' => SVQA_VERSION, 'id' => $input['id']];
    foreach (SVQA_FIELDS as $name => $choices) {
        if (!is_string($input[$name] ?? null) || !in_array($input[$name], $choices, true)) return null;
        $result[$name] = $input[$name];
    }
    return $result;
}

function svqa_private_dir(string $path): bool {
    clearstatcache(true, $path);
    return !is_link($path) && is_dir($path) && realpath($path) === $path &&
        (fileperms($path) & 0077) === 0 && is_writable($path);
}

function svqa_make_dir(string $path): bool {
    if (is_link($path)) return false;
    if (!is_dir($path) && !@mkdir($path, 0700)) {
        clearstatcache(true, $path);
        if (!is_dir($path)) return false;
    }
    return svqa_private_dir($path);
}

// $base is the private, preexisting QA configuration directory in HTTP.
// Receipts are scoped to the validated account using a directory name derived from the account UUID.
// Neither client identity nor personal data is accepted in the payload or receipt.
function svqa_store(string $base, string $accountId, array $payload, int $now): array {
    $payload = svqa_payload($payload);
    if ($payload === null || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $accountId) || $now <= 0)
        return ['status' => 400, 'result' => 'invalid'];
    $oldMask = umask(0077);
    $lock = null;
    $temp = null;
    try {
        if (!svqa_private_dir($base)) return ['status' => 503, 'result' => 'storage_unavailable'];
        $root = $base . '/sv-demo-receipts';
        if (!svqa_make_dir($root)) return ['status' => 503, 'result' => 'storage_unavailable'];
        $dir = $root . '/' . hash('sha256', $accountId);
        if (!svqa_make_dir($dir)) return ['status' => 503, 'result' => 'storage_unavailable'];
        $lockPath = $dir . '/.lock';
        if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath)))
            return ['status' => 503, 'result' => 'storage_unavailable'];
        $lock = @fopen($lockPath, 'c');
        if (!is_resource($lock) || !@chmod($lockPath, 0600) || !flock($lock, LOCK_EX))
            return ['status' => 503, 'result' => 'storage_unavailable'];
        $path = $dir . '/' . $payload['id'] . '.json';
        clearstatcache(true, $path);
        if (is_link($path)) return ['status' => 503, 'result' => 'storage_unavailable'];
        if (file_exists($path)) {
            if (!is_file($path) || realpath($path) !== $path || (fileperms($path) & 0077) !== 0 ||
                !is_readable($path) || filesize($path) > 2048) return ['status' => 503, 'result' => 'storage_unavailable'];
            $stored = json_decode((string) file_get_contents($path), true);
            if (!is_array($stored) || !is_int($stored['receivedAt'] ?? null) || $stored['receivedAt'] <= 0 ||
                svqa_payload($stored['payload'] ?? null) !== ($stored['payload'] ?? null))
                return ['status' => 503, 'result' => 'storage_unavailable'];
            if ($stored['payload'] !== $payload) return ['status' => 409, 'result' => 'conflict'];
            return ['status' => 200, 'result' => 'duplicate', 'receipt' => [
                'id' => $payload['id'], 'receivedAt' => $stored['receivedAt']]];
        }
        $records = glob($dir . '/*.json');
        if ($records === false) return ['status' => 503, 'result' => 'storage_unavailable'];
        if (count($records) >= SVQA_MAX_RECORDS) return ['status' => 507, 'result' => 'limit'];
        $json = json_encode(['payload' => $payload, 'receivedAt' => $now], JSON_THROW_ON_ERROR) . "\n";
        $temp = @tempnam($dir, '.receipt-');
        if (!is_string($temp) || dirname($temp) !== $dir || !@chmod($temp, 0600) ||
            @file_put_contents($temp, $json, LOCK_EX) !== strlen($json) || !@rename($temp, $path))
            return ['status' => 503, 'result' => 'storage_unavailable'];
        $temp = null;
        clearstatcache(true, $path);
        if (!is_file($path) || (fileperms($path) & 0077) !== 0)
            return ['status' => 503, 'result' => 'storage_unavailable'];
        return ['status' => 201, 'result' => 'created', 'receipt' => ['id' => $payload['id'], 'receivedAt' => $now]];
    } catch (Throwable $error) {
        return ['status' => 503, 'result' => 'storage_unavailable'];
    } finally {
        if (is_string($temp)) @unlink($temp);
        if (is_resource($lock)) { @flock($lock, LOCK_UN); fclose($lock); }
        umask($oldMask);
    }
}

// Called from the authenticated QA router after host, method and session checks.
function svqa_dispatch(?array $profile): void {
    if ($profile === null) qa_json(401, ['ok' => false, 'sv_pilot_version' => SVQA_VERSION]);
    if (!qa_csrf_ok($_SERVER['HTTP_X_JJP_QA_CSRF'] ?? null, $_SESSION['csrf'] ?? null))
        qa_json(403, ['ok'=>false, 'sv_pilot_version' => SVQA_VERSION]);
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json' ||
        (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048)
        qa_json(400, ['ok'=>false, 'sv_pilot_version' => SVQA_VERSION]);
    $body = file_get_contents('php://input', false, null, 0, 2049);
    $payload = is_string($body) && strlen($body) <= 2048 ? svqa_payload(json_decode($body, true)) : null;
    if ($payload === null) qa_json(400, ['ok'=>false, 'sv_pilot_version' => SVQA_VERSION]);
    $accountId = strtolower($profile['id']);
    session_write_close();
    $result = svqa_store(QA_PRIVATE, $accountId, $payload, time());
    $response = ['ok' => $result['status'] < 300, 'sv_pilot_version' => SVQA_VERSION, 'result' => $result['result']];
    if (isset($result['receipt'])) $response['receipt'] = $result['receipt'];
    qa_json($result['status'], $response);
}
