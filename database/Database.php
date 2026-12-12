<?php
declare(strict_types=1);

/*
 * Conexión PDO única. Credenciales en database/.env (no va en git).
 */

require_once __DIR__ . '/../config.php';

final class Database
{
    /** Códigos de MySQL que impiden conectar (se responde 503): 1044/1045 acceso denegado (credenciales o IP no autorizada), 1049 BD inexistente, 2002/2003/2005 servidor inalcanzable, 2006/2013 conexión perdida. */
    public const ERRORES_CONEXION = [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013];

    private static ?PDO $pdo = null;

    public static function conexion(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            entorno('DB_HOST', '127.0.0.1'),
            (int) entorno('DB_PUERTO', '3306'),
            entorno('DB_NOMBRE', 'puntobiker')
        );
        self::$pdo = new PDO($dsn, (string) entorno('DB_USUARIO', 'root'), (string) entorno('DB_CONTRASENA', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        // Misma zona horaria que PHP, aunque el servidor esté en UTC.
        $desfase = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('P');
        self::$pdo->exec("SET time_zone = '" . $desfase . "', NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        return self::$pdo;
    }

    /** Cierra la conexión (pruebas y scripts CLI). */
    public static function reiniciar(): void
    {
        self::$pdo = null;
    }

    /** ¿El error indica que la base de datos no responde? */
    public static function esFalloDeConexion(Throwable $e): bool
    {
        if (!$e instanceof PDOException) {
            return false;
        }
        $codigo = (int) ($e->errorInfo[1] ?? 0);
        if (in_array($codigo, self::ERRORES_CONEXION, true)) {
            return true;
        }
        return (bool) preg_match('/\[(' . implode('|', self::ERRORES_CONEXION) . ')\]/', $e->getMessage());
    }

    /** Página 503 genérica. El detalle va solo al log. */
    public static function responder503(Throwable $e): never
    {
        error_log('[bd] Sin conexión: ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "La base de datos no responde. Revisa database/.env y que MySQL esté encendido.\n");
            exit(1);
        }
        // Descarta lo que la página ya hubiera generado (p. ej. medio formulario).
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: 60');
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Servicio no disponible</title></head><body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
            . '<h1>Servicio no disponible</h1><p>Estamos teniendo un problema temporal. Intenta de nuevo en unos minutos.</p></body></html>';
        exit;
    }
}

/** Atajo para la conexión. */
function db(): PDO
{
    return Database::conexion();
}
