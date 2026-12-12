<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 004: pasarelas de pago (Stripe, Mercado Pago, Conekta).
 * Permiso pagos.configurar (solo superadmin) y valores iniciales en
 * configuracion: todas inactivas y en modo pruebas. Idempotente.
 * Las llaves secretas no se siembran: se guardan cifradas al capturarlas.
 */

$migracion = static function (PDO $pdo): void {
    $pdo->prepare("INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, 'Pagos')")
        ->execute(['pagos.configurar', 'Configurar pasarelas de pago: credenciales, modo y activación (solo superadmin)']);
    $pdo->exec("INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
                SELECT r.id, p.id FROM roles r JOIN permisos p ON p.clave = 'pagos.configurar' WHERE r.clave = 'superadmin'");

    $ins = $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)');
    $ins->execute(['pagos.predeterminada', '']);
    foreach (['stripe', 'mercadopago', 'conekta'] as $pasarela) {
        foreach (['activa' => '0', 'modo' => 'prueba', 'llave_publica' => '', 'verificada_en' => '', 'cuenta' => ''] as $campo => $valor) {
            $ins->execute(["pagos.{$pasarela}.{$campo}", $valor]);
        }
    }
};

// Ejecución directa: php database/migrate_004_pagos.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 004 aplicada.\n";
    exit(0);
}

return $migracion;
