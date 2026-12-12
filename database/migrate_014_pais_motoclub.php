<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 014: país de los motoclubs y sus capítulos (mapa mundial del directorio).
 * - motoclubs.pais y motoclub_capitulos.pais: ISO 3166-1 alfa-2, 'MX' por defecto
 *   (los registros existentes quedan en México).
 * - estado pasa a VARCHAR(80): en otros países es texto libre (estado, provincia, región).
 * - Índice ix_motoclubs_ubicacion (pais, estado) para el directorio y el mapa.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $tablas = [
        'motoclubs' => [
            'Estado o provincia de la sede: en México uno de la lista fija MOTOCLUB_ESTADOS. En otro país texto libre',
            'País de la sede: código ISO 3166-1 alfa-2 (lista de includes/datos/mundo_paises.php). MX = México',
        ],
        'motoclub_capitulos' => [
            'Estado o provincia del capítulo: en México uno de la lista fija MOTOCLUB_ESTADOS. En otro país texto libre',
            'País del capítulo: código ISO 3166-1 alfa-2. MX = México',
        ],
    ];
    foreach ($tablas as $tabla => [$comentarioEstado, $comentarioPais]) {
        $columnas = array_column($pdo->query("SHOW FULL COLUMNS FROM {$tabla}")->fetchAll(), null, 'Field');
        if (stripos((string) $columnas['estado']['Type'], 'varchar(80)') === false) {
            $pdo->exec("ALTER TABLE {$tabla} MODIFY estado VARCHAR(80) NOT NULL COMMENT " . $pdo->quote($comentarioEstado));
        }
        if (!isset($columnas['pais'])) {
            $pdo->exec("ALTER TABLE {$tabla} ADD COLUMN pais CHAR(2) NOT NULL DEFAULT 'MX' COMMENT " . $pdo->quote($comentarioPais) . ' AFTER estado');
        }
    }
    $indices = array_column($pdo->query('SHOW INDEX FROM motoclubs')->fetchAll(), 'Key_name');
    if (!in_array('ix_motoclubs_ubicacion', $indices, true)) {
        $pdo->exec('ALTER TABLE motoclubs ADD KEY ix_motoclubs_ubicacion (pais, estado)');
    }
};

// Ejecución directa: php database/migrate_014_pais_motoclub.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 014 aplicada.\n";
    exit(0);
}

return $migracion;
