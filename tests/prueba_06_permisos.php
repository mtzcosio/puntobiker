<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Matriz de permisos, requirePermiso y efecto inmediato de cambios.

prueba_bd('Roles iniciales con su bandera es_admin', function (): void {
    $roles = array_column(datos_roles(), 'es_admin', 'clave');
    foreach (['superadmin' => 1, 'admin' => 1, 'soporte' => 1, 'admin_club' => 0, 'oficial_ruta' => 0, 'miembro' => 0, 'prospecto' => 0] as $clave => $esAdmin) {
        afirmar(isset($roles[$clave]), "falta {$clave}");
        afirmar_igual($esAdmin, (int) $roles[$clave], $clave);
    }
});

prueba_bd('superadmin tiene todos los permisos', function (): void {
    $todos = array_column(datos_permisos(), 'clave');
    $super = datos_permisos_de_rol((int) datos_rol_por_clave('superadmin')['id']);
    sort($todos);
    sort($super);
    afirmar_igual($todos, $super);
});

prueba_bd('soporte es solo lectura', function (): void {
    foreach (datos_permisos_de_rol((int) datos_rol_por_clave('soporte')['id']) as $p) {
        afirmar(str_ends_with($p, '.ver'), "soporte no debería tener {$p}");
    }
});

prueba_bd('Roles del negocio sin acceso al panel; miembro sin expedientes', function (): void {
    foreach (['admin_club', 'oficial_ruta', 'miembro', 'prospecto'] as $r) {
        afirmar(!in_array('panel.ver', datos_permisos_de_rol((int) datos_rol_por_clave($r)['id']), true), $r);
    }
    $miembro = datos_permisos_de_rol((int) datos_rol_por_clave('miembro')['id']);
    afirmar(!in_array('club.expedientes.ver', $miembro, true), 'miembro no ve expedientes');
    $oficial = datos_permisos_de_rol((int) datos_rol_por_clave('oficial_ruta')['id']);
    afirmar(in_array('club.expedientes.ver', $oficial, true) && !in_array('club.integrantes.gestionar', $oficial, true), 'oficial: lee, no gestiona');
});

prueba_bd('Sin sesión: requireUser/requirePermiso exigen iniciar sesión', function (): void {
    $_SESSION = [];
    Auth::reiniciarCache();
    afirmar_igual(null, Auth::user());
    afirmar_excepcion(SesionRequerida::class, fn () => Auth::requireUser());
    afirmar_excepcion(SesionRequerida::class, fn () => Auth::requirePermiso('panel.ver'));
});

prueba_bd('requirePermiso permite lo que el rol tiene y niega lo demás', function (): void {
    $u = crear_usuario_prueba('soporte', ['totp_activado_en' => date('Y-m-d H:i:s')]);
    simular_sesion($u);
    afirmar_igual((int) $u['id'], (int) Auth::requirePermiso('usuarios.ver')['id']);
    afirmar(Auth::tienePermiso('auditoria.ver'));
    afirmar(!Auth::tienePermiso('usuarios.editar'));
    afirmar_excepcion(AccesoDenegado::class, fn () => Auth::requirePermiso('usuarios.editar'));
    afirmar_excepcion(AccesoDenegado::class, fn () => Auth::requirePermiso('permiso.inexistente'));
});

prueba_bd('Un rol sin es_admin no pasa requireAdmin', function (): void {
    simular_sesion(crear_usuario_prueba('miembro'));
    afirmar_excepcion(AccesoDenegado::class, fn () => Auth::requireAdmin());
    afirmar(Auth::isActive());
});

prueba_bd('Admin sin 2FA solo puede ir a su perfil', function (): void {
    simular_sesion(crear_usuario_prueba('admin'));
    afirmar_excepcion(RedireccionRequerida::class, fn () => Auth::requirePermiso('usuarios.ver'));
    afirmar(is_array(Auth::requirePermiso('panel.ver', true)), 'el perfil sí se permite');
});

prueba_bd('Cambio forzado de contraseña restringe el acceso', function (): void {
    $u = crear_usuario_prueba('miembro');
    db()->prepare('UPDATE usuarios SET debe_cambiar_contrasena = 1 WHERE id = ?')->execute([$u['id']]);
    simular_sesion($u);
    afirmar_excepcion(RedireccionRequerida::class, fn () => Auth::requireUser());
});

