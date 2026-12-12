<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 006: información de contacto y atención a clientes.
 * Siembra las claves contacto.* (vacías) y traslada el antiguo
 * portal.correo_contacto a contacto.correo. Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $ins = $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)');
    foreach ([
        'contacto.correo', 'contacto.telefono', 'contacto.whatsapp', 'contacto.whatsapp_mensaje',
        'contacto.horario', 'contacto.domicilio', 'contacto.mapa_url',
        'contacto.instagram', 'contacto.facebook', 'contacto.tiktok',
    ] as $clave) {
        $ins->execute([$clave, '']);
    }
    // El correo de contacto vivía en Identidad: se conserva su valor y se retira la clave vieja.
    $pdo->exec("UPDATE configuracion c JOIN configuracion v ON v.clave = 'portal.correo_contacto'
                   SET c.valor = v.valor
                 WHERE c.clave = 'contacto.correo' AND c.valor = '' AND v.valor <> ''");
    $pdo->exec("DELETE FROM configuracion WHERE clave = 'portal.correo_contacto'");
};

// Ejecución directa: php database/migrate_006_contacto.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 006 aplicada.\n";
    exit(0);
}

return $migracion;
