<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 017: expedientes de los integrantes.
 * - Las tablas integrante_expedientes, integrante_historial e integrante_documentos
 *   las crea schema.sql.
 * - Historial inicial de los integrantes que ya existían: su alta (fecha de alta en el
 *   portal) y, si están dados de baja, la baja (última modificación). Solo a quien
 *   todavía no tiene historial, así que se puede ejecutar de nuevo.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $tablas = $pdo->query("SHOW TABLES LIKE 'integrante_historial'")->fetchAll();
    if ($tablas === []) {
        return;   // schema.sql aún no la crea (no debería pasar: esquema_aplicar() lo corre antes)
    }
    $pdo->exec("INSERT INTO integrante_historial (integrante_id, motoclub_id, tipo, detalle, fecha)
        SELECT i.id, i.motoclub_id, 'alta',
               CONCAT('Alta en el club', IF(i.cargo <> '', CONCAT(' como ', i.cargo), '')),
               DATE(i.fecha_creacion)
          FROM integrantes i
         WHERE i.eliminado = 0
           AND NOT EXISTS (SELECT 1 FROM integrante_historial h WHERE h.integrante_id = i.id)");
    $pdo->exec("INSERT INTO integrante_historial (integrante_id, motoclub_id, tipo, detalle, fecha)
        SELECT i.id, i.motoclub_id, 'baja', 'Baja del club', DATE(COALESCE(i.fecha_modificacion, i.fecha_creacion))
          FROM integrantes i
         WHERE i.eliminado = 0 AND i.estatus = 'inactivo'
           AND NOT EXISTS (SELECT 1 FROM integrante_historial h WHERE h.integrante_id = i.id AND h.tipo = 'baja')");
};

// Ejecución directa: php database/migrate_017_expedientes.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 017 aplicada.\n";
    exit(0);
}

return $migracion;
