<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 015: más redes sociales en la ficha del motoclub.
 * - motoclubs.youtube, x, threads y sitio_web (después de tiktok). Cadena vacía = no se muestra.
 * - historia, eventos y videos pasan de VARCHAR a TEXT: la fila rebasaba el límite de 64 KB
 *   de InnoDB (utf8mb4 = 4 bytes por carácter). El largo lo sigue limitando la validación.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $nuevas = [
        ['youtube', 'Canal de YouTube oficial (URL reconstruida y validada)'],
        ['x', 'Cuenta de X (antes Twitter) oficial (URL reconstruida y validada)'],
        ['threads', 'Perfil de Threads oficial (URL reconstruida y validada)'],
        ['sitio_web', 'Sitio web propio del club (solo https, URL reconstruida y validada)'],
    ];
    $info = array_column($pdo->query('SHOW FULL COLUMNS FROM motoclubs')->fetchAll(), null, 'Field');
    foreach (['historia', 'eventos', 'videos'] as $columna) {
        if (isset($info[$columna]) && stripos((string) $info[$columna]['Type'], 'varchar') === 0) {
            $pdo->exec("ALTER TABLE motoclubs MODIFY {$columna} TEXT NOT NULL DEFAULT '' COMMENT " . $pdo->quote((string) $info[$columna]['Comment']));
        }
    }
    $columnas = array_keys($info);
    $despues = 'tiktok';
    foreach ($nuevas as [$columna, $comentario]) {
        if (!in_array($columna, $columnas, true)) {
            $pdo->exec("ALTER TABLE motoclubs ADD COLUMN {$columna} VARCHAR(255) NOT NULL DEFAULT '' COMMENT " . $pdo->quote($comentario) . " AFTER {$despues}");
        }
        $despues = $columna;
    }
};

// Ejecución directa: php database/migrate_015_redes_motoclub.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 015 aplicada.\n";
    exit(0);
}

return $migracion;
