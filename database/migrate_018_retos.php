<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 018: eventos, retos de ruta y parches o insignias.
 * - Las tablas insignias, retos, reto_participaciones e insignias_otorgadas las crea schema.sql.
 * - Permiso retos.gestionar (superadmin): publica eventos y retos, crea parches y valida.
 * - Permiso retos.participar (Administrador de Club, Oficial de Ruta, Miembro): se inscribe
 *   y envía evidencias. La participación del club completo exige además club.integrantes.gestionar.
 * Idempotente: los permisos solo se asignan a los roles del club al crearse (no pisan cambios
 * hechos en Roles y permisos); el superadmin siempre los recibe.
 */

$migracion = static function (PDO $pdo): void {
    $permisos = [
        'retos.gestionar' => ['Publicar eventos y retos de ruta, crear parches e insignias y validar participaciones', ['superadmin']],
        'retos.participar' => ['Inscribirse a eventos y retos, enviar evidencias y ver sus parches e insignias', ['superadmin', 'admin_club', 'oficial_ruta', 'miembro']],
    ];
    $ins = $pdo->prepare("INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, 'Negocio')");
    $asignar = $pdo->prepare('INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
                              SELECT r.id, p.id FROM roles r JOIN permisos p ON p.clave = ? WHERE r.clave = ?');
    foreach ($permisos as $clave => [$descripcion, $roles]) {
        $ins->execute([$clave, $descripcion]);
        $primeraVez = $ins->rowCount() === 1;
        foreach ($roles as $rol) {
            if ($primeraVez || $rol === 'superadmin') {
                $asignar->execute([$clave, $rol]);
            }
        }
    }
};

// Ejecución directa: php database/migrate_018_retos.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 018 aplicada.\n";
    exit(0);
}

return $migracion;
