<?php
declare(strict_types=1);

/*
 * Configuración base: entorno, errores, zona horaria y helpers de URL/escape.
 * No depende de la base de datos.
 */

define('RAIZ', __DIR__);
define('DIR_ALMACEN', RAIZ . '/storage');
define('DIR_LOGS', DIR_ALMACEN . '/logs');

date_default_timezone_set('America/Mexico_City');
mb_internal_encoding('UTF-8');

/**
 * Lee un archivo .env sencillo (CLAVE=valor). Ignora comentarios y líneas vacías.
 *
 * @return array<string,string>
 */
function entorno_cargar(string $ruta): array
{
    $valores = [];
    if (!is_file($ruta) || !is_readable($ruta)) {
        return $valores;
    }
    $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
            continue;
        }
        [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $clave)) {
            continue;
        }
        $largo = strlen($valor);
        if ($largo >= 2 && ($valor[0] === '"' || $valor[0] === "'") && $valor[$largo - 1] === $valor[0]) {
            $valor = substr($valor, 1, -1);
        }
        $valores[$clave] = $valor;
    }
    return $valores;
}

/** Valores del entorno cargados una sola vez. */
function &entorno_valores(): array
{
    static $valores = null;
    if ($valores === null) {
        $valores = entorno_cargar(RAIZ . '/database/.env');
        if (defined('MODO_PRUEBAS')) {
            // Las pruebas jamás tocan la base real: usan DB_*_PRUEBAS (con respaldo en DB_*).
            $valores['DB_NOMBRE_REAL'] = $valores['DB_NOMBRE'] ?? '';
            $valores['DB_NOMBRE'] = $valores['DB_NOMBRE_PRUEBAS'] ?? (($valores['DB_NOMBRE'] ?? 'puntobiker') . '_pruebas');
            foreach (['DB_HOST', 'DB_PUERTO', 'DB_USUARIO', 'DB_CONTRASENA'] as $clave) {
                if (($valores[$clave . '_PRUEBAS'] ?? '') !== '') {
                    $valores[$clave] = $valores[$clave . '_PRUEBAS'];
                }
            }
        }
    }
    return $valores;
}

function entorno(string $clave, ?string $porDefecto = null): ?string
{
    $valores = &entorno_valores();
    $valor = $valores[$clave] ?? null;
    return ($valor === null || $valor === '') ? $porDefecto : $valor;
}

/** Solo para pruebas y scripts CLI. */
function entorno_establecer(string $clave, ?string $valor): void
{
    $valores = &entorno_valores();
    if ($valor === null) {
        unset($valores[$clave]);
    } else {
        $valores[$clave] = $valor;
    }
}

function es_produccion(): bool
{
    return entorno('APP_ENTORNO', 'local') === 'produccion';
}

// ---------------------------------------------------------------------------
// Errores: nunca en pantalla en producción; siempre al log.
// ---------------------------------------------------------------------------
if (!is_dir(DIR_LOGS)) {
    @mkdir(DIR_LOGS, 0750, true);
}
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', DIR_LOGS . '/php_errores.log');
$mostrarErrores = PHP_SAPI === 'cli' || (!es_produccion() && entorno('APP_DEPURAR', '0') === '1');
ini_set('display_errors', $mostrarErrores ? '1' : '0');
ini_set('display_startup_errors', $mostrarErrores ? '1' : '0');
ini_set('expose_php', '0');
unset($mostrarErrores);

// ---------------------------------------------------------------------------
// URL base calculada sola, sea cual sea la carpeta del proyecto.
// ---------------------------------------------------------------------------
function base_url_calcular(): string
{
    if (PHP_SAPI === 'cli') {
        $ruta = (string) parse_url((string) entorno('APP_URL', ''), PHP_URL_PATH);
        return rtrim($ruta, '/');
    }
    $raiz = str_replace('\\', '/', (string) realpath(RAIZ));
    $archivo = str_replace('\\', '/', (string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    // 1) A partir del script en ejecución (funciona con alias y subcarpetas).
    if ($raiz !== '' && $archivo !== '' && strncasecmp($archivo, $raiz . '/', strlen($raiz) + 1) === 0) {
        $relativo = substr($archivo, strlen($raiz));
        if ($script !== '' && strcasecmp(substr($script, -strlen($relativo)), $relativo) === 0) {
            return rtrim(substr($script, 0, strlen($script) - strlen($relativo)), '/');
        }
    }
    // 2) A partir de DOCUMENT_ROOT.
    $doc = str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));
    if ($doc !== '' && strncasecmp($raiz, $doc, strlen($doc)) === 0) {
        return rtrim(substr($raiz, strlen($doc)), '/');
    }
    return '';
}

define('BASE_URL', base_url_calcular());

/** Ruta interna del proyecto → URL relativa al dominio. */
function url(string $ruta = ''): string
{
    return BASE_URL . '/' . ltrim($ruta, '/');
}

/** URL de un recurso estático con versión por fecha de modificación. */
function asset(string $ruta): string
{
    $ruta = ltrim($ruta, '/');
    $archivo = RAIZ . '/assets/' . $ruta;
    $version = is_file($archivo) ? (string) filemtime($archivo) : '1';
    return url('assets/' . $ruta) . '?v=' . $version;
}

/**
 * URL absoluta para correos. Se basa en APP_URL, nunca en el encabezado Host
 * (que controla el cliente).
 */
function url_absoluta(string $ruta = ''): string
{
    $base = rtrim((string) entorno('APP_URL', ''), '/');
    if ($base === '') {
        $base = 'http://localhost' . BASE_URL;
        error_log('[config] APP_URL no está definido; los enlaces de correo usan ' . $base);
    }
    return $base . '/' . ltrim($ruta, '/');
}

/** Escape HTML para toda salida. */
function e(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
