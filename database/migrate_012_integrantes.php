<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 012: gestión de integrantes por el Administrador de Club.
 * - integrantes: invitación por correo para ligar una cuenta (hash + vencimiento).
 * - usuario_vigente solo cuenta integrantes ACTIVOS: dar de baja libera la cuenta.
 * - Plantilla de sistema integrante_invitacion.
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    $columnas = $pdo->query('SHOW COLUMNS FROM integrantes')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('correo_invitacion', $columnas, true)) {
        $pdo->exec("ALTER TABLE integrantes ADD COLUMN correo_invitacion VARCHAR(190) NOT NULL DEFAULT '' COMMENT 'Correo al que se envió la invitación para ligar una cuenta (minúsculas). Vacío = sin invitación pendiente' AFTER estatus");
    }
    if (!in_array('invitacion_hash', $columnas, true)) {
        $pdo->exec("ALTER TABLE integrantes ADD COLUMN invitacion_hash CHAR(64) NULL COMMENT 'sha256 del token de invitación (el token en claro solo viaja en el correo). NULL = sin invitación pendiente' AFTER correo_invitacion,
            ADD UNIQUE KEY uq_integrantes_invitacion (invitacion_hash)");
    }
    if (!in_array('invitacion_vence', $columnas, true)) {
        $pdo->exec("ALTER TABLE integrantes ADD COLUMN invitacion_vence DATETIME NULL COMMENT 'Vencimiento de la invitación (7 días tras enviarla)' AFTER invitacion_hash");
    }

    // La columna calculada pasa a considerar el estatus (se recrea con su índice único).
    $st = $pdo->prepare("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'integrantes' AND COLUMN_NAME = 'usuario_vigente'");
    $st->execute();
    $expresion = (string) $st->fetchColumn();
    if (!str_contains($expresion, 'estatus')) {
        $pdo->exec('ALTER TABLE integrantes DROP INDEX uq_integrantes_usuario_vigente, DROP COLUMN usuario_vigente');
        $pdo->exec("ALTER TABLE integrantes ADD COLUMN usuario_vigente INT UNSIGNED AS (IF(eliminado = 0 AND estatus = 'activo', usuario_id, NULL)) STORED COMMENT 'Columna calculada: usuario_id mientras el integrante esté activo y no eliminado. Su índice único impide que una cuenta pertenezca a más de un motoclub. Al darlo de baja la cuenta queda libre' AFTER usuario_id,
            ADD UNIQUE KEY uq_integrantes_usuario_vigente (usuario_vigente)");
    }

    $pdo->prepare('INSERT IGNORE INTO plantillas_correo (clave, nombre, descripcion, sistema, asunto, cuerpo_html, variables) VALUES (?, ?, ?, 1, ?, ?, ?)')
        ->execute([
            'integrante_invitacion', 'Invitación a un motoclub',
            'Se envía cuando el administrador de un club invita a un integrante a ligar su cuenta del portal (enlace de 7 días; debe entrar con este mismo correo).',
            '{{club}} te invita a {{portal}}',
            '<p>Hola {{nombre}}:</p><p>{{invita}} te registró como integrante de <strong>{{club}}</strong> y te invita a ligar tu cuenta del portal. Así podrás mantener al día tu perfil y tu ficha de emergencia.</p><p>Si aún no tienes cuenta, créala con este mismo correo: al entrar verás la invitación en tu panel, en Mi motoclub. La invitación vence en 7 días.</p><p><a href="{{enlace}}">Ver la invitación</a></p><p>Si no conoces a este club, ignora este mensaje.</p>',
            'nombre, club, invita, enlace, portal',
        ]);
    // Texto corregido: la invitación también se acepta desde el panel. Solo si nadie editó la plantilla.
    $cuerpo = $pdo->prepare('SELECT cuerpo_html FROM plantillas_correo WHERE clave = ?');
    $cuerpo->execute(['integrante_invitacion']);
    $actual = (string) $cuerpo->fetchColumn();
    if (str_contains($actual, '<p>Si aún no tienes cuenta, créala con este mismo correo y vuelve a abrir el enlace. La invitación vence en 7 días.</p>')) {
        $pdo->prepare('UPDATE plantillas_correo SET cuerpo_html = ? WHERE clave = ?')
            ->execute([str_replace('<p>Si aún no tienes cuenta, créala con este mismo correo y vuelve a abrir el enlace. La invitación vence en 7 días.</p>', '<p>Si aún no tienes cuenta, créala con este mismo correo: al entrar verás la invitación en tu panel, en Mi motoclub. La invitación vence en 7 días.</p>', $actual), 'integrante_invitacion']);
    }
};

// Ejecución directa: php database/migrate_012_integrantes.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 012 aplicada.\n";
    exit(0);
}

return $migracion;
