<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 011: alta de motoclubs por solicitud con aprobación.
 * - roles.exige_2fa: 2FA obligatorio por rol (Administrador de Club lo exige de inicio).
 * - Permiso motoclubs.solicitar (Prospecto / Invitado).
 * - Plantillas de sistema: aviso de solicitud a la administración, aprobación y rechazo.
 * Las tablas motoclubs e integrantes las crea schema.sql. Idempotente: los valores
 * iniciales solo se siembran la primera vez (no pisan cambios hechos en el panel).
 */

$migracion = static function (PDO $pdo): void {
    $columnas = $pdo->query('SHOW COLUMNS FROM roles')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('exige_2fa', $columnas, true)) {
        $pdo->exec("ALTER TABLE roles ADD COLUMN exige_2fa TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = sus usuarios deben activar la verificación en dos pasos. Los roles con es_admin = 1 la exigen siempre. El superadmin lo cambia en Roles y permisos' AFTER es_admin");
    }

    $ins = $pdo->prepare("INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, 'Negocio')");
    $ins->execute(['motoclubs.solicitar', 'Solicitar el alta de un motoclub (queda en revisión hasta que la administración la apruebe)']);
    $primeraVez = $ins->rowCount() === 1;
    $asignar = $pdo->prepare('INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
                              SELECT r.id, p.id FROM roles r JOIN permisos p ON p.clave = ? WHERE r.clave = ?');
    foreach (['superadmin', 'prospecto'] as $rol) {
        // El superadmin siempre tiene todos los permisos; los demás solo al crearse el permiso.
        if ($primeraVez || $rol === 'superadmin') {
            $asignar->execute(['motoclubs.solicitar', $rol]);
        }
    }
    if ($primeraVez) {
        // Ven expedientes y fichas médicas: 2FA obligatorio de inicio (el superadmin puede quitarlo).
        $pdo->exec("UPDATE roles SET exige_2fa = 1 WHERE clave = 'admin_club'");
    }

    $plantillas = [
        ['motoclub_solicitud', 'Nueva solicitud de motoclub',
            'Aviso a la administración del portal cuando un usuario solicita el alta de un motoclub. Se envía a cada cuenta activa con el permiso motoclubs.gestionar.',
            'Solicitud de alta: {{club}}',
            '<p>Hola {{nombre}}:</p><p><strong>{{solicitante}}</strong> ({{correo}}) solicitó el alta del motoclub <strong>{{club}}</strong>, con sede en {{sede}}.</p><p>La solicitud queda en revisión hasta que la apruebes o la rechaces. Si el alta tiene costo, confirma el pago antes de aprobarla.</p><p><a href="{{enlace}}">Revisar la solicitud</a></p>',
            'nombre, solicitante, correo, club, sede, enlace, portal'],
        ['motoclub_aprobado', 'Motoclub aprobado',
            'Se envía al solicitante cuando la administración aprueba el alta de su motoclub: ya es Administrador de Club.',
            'Tu motoclub {{club}} ya está en {{portal}}',
            '<p>Hola {{nombre}}:</p><p>Aprobamos el alta de <strong>{{club}}</strong>. Desde ahora eres su administrador: podrás editar la información del club y dar de alta a sus integrantes.</p><p>Por seguridad cerramos tus sesiones abiertas. Al volver a entrar es posible que te pidamos activar la verificación en dos pasos.</p><p><a href="{{enlace}}">Entrar al portal</a></p>',
            'nombre, club, enlace, portal'],
        ['motoclub_rechazado', 'Motoclub rechazado',
            'Se envía al solicitante cuando la administración rechaza la solicitud de alta, con el motivo.',
            'Tu solicitud de {{club}} no fue aprobada',
            '<p>Hola {{nombre}}:</p><p>Revisamos la solicitud de alta de <strong>{{club}}</strong> y por ahora no pudimos aprobarla.</p><p>Motivo: {{motivo}}</p><p>Puedes corregir los datos y enviar una nueva solicitud desde tu panel.</p><p><a href="{{enlace}}">Ir a mi panel</a></p>',
            'nombre, club, motivo, enlace, portal'],
    ];
    $insPlantilla = $pdo->prepare('INSERT IGNORE INTO plantillas_correo (clave, nombre, descripcion, sistema, asunto, cuerpo_html, variables) VALUES (?, ?, ?, 1, ?, ?, ?)');
    foreach ($plantillas as $p) {
        $insPlantilla->execute($p);
    }
};

// Ejecución directa: php database/migrate_011_motoclubs.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 011 aplicada.\n";
    exit(0);
}

return $migracion;
