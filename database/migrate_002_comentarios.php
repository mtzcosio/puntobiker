<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 002: aplica a las tablas YA existentes los COMMENT de tabla y de
 * columna definidos en schema.sql (CREATE TABLE IF NOT EXISTS no los cambia).
 * Idempotente: solo toca lo que difiere de information_schema. Cambiar solo el
 * comentario no reescribe datos.
 */

require_once __DIR__ . '/esquema.php';

$migracion = static function (PDO $pdo): void {
    $bd = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $actualesTabla = $pdo->prepare('SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $actualesColumna = $pdo->prepare('SELECT COLUMN_NAME, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');

    // Las columnas referenciadas por llaves foráneas solo cambian de comentario,
    // no de tipo; se desactiva la verificación para que MODIFY no se queje.
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach (esquema_definiciones() as $tabla => $def) {
            $actualesTabla->execute([$bd, $tabla]);
            $comentarioActual = $actualesTabla->fetchColumn();
            if ($comentarioActual === false) {
                continue; // la tabla no existe (no debería pasar tras schema.sql)
            }
            if ($def['comentario'] !== null && $comentarioActual !== $def['comentario']) {
                $pdo->exec("ALTER TABLE `{$tabla}` COMMENT = " . $pdo->quote($def['comentario']));
            }
            $actualesColumna->execute([$bd, $tabla]);
            $actuales = $actualesColumna->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($def['columnas'] as $columna => $c) {
                if ($c['comentario'] !== null && array_key_exists($columna, $actuales) && $actuales[$columna] !== $c['comentario']) {
                    $pdo->exec("ALTER TABLE `{$tabla}` MODIFY COLUMN `{$columna}` " . $c['definicion']);
                }
            }
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
};

// Ejecución directa: php database/migrate_002_comentarios.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 002 aplicada.\n";
    exit(0);
}

return $migracion;
