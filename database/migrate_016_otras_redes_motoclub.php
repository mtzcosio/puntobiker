<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 016: «Otras redes o ligas» de la ficha del motoclub.
 * - motoclubs.otras_redes (TEXT, después de sitio_web): una URL https por renglón.
 *   La red (Telegram, Twitch, Spotify, Strava...) se reconoce por el dominio al mostrarla.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $columnas = array_column($pdo->query('SHOW COLUMNS FROM motoclubs')->fetchAll(), 'Field');
    if (!in_array('otras_redes', $columnas, true)) {
        $pdo->exec("ALTER TABLE motoclubs ADD COLUMN otras_redes TEXT NOT NULL DEFAULT '' COMMENT "
            . $pdo->quote('Otras redes o ligas del club: una URL https por renglón (hasta 10). La red se reconoce por el dominio')
            . ' AFTER sitio_web');
    }
};

// Ejecución directa: php database/migrate_016_otras_redes_motoclub.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 016 aplicada.\n";
    exit(0);
}

return $migracion;
