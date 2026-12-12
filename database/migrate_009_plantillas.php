<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 009: plantillas de correo administrables.
 * Agrega descripcion (para qué se usa) y sistema (1 = la usa el código),
 * y describe las cuatro plantillas de sistema. Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $columnas = $pdo->query('SHOW COLUMNS FROM plantillas_correo')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('descripcion', $columnas, true)) {
        $pdo->exec("ALTER TABLE plantillas_correo ADD COLUMN descripcion VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Para qué se usa la plantilla y cuándo se envía' AFTER nombre");
    }
    if (!in_array('sistema', $columnas, true)) {
        $pdo->exec("ALTER TABLE plantillas_correo ADD COLUMN sistema TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = la usa el código del portal: no se elimina ni cambia su clave o variables. 0 = creada por un administrador' AFTER descripcion");
    }
    $pdo->exec("ALTER TABLE plantillas_correo MODIFY clave VARCHAR(60) NOT NULL COMMENT 'Clave con la que el código busca la plantilla (minúsculas, números y guion bajo). No cambia en las de sistema'");

    $sistema = [
        'verificacion' => 'Se envía al registrarse o cuando un administrador crea una cuenta o reenvía la verificación: confirma el correo y activa la cuenta (enlace de 48 horas).',
        'recuperacion' => 'Se envía al pedir «¿Olvidaste tu contraseña?»: trae el enlace para restablecerla (vence en 1 hora y es de un solo uso).',
        'contrasena_cambiada' => 'Aviso de seguridad que se envía cuando la contraseña de una cuenta cambia, desde el perfil o con el enlace de recuperación.',
        'nuevo_inicio' => 'Aviso de seguridad para cuentas de administración cuando se inicia sesión desde un dispositivo nuevo.',
    ];
    $st = $pdo->prepare("UPDATE plantillas_correo SET sistema = 1, descripcion = IF(descripcion = '', ?, descripcion) WHERE clave = ?");
    foreach ($sistema as $clave => $descripcion) {
        $st->execute([$descripcion, $clave]);
    }
};

// Ejecución directa: php database/migrate_009_plantillas.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 009 aplicada.\n";
    exit(0);
}

return $migracion;