prueba_bd('Quitar un permiso del rol aplica en la siguiente petición', function (): void {
    $u = crear_usuario_prueba('soporte', ['totp_activado_en' => date('Y-m-d H:i:s')]);
    simular_sesion($u);
    afirmar(Auth::tienePermiso('auditoria.ver'));
    $pid = db()->query("SELECT id FROM permisos WHERE clave = 'auditoria.ver'")->fetchColumn();
    db()->prepare('DELETE FROM rol_permiso WHERE rol_id = ? AND permiso_id = ?')->execute([$u['rol_id'], $pid]);
    Auth::reiniciarCache(); // = nueva petición
    afirmar(!Auth::tienePermiso('auditoria.ver'));
    db()->prepare('INSERT INTO rol_permiso (rol_id, permiso_id) VALUES (?, ?)')->execute([$u['rol_id'], $pid]);
});

prueba_bd('Cambio de rol, suspensión o revocación cierran la sesión al instante', function (): void {
    $u = crear_usuario_prueba('miembro');
    simular_sesion($u);
    db()->prepare('UPDATE usuarios SET rol_id = ? WHERE id = ?')->execute([datos_rol_por_clave('prospecto')['id'], $u['id']]);
    Auth::reiniciarCache();
    afirmar_igual(null, Auth::user(), 'rol cambiado');

    $u = crear_usuario_prueba('miembro');
    simular_sesion($u);
    db()->prepare("UPDATE usuarios SET estatus = 'suspendido' WHERE id = ?")->execute([$u['id']]);
    Auth::reiniciarCache();
    afirmar_igual(null, Auth::user(), 'suspendido');

    $u = crear_usuario_prueba('miembro');
    simular_sesion($u);
    sesiones_revocar_todas((int) $u['id']);
    Auth::reiniciarCache();
    afirmar_igual(null, Auth::user(), 'revocada');
});

prueba_bd('Expiración por inactividad (2 h usuario, 30 min admin) y absoluta (12 h)', function (): void {
    $u = crear_usuario_prueba('miembro');
    simular_sesion($u);
    $_SESSION['ultima_actividad'] = time() - SESION_INACTIVIDAD_USUARIO + 60;
    afirmar(Auth::user() !== null, 'dentro del margen');
    simular_sesion($u);
    $_SESSION['ultima_actividad'] = time() - SESION_INACTIVIDAD_USUARIO - 1;
    afirmar_igual(null, Auth::user(), 'inactividad usuario');

    $a = crear_usuario_prueba('admin', ['totp_activado_en' => date('Y-m-d H:i:s')]);
    simular_sesion($a);
    $_SESSION['ultima_actividad'] = time() - SESION_INACTIVIDAD_ADMIN - 1;
    afirmar_igual(null, Auth::user(), 'inactividad admin');

    simular_sesion($u);
    $_SESSION['inicio'] = time() - SESION_ABSOLUTA - 1;
    afirmar_igual(null, Auth::user(), 'absoluta');
});

prueba_bd('logout vacía la sesión y revoca el registro', function (): void {
    $u = crear_usuario_prueba('miembro');
    simular_sesion($u);
    $idAnterior = session_id();
    $hash = sesiones_hash_id($idAnterior);
    Auth::logout();
    afirmar(empty($_SESSION['uid']), 'sesión vacía');
    afirmar(session_id() !== $idAnterior, 'id de sesión nuevo');
    afirmar_igual(null, Auth::user(), 'ya no hay usuario');
    $st = db()->prepare('SELECT revocada_en FROM sesiones_usuario WHERE sesion_hash = ?');
    $st->execute([$hash]);
    afirmar($st->fetchColumn() !== null, 'revocada en BD');
});

prueba_bd('APP_2FA_OBLIGATORIO=0 quita la obligación en local, nunca en producción', function (): void {
    $admin = crear_usuario_prueba('admin');
    simular_sesion($admin);
    entorno_establecer('APP_2FA_OBLIGATORIO', '0');
    afirmar(!Auth::dosPasosObligatorio(), 'local con 0');
    afirmar_igual(null, Auth::restriccionPendiente($admin), 'admin sin 2FA ya no queda restringido');
    afirmar(is_array(Auth::requirePermiso('usuarios.ver')), 'entra al panel');

    entorno_establecer('APP_ENTORNO', 'produccion');
    afirmar(Auth::dosPasosObligatorio(), 'en producción siempre obligatorio');
    Auth::reiniciarCache();
    afirmar_excepcion(RedireccionRequerida::class, fn () => Auth::requirePermiso('usuarios.ver'), 'producción exige 2FA');

    entorno_establecer('APP_ENTORNO', 'local');
    entorno_establecer('APP_2FA_OBLIGATORIO', '1');
    afirmar(Auth::dosPasosObligatorio(), 'valor por defecto');
});
