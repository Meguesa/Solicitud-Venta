<?php
declare(strict_types=1);
require __DIR__ . '/../../api/solicitud-venta/version-herramienta.php';
function check_version(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS versión: ' . $label . PHP_EOL;
}
$tmp = sys_get_temp_dir() . '/sv-version-' . bin2hex(random_bytes(8));
$ui = $tmp . '/ui'; $api = $tmp . '/api';
mkdir($ui . '/inicio', 0700, true);
mkdir($ui . '/vobo', 0700, true);
mkdir($api, 0700);
try {
    file_put_contents($ui . '/index.php', 'captura');
    file_put_contents($ui . '/inicio/inicio.js', 'listado');
    file_put_contents($ui . '/vobo/vobo.css', 'estilos');
    $map = $api . '/contratos-plantillas-v3.txt';
    file_put_contents($map, 'mapa-v1');
    $v1 = svVersionHerramienta($ui, $api);
    check_version(preg_match('/^[a-f0-9]{24}$/', $v1) === 1 && $v1 === svVersionHerramienta($ui, $api), 'huella estable y compatible');
    file_put_contents($map, 'mapa-v2');
    $v2 = svVersionHerramienta($ui, $api);
    check_version($v2 !== $v1, 'un cambio exclusivo de contratos notifica la actualización');
    $asset = $ui . '/inicio/inicio.js';
    $hash = svVersionRecurso($asset);
    file_put_contents($asset, 'listado nuevo');
    check_version($v2 !== svVersionHerramienta($ui, $api) && $hash !== svVersionRecurso($asset), 'nuevo recurso invalida caché y versión');
    $v3 = svVersionHerramienta($ui, $api);
    file_put_contents($ui . '/ignorar.pdf', 'no es recurso de ejecución');
    check_version($v3 === svVersionHerramienta($ui, $api), 'sin leer archivos de clientes');
    $aviso = svVersionAviso($v3);
    check_version(str_contains($aviso, 'data-version="' . $v3 . '"') &&
        str_contains($aviso, 'Entendido') && !str_contains($aviso, 'location.reload'),
        'aviso informativo sin recarga ni pérdida de datos');
} finally {
    foreach ([$ui . '/inicio', $ui . '/vobo', $ui, $api] as $dir) {
        foreach (glob($dir . '/*') ?: [] as $path) if (is_file($path)) unlink($path);
        rmdir($dir);
    }
    rmdir($tmp);
}
