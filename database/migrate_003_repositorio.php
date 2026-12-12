<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 003: permisos del repositorio de archivos (la tabla `archivos`
 * la crea schema.sql). Idempotente. Los permisos se asignan a los roles solo
 * la primera vez que se crean, para no pisar cambios hechos en la matriz.
 */

$migracion = static function (PDO $pdo): void {
    $permisos = [
        // clave, descripción, roles que lo reciben al crearse
        ['archivos.ver', 'Ver el repositorio de imágenes y documentos', ['superadmin', 'admin', 'soporte']],
        ['archivos.subir', 'Subir archivos al repositorio y editar su título y descripción', ['superadmin', 'admin']],
        ['archivos.eliminar', 'Eliminar archivos del repositorio', ['superadmin', 'admin']],
    ];
    $ins = $pdo->prepare("INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, 'Repositorio')");
    $asignar = $pdo->prepare('INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
                              SELECT r.id, p.id FROM roles r JOIN permisos p ON p.clave = ? WHERE r.clave = ?');
    foreach ($permisos as [$clave, $descripcion, $roles]) {
        $ins->execute([$clave, $descripcion]);
        $nuevo = $ins->rowCount() === 1;
        foreach ($roles as $rol) {
            // El superadmin siempre tiene todos los permisos.
            if ($nuevo || $rol === 'superadmin') {
                $asignar->execute([$clave, $rol]);
            }
        }
    }
};

// Ejecución directa: php database/migrate_003_repositorio.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 003 aplicada.\n";
    exit(0);
}

return $migracion;
