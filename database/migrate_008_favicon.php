<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 008: favicon configurable (Configuración → Identidad y tema).
 * Siembra portal.favicon vacío (= favicon predeterminado). Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)')
        ->execute(['portal.favicon', '']);
};

// Ejecución directa: php database/migrate_008_favicon.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 008 aplicada.\n";
    exit(0);
}

return $migracion;
