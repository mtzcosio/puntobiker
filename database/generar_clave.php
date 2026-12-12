<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Genera la clave maestra APP_CLAVE (32 bytes, base64).
 *   php database/generar_clave.php            → solo la muestra
 *   php database/generar_clave.php --escribir → la guarda en database/.env si está vacía
 * Nunca reemplaza una clave existente: los secretos cifrados con ella se perderían.
 */

require_once __DIR__ . '/../config.php';

$clave = base64_encode(random_bytes(32));
$escribir = in_array('--escribir', $argv, true);

if (!$escribir) {
    echo "APP_CLAVE={$clave}\n";
    echo "Cópiala en database/.env (o ejecuta con --escribir). Guárdala también en un lugar seguro.\n";
    exit(0);
}

$rutaEnv = __DIR__ . '/.env';
if (!is_file($rutaEnv)) {
    if (!copy(__DIR__ . '/.env.example', $rutaEnv)) {
        fwrite(STDERR, "No se pudo crear database/.env\n");
        exit(1);
    }
}
$contenido = (string) file_get_contents($rutaEnv);
if (preg_match('/^APP_CLAVE=(.+)$/m', $contenido, $m) && trim($m[1]) !== '') {
    fwrite(STDERR, "database/.env ya tiene APP_CLAVE. No se reemplaza para no perder los secretos cifrados.\n");
    exit(1);
}
if (preg_match('/^APP_CLAVE=\s*$/m', $contenido)) {
    $contenido = (string) preg_replace('/^APP_CLAVE=\s*$/m', 'APP_CLAVE=' . $clave, $contenido, 1);
} else {
    $contenido = rtrim($contenido) . "\nAPP_CLAVE={$clave}\n";
}
file_put_contents($rutaEnv, $contenido, LOCK_EX);
@chmod($rutaEnv, 0600);
echo "APP_CLAVE guardada en database/.env. Respáldala en un lugar seguro.\n";
