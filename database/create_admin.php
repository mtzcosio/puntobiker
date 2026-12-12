<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Crea un superadmin (el primero, o uno de emergencia).
 * Uso: php database/create_admin.php "Nombre" correo@dominio "contraseña"
 */

require_once __DIR__ . '/../includes/bootstrap.php';

if ($argc !== 4) {
    fwrite(STDERR, "Uso: php database/create_admin.php \"Nombre\" correo@dominio \"contraseña\"\n");
    exit(1);
}

$nombre = validar_nombre($argv[1]);
$email = validar_email($argv[2]);
$contrasena = $argv[3];

if ($nombre === null) {
    fwrite(STDERR, "Nombre inválido (2 a 120 letras).\n");
    exit(1);
}
if ($email === null) {
    fwrite(STDERR, "Correo inválido.\n");
    exit(1);
}
$error = contrasena_validar_politica($contrasena, $email, $nombre);
if ($error !== null) {
    fwrite(STDERR, $error . "\n");
    exit(1);
}
if (datos_email_existe($email)) {
    fwrite(STDERR, "Ya existe una cuenta con ese correo.\n");
    exit(1);
}
$rol = datos_rol_por_clave('superadmin');
if ($rol === null) {
    fwrite(STDERR, "No existe el rol superadmin. Ejecuta primero: php database/setup_schema.php\n");
    exit(1);
}

db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol_id, estatus, email_verificado_en, contrasena_cambiada_en, fecha_creacion)
               VALUES (?, ?, ?, ?, 'activo', NOW(), NOW(), NOW())")
    ->execute([$nombre, $email, contrasena_hash($contrasena), $rol['id']]);
$id = (int) db()->lastInsertId();
auditoria_registrar('usuario_creado_cli', 'usuarios', $id, null, ['nombre' => $nombre, 'email' => $email, 'rol' => 'superadmin'], null);

echo "Superadmin creado (id {$id}).\n";
echo "Al entrar por primera vez se te pedirá activar la verificación en dos pasos (2FA).\n";
if (!cifrado_disponible()) {
    echo "AVISO: falta APP_CLAVE o la extensión sodium. Sin ella no podrás activar 2FA ni entrar al panel.\n";
    echo "       Ejecuta: php database/generar_clave.php --escribir\n";
}
