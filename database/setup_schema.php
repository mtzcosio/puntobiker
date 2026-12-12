<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Crea la base de datos (si no existe), aplica schema.sql y todas las migraciones.
 * Uso: php database/setup_schema.php
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/esquema.php';

$nombreBd = (string) entorno('DB_NOMBRE', 'puntobiker');
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $nombreBd)) {
    fwrite(STDERR, "DB_NOMBRE inválido.\n");
    exit(1);
}

try {
    // Conexión sin base para crearla si hace falta (en hosting compartido suele existir ya).
    $servidor = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', entorno('DB_HOST', '127.0.0.1'), (int) entorno('DB_PUERTO', '3306')),
        (string) entorno('DB_USUARIO', 'root'),
        (string) entorno('DB_CONTRASENA', ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    try {
        $servidor->exec("CREATE DATABASE IF NOT EXISTS `{$nombreBd}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        echo "Aviso: no se pudo crear la base (puede que ya exista o falten privilegios).\n";
    }
    $servidor = null;

    esquema_aplicar(Database::conexion());
    echo "Listo. Ahora crea el primer superadmin con:\n  php database/create_admin.php \"Nombre\" correo@dominio \"contraseña\"\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
