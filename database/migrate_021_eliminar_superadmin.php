<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 021: el superadmin elimina motoclubs, eventos y retos y parches aunque
 * estén en uso (borrado lógico con efectos en cascada). Solo actualiza los
 * comentarios de las columnas eliminado que decían lo contrario. Idempotente.
 */

const MIGRACION_021_COMENTARIOS = [
    'retos' => 'Borrado lógico: 1 = eliminado por el superadmin (sus participaciones y parches otorgados también). Toda consulta filtra eliminado = 0',
    'insignias' => 'Borrado lógico: 1 = eliminada por el superadmin (se retira de las vitrinas y los retos quedan sin parche). Toda consulta filtra eliminado = 0',
    'motoclubs' => 'Borrado lógico: 1 = eliminado por el superadmin (sus integrantes quedan de baja y la liga se libera). Toda consulta filtra eliminado = 0',
];

$migracion = static function (PDO $pdo): void {
    foreach (MIGRACION_021_COMENTARIOS as $tabla => $comentario) {
        $st = $pdo->prepare("SELECT COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'eliminado'");
        $st->execute([$tabla]);
        if ((string) $st->fetchColumn() !== $comentario) {
            $pdo->exec("ALTER TABLE {$tabla} MODIFY eliminado TINYINT(1) NOT NULL DEFAULT 0 COMMENT " . $pdo->quote($comentario));
        }
    }
};

// Ejecución directa: php database/migrate_021_eliminar_superadmin.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 021 aplicada.\n";
    exit(0);
}

return $migracion;
