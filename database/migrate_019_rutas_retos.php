<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 019: mapa de la ruta en los eventos y retos.
 * - retos.paradas (TEXT): paradas intermedias, una por renglón, con coordenadas opcionales.
 * - retos.ruta_trazo (MEDIUMTEXT): trazo simplificado tomado de un GPX (JSON de pares lat, lng).
 * El mapa se dibuja con OpenStreetMap y el botón «Navegar en Google Maps» se arma con estos datos.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $columnas = array_column($pdo->query('SHOW COLUMNS FROM retos')->fetchAll(), 'Field');
    if (!in_array('paradas', $columnas, true)) {
        $pdo->exec('ALTER TABLE retos ADD COLUMN paradas TEXT NULL COMMENT '
            . $pdo->quote('Paradas intermedias de la ruta: una por renglón (hasta 8) como nombre o dirección y opcionalmente coordenadas (lat, lng)')
            . ' AFTER punto_llegada');
    }
    if (!in_array('ruta_trazo', $columnas, true)) {
        $pdo->exec('ALTER TABLE retos ADD COLUMN ruta_trazo MEDIUMTEXT NULL COMMENT '
            . $pdo->quote('Trazo de la ruta en JSON (lista de pares lat lng simplificada) tomado de un archivo GPX. NULL = sin trazo')
            . ' AFTER paradas');
    }
};

// Ejecución directa: php database/migrate_019_rutas_retos.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 019 aplicada.\n";
    exit(0);
}

return $migracion;
