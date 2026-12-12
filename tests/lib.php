<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Mini framework de pruebas (sin PHPUnit).
 */

define('MODO_PRUEBAS', true);

/**
 * Escribe directo a STDOUT (no al búfer de salida): así PHP no da por enviadas
 * las cabeceras y session_regenerate_id() funciona igual que en una petición web.
 */
function salida(string $texto): void
{
    fwrite(STDOUT, $texto);
}

// Sesión en memoria para CLI (sin cookies), antes de cualquier salida.
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');
$dirSesiones = sys_get_temp_dir() . '/pb_pruebas_sesiones';
if (!is_dir($dirSesiones)) {
    mkdir($dirSesiones, 0700, true);
}
session_save_path($dirSesiones);
session_start();

require_once __DIR__ . '/../includes/bootstrap.php';
require_once RAIZ . '/database/esquema.php';
restore_exception_handler();

// Las pruebas parten del comportamiento seguro por defecto, sin importar database/.env.
entorno_establecer('APP_2FA_OBLIGATORIO', '1');
entorno_establecer('APP_ENTORNO', 'local');

final class FalloPrueba extends RuntimeException
{
}

/** @var array{total:int,fallos:list<string>,omitidas:list<string>} */
$GLOBALS['__pruebas'] = ['total' => 0, 'fallos' => [], 'omitidas' => []];

function prueba(string $nombre, callable $fn): void
{
    $GLOBALS['__pruebas']['total']++;
    try {
        $fn();
        salida("  \033[32m✓\033[0m {$nombre}\n");
    } catch (Throwable $e) {
        $detalle = $e instanceof FalloPrueba ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        $GLOBALS['__pruebas']['fallos'][] = $nombre . ' → ' . $detalle;
        salida("  \033[31m✗\033[0m {$nombre}\n      {$detalle}\n");
    }
}

function afirmar(bool $condicion, string $mensaje = 'Se esperaba verdadero'): void
{
    if (!$condicion) {
        throw new FalloPrueba($mensaje);
    }
}

function afirmar_igual(mixed $esperado, mixed $obtenido, string $mensaje = ''): void
{
    if ($esperado !== $obtenido) {
        throw new FalloPrueba(($mensaje !== '' ? $mensaje . ': ' : '') . 'se esperaba ' . var_export($esperado, true) . ', se obtuvo ' . var_export($obtenido, true));
    }
}

/** Espera que $fn lance una excepción de la clase dada. */
function afirmar_excepcion(string $clase, callable $fn, string $mensaje = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $clase) {
            return;
        }
        throw new FalloPrueba(($mensaje !== '' ? $mensaje . ': ' : '') . "se esperaba {$clase}, se lanzó " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new FalloPrueba(($mensaje !== '' ? $mensaje . ': ' : '') . "se esperaba {$clase} y no se lanzó nada");
}

function seccion(string $titulo): void
{
    salida("\n\033[1m{$titulo}\033[0m\n");
}

/** ¿Está lista la BD de pruebas? (la prepara run.php) */
function bd_pruebas_lista(): bool
{
    return !empty($GLOBALS['__bd_lista']);
}

/** Ejecuta pruebas que necesitan BD; si no hay BD cuentan como fallo. */
function prueba_bd(string $nombre, callable $fn): void
{
    if (!bd_pruebas_lista()) {
        prueba($nombre, static function (): void {
            throw new FalloPrueba('Sin base de datos de pruebas (revisa database/.env).');
        });
        return;
    }
    prueba($nombre, $fn);
}

/** Crea un usuario de prueba y devuelve su fila completa. */
function crear_usuario_prueba(string $rolClave, array $extra = []): array
{
    static $n = 0;
    $n++;
    $rol = datos_rol_por_clave($rolClave);
    $email = $extra['email'] ?? ('prueba' . $n . '_' . bin2hex(random_bytes(3)) . '@ejemplo.test');
    db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol_id, estatus, email_verificado_en, totp_activado_en, fecha_creacion)
                   VALUES (?, ?, ?, ?, ?, NOW(), ?, NOW())")
        ->execute([
            $extra['nombre'] ?? 'Usuario Prueba',
            $email,
            password_hash($extra['contrasena'] ?? 'Clave-Segura-2026!', PASSWORD_DEFAULT, ['cost' => 4]),
            $rol['id'],
            $extra['estatus'] ?? 'activo',
            $extra['totp_activado_en'] ?? null,
        ]);
    return datos_usuario_por_id((int) db()->lastInsertId());
}

/** Simula una sesión iniciada para $usuario (sin cabeceras HTTP). */
function simular_sesion(array $usuario): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $usuario['id'];
    $_SESSION['rol_id'] = (int) $usuario['rol_id'];
    $_SESSION['inicio'] = time();
    $_SESSION['ultima_actividad'] = time();
    sesiones_registrar((int) $usuario['id']);
    Auth::reiniciarCache();
}
