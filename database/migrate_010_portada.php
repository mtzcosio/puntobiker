<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 010: imagen de portada del inicio (rediseño del portal).
 * portal.portada guarda el id de una imagen del repositorio de Archivos; vacío = ilustración.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)')
        ->execute(['portal.portada', '']);
};

// Ejecución directa: php database/migrate_010_portada.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 010 aplicada.\n";
    exit(0);
}

return $migracion;
