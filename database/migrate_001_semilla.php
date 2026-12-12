<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 001: roles, permisos, matriz inicial, plantillas de correo y
 * configuración por defecto. Idempotente: INSERT IGNORE y la matriz de un rol
 * solo se siembra cuando el rol se crea (no pisa cambios hechos en el panel).
 */

$migracion = static function (PDO $pdo): void {
    $permisos = [
        // Administración de la plataforma
        ['panel.ver', 'Entrar al panel de administración y ver el resumen', 'Panel'],
        ['usuarios.ver', 'Ver usuarios y su detalle', 'Usuarios'],
        ['usuarios.crear', 'Crear usuarios', 'Usuarios'],
        ['usuarios.editar', 'Activar, suspender, cambiar rol, verificar y forzar cambio de contraseña', 'Usuarios'],
        ['usuarios.eliminar', 'Eliminar usuarios (borrado lógico)', 'Usuarios'],
        ['usuarios.seguridad', 'Restablecer 2FA y cerrar sesiones de otros usuarios', 'Usuarios'],
        ['usuarios.notas', 'Agregar notas internas a una cuenta', 'Usuarios'],
        ['roles.ver', 'Ver roles y la matriz de permisos', 'Roles'],
        ['roles.editar', 'Editar la matriz de permisos (solo superadmin)', 'Roles'],
        ['auditoria.ver', 'Consultar la bitácora de auditoría', 'Auditoría'],
        ['auditoria.exportar', 'Exportar la auditoría a CSV', 'Auditoría'],
        ['sesiones.gestionar', 'Ver y revocar sesiones de cualquier usuario', 'Sesiones'],
        ['configuracion.ver', 'Ver la configuración del portal', 'Configuración'],
        ['configuracion.editar', 'Editar identidad, SMTP, plantillas y tema', 'Configuración'],
        // Negocio (los módulos se construirán después)
        ['motoclubs.gestionar', 'Crear, editar y eliminar cualquier motoclub', 'Negocio'],
        ['respaldos.gestionar', 'Exportar e importar respaldos globales (JSON)', 'Negocio'],
        ['estadisticas.ver', 'Consultar estadísticas generales', 'Negocio'],
        ['club.editar', 'Editar la información general de su club (logo, lema, sede)', 'Negocio'],
        ['club.integrantes.gestionar', 'Alta, edición y baja de integrantes de su club; cargos y estatus', 'Negocio'],
        ['club.expedientes.ver', 'Consultar e imprimir expedientes completos y fichas médicas de su club', 'Negocio'],
        ['club.directorio.ver', 'Consultar el directorio básico de su club', 'Negocio'],
        ['perfil.propio.editar', 'Actualizar sus datos personales, contacto de emergencia y motocicleta', 'Negocio'],
        ['club.publico.ver', 'Ver la información pública del motoclub', 'Negocio'],
        ['registro.propio.ver', 'Ver su ficha de registro en proceso', 'Negocio'],
    ];
    $insPermiso = $pdo->prepare('INSERT IGNORE INTO permisos (clave, descripcion, grupo) VALUES (?, ?, ?)');
    foreach ($permisos as $p) {
        $insPermiso->execute($p);
    }

    // clave, nombre, descripción, es_admin, orden, permisos iniciales ('*' = todos)
    $roles = [
        ['superadmin', 'Super Administrador', 'Plataforma / Federación. Alcance global.', 1, 1, ['*']],
        ['admin', 'Administrador', 'Administra usuarios y consulta auditoría.', 1, 2, [
            'panel.ver', 'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.eliminar',
            'usuarios.seguridad', 'usuarios.notas', 'roles.ver', 'auditoria.ver', 'auditoria.exportar',
            'sesiones.gestionar', 'configuracion.ver',
        ]],
        ['soporte', 'Soporte', 'Solo lectura del panel.', 1, 3, [
            'panel.ver', 'usuarios.ver', 'roles.ver', 'auditoria.ver', 'configuracion.ver',
        ]],
        ['admin_club', 'Administrador de Club', 'Presidente / Secretario. Solo su propio motoclub.', 0, 10, [
            'club.editar', 'club.integrantes.gestionar', 'club.expedientes.ver', 'club.directorio.ver',
            'perfil.propio.editar', 'club.publico.ver',
        ]],
        ['oficial_ruta', 'Oficial de Ruta / Seguridad', 'Capitán de Ruta / Sargento de Armas. Lectura operativa y emergencias de su club.', 0, 11, [
            'club.expedientes.ver', 'club.directorio.ver', 'perfil.propio.editar', 'club.publico.ver',
        ]],
        ['miembro', 'Miembro Oficial', 'Integrante regular. Su perfil y el directorio básico de su club.', 0, 12, [
            'club.directorio.ver', 'perfil.propio.editar', 'club.publico.ver',
        ]],
        ['prospecto', 'Prospecto / Invitado', 'Acceso restringido a su ficha de registro y a la información pública.', 0, 13, [
            'registro.propio.ver', 'club.publico.ver',
        ]],
    ];

    $insRol = $pdo->prepare('INSERT IGNORE INTO roles (clave, nombre, descripcion, es_admin, orden) VALUES (?, ?, ?, ?, ?)');
    $idRol = $pdo->prepare('SELECT id FROM roles WHERE clave = ?');
    $idsPermisos = $pdo->query('SELECT clave, id FROM permisos WHERE eliminado = 0')->fetchAll(PDO::FETCH_KEY_PAIR);
    $insRp = $pdo->prepare('INSERT IGNORE INTO rol_permiso (rol_id, permiso_id) VALUES (?, ?)');

    foreach ($roles as [$clave, $nombre, $descripcion, $esAdmin, $orden, $lista]) {
        $insRol->execute([$clave, $nombre, $descripcion, $esAdmin, $orden]);
        $nuevo = $insRol->rowCount() === 1;
        $idRol->execute([$clave]);
        $rolId = (int) $idRol->fetchColumn();
        if ($lista === ['*']) {
            // El superadmin siempre tiene todos los permisos, también los nuevos.
            foreach ($idsPermisos as $permisoId) {
                $insRp->execute([$rolId, $permisoId]);
            }
        } elseif ($nuevo) {
            foreach ($lista as $clavePermiso) {
                if (isset($idsPermisos[$clavePermiso])) {
                    $insRp->execute([$rolId, $idsPermisos[$clavePermiso]]);
                }
            }
        }
    }

    $estilo = 'font-family:Arial,sans-serif;';
    $plantillas = [
        ['verificacion', 'Verificación de correo', 'Confirma tu correo en {{portal}}',
            '<p>Hola {{nombre}}:</p><p>Para activar tu cuenta en <strong>{{portal}}</strong> confirma tu correo con el siguiente enlace. Vence en 48 horas.</p><p><a href="{{enlace}}">Confirmar mi correo</a></p><p>Si no creaste esta cuenta, ignora este mensaje.</p>',
            'nombre, portal, enlace'],
        ['recuperacion', 'Recuperación de contraseña', 'Restablece tu contraseña de {{portal}}',
            '<p>Hola {{nombre}}:</p><p>Recibimos una solicitud para restablecer tu contraseña. El enlace vence en 1 hora y solo se puede usar una vez.</p><p><a href="{{enlace}}">Restablecer contraseña</a></p><p>Si no fuiste tú, ignora este mensaje: tu contraseña no cambiará.</p>',
            'nombre, portal, enlace'],
        ['contrasena_cambiada', 'Aviso de cambio de contraseña', 'Tu contraseña de {{portal}} cambió',
            '<p>Hola {{nombre}}:</p><p>La contraseña de tu cuenta se cambió el {{fecha}}. Cerramos tus demás sesiones abiertas.</p><p>Si no fuiste tú, recupera tu cuenta de inmediato desde {{enlace}} y avísanos.</p>',
            'nombre, portal, fecha, enlace'],
        ['nuevo_inicio', 'Aviso de nuevo inicio de sesión', 'Nuevo inicio de sesión en {{portal}}',
            '<p>Hola {{nombre}}:</p><p>Se inició sesión en tu cuenta de administración desde un dispositivo nuevo el {{fecha}}.</p><p>Navegador: {{agente}}</p><p>Si no fuiste tú, cambia tu contraseña y revisa tus sesiones en {{enlace}}.</p>',
            'nombre, portal, fecha, agente, enlace'],
    ];
    $insPlantilla = $pdo->prepare('INSERT IGNORE INTO plantillas_correo (clave, nombre, asunto, cuerpo_html, variables) VALUES (?, ?, ?, ?, ?)');
    foreach ($plantillas as $p) {
        $p[3] = '<div style="' . $estilo . '">' . $p[3] . '</div>';
        $insPlantilla->execute($p);
    }

    $configuracion = [
        ['portal.nombre', 'Puntobiker'],
        ['portal.logo', ''],
        ['portal.registro_abierto', '1'],
        ['smtp.host', ''],
        ['smtp.puerto', '587'],
        ['smtp.seguridad', 'tls'],
        ['smtp.usuario', ''],
        ['smtp.remitente', ''],
        ['smtp.remitente_nombre', 'Puntobiker'],
        ['tema.color_primario', '#ff5500'],
        ['tema.color_acento', '#0f766e'],
        ['tema.modo', 'oscuro'],
    ];
    $insConfig = $pdo->prepare('INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES (?, ?, 0)');
    foreach ($configuracion as $c) {
        $insConfig->execute($c);
    }
};

// Ejecución directa: php database/migrate_001_semilla.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 001 aplicada.\n";
    exit(0);
}

return $migracion;
