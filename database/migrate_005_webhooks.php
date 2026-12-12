<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 005: webhooks de pagos. La tabla pagos_eventos la crea schema.sql;
 * aquí se siembra la llave pública de webhooks de Conekta (vacía). Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)')
        ->execute(['pagos.conekta.webhook_llave_publica', '']);
};

// Ejecución directa: php database/migrate_005_webhooks.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 005 aplicada.\n";
    exit(0);
}

return $migracion;
