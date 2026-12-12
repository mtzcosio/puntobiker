<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 020: clasificación de los eventos y retos por estado.
 * - retos.estados_extra (VARCHAR 800): otros estados que recorre la ruta además de retos.estado
 *   (el principal), separados por «|». Se llenan a mano o se detectan del trazo GPX.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $columnas = array_column($pdo->query('SHOW COLUMNS FROM retos')->fetchAll(), 'Field');
    if (!in_array('estados_extra', $columnas, true)) {
        $pdo->exec("ALTER TABLE retos ADD COLUMN estados_extra VARCHAR(800) NOT NULL DEFAULT '' COMMENT "
            . $pdo->quote('Otros estados de México que recorre la ruta además del principal: nombres separados por barra vertical')
            . ' AFTER estado');
    }
};

// Ejecución directa: php database/migrate_020_estados_retos.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 020 aplicada.\n";
    exit(0);
}

return $migracion;
