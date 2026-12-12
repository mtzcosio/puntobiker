<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 007: Términos y condiciones y Aviso de privacidad con versiones.
 * Las tablas las crea schema.sql; aquí el permiso legales.publicar
 * (superadmin). Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $pdo->prepare("INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, 'Configuración')")
        ->execute(['legales.publicar', 'Publicar nuevas versiones de Términos y condiciones y Aviso de privacidad']);
    $pdo->exec("INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
                SELECT r.id, p.id FROM roles r JOIN permisos p ON p.clave = 'legales.publicar' WHERE r.clave = 'superadmin'");
};

// Ejecución directa: php database/migrate_007_legales.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 007 aplicada.\n";
    exit(0);
}

return $migracion;
