<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/usuarios.php');

/** acción => permiso requerido (lista blanca) */
const ACCIONES_USUARIOS = [
    'crear' => 'usuarios.crear',
    'activar' => 'usuarios.editar',
    'suspender' => 'usuarios.editar',
    'cambiar_rol' => 'usuarios.editar',
    'reenviar_verificacion' => 'usuarios.editar',
    'verificar_manual' => 'usuarios.editar',
    'forzar_contrasena' => 'usuarios.editar',
    'eliminar' => 'usuarios.eliminar',
    'restablecer_2fa' => 'usuarios.seguridad',
    'cerrar_sesiones' => 'usuarios.seguridad',
    'nota_agregar' => 'usuarios.notas',
];

$accion = validar_enum($_POST['accion'] ?? null, array_keys(ACCIONES_USUARIOS));
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('admin/usuarios.php');
}
$actor = Auth::requirePermiso(ACCIONES_USUARIOS[$accion]);
$actorId = (int) $actor['id'];

// ---------------------------------------------------------------------------
// Crear
// ---------------------------------------------------------------------------
if ($accion === 'crear') {
    $nombre = validar_nombre(post_texto('nombre'));
    $email = validar_email(post_texto('email'));
    $rol = datos_rol((int) validar_entero($_POST['rol_id'] ?? null, 1));
    $contrasena = post_crudo('contrasena');
    formulario_recordar(['nombre' => post_texto('nombre'), 'email' => post_texto('email')]);

    $error = match (true) {
        $nombre === null => 'Nombre inválido (2 a 120 letras).',
        $email === null => 'Correo inválido.',
        $rol === null => 'Rol inválido.',
        default => reglas_validar_creacion($actor, $rol) ?? contrasena_validar_politica($contrasena, $email, $nombre),
    };
    if ($error === null && datos_email_existe($email)) {
        $error = 'Ya existe una cuenta con ese correo.';
    }
    if ($error !== null) {
        flash('error', $error);
        redirigir('admin/usuarios.php');
    }

    db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol_id, estatus, debe_cambiar_contrasena, contrasena_cambiada_en, usuario_creacion, fecha_creacion)
                   VALUES (?, ?, ?, ?, 'pendiente', 1, NOW(), ?, NOW())")
        ->execute([$nombre, $email, contrasena_hash($contrasena), $rol['id'], $actorId]);
    $id = (int) db()->lastInsertId();
    auditoria_registrar('usuario_creado', 'usuarios', $id, null, ['nombre' => $nombre, 'email' => $email, 'rol' => $rol['clave']]);

    $token = tokens_crear($id, 'verificacion_email');
    $enviado = correo_enviar_plantilla('verificacion', $email, ['nombre' => $nombre, 'enlace' => url_absoluta('verificar.php?token=' . $token)]);
    unset($_SESSION['_viejo']);
    flash('exito', 'Usuario creado. Deberá cambiar la contraseña inicial al entrar.'
        . ($enviado ? ' Le enviamos el correo de verificación.' : ' No se pudo enviar el correo de verificación: puedes verificarlo manualmente.'));
    redirigir('admin/usuario.php?id=' . $id);
}

// ---------------------------------------------------------------------------
// Acciones sobre una cuenta existente
// ---------------------------------------------------------------------------
$id = validar_entero($_POST['id'] ?? null, 1);
$objetivo = $id !== null ? datos_usuario_por_id($id) : null;
if ($objetivo === null) {
    flash('error', 'El usuario no existe.');
    redirigir('admin/usuarios.php');
}
$detalle = 'admin/usuario.php?id=' . $id;
$antes = datos_usuario_para_auditoria($objetivo);

if ($accion === 'nota_agregar') {
    $nota = validar_texto(post_texto('nota'), 1, 2000);
    if ($nota === null) {
        flash('error', 'La nota debe tener entre 1 y 2000 caracteres.');
        redirigir($detalle);
    }
    db()->prepare('INSERT INTO notas_usuario (usuario_id, nota, usuario_creacion, fecha_creacion) VALUES (?, ?, ?, NOW())')
        ->execute([$id, $nota, $actorId]);
    auditoria_registrar('nota_agregada', 'usuarios', $id, null, ['nota_id' => (int) db()->lastInsertId()]);
    flash('exito', 'Nota agregada.');
    redirigir($detalle);
}

$rolNuevo = null;
if ($accion === 'cambiar_rol') {
    $rolNuevo = datos_rol((int) validar_entero($_POST['rol_id'] ?? null, 1));
    if ($rolNuevo === null) {
        flash('error', 'Rol inválido.');
        redirigir($detalle);
    }
    if ((int) $rolNuevo['id'] === (int) $objetivo['rol_id']) {
        flash('info', 'El usuario ya tiene ese rol.');
        redirigir($detalle);
    }
}

$pdo = db();
$pdo->beginTransaction();
try {
    // Se bloquean las filas de superadmins para que dos admins no dejen el sistema sin ninguno a la vez.
    $superadmins = datos_contar_superadmins_activos(true);
    $error = reglas_validar_accion_usuario($actor, $objetivo, $accion, $rolNuevo, $superadmins);
    if ($error !== null) {
        $pdo->rollBack();
        auditoria_registrar('accion_rechazada', 'usuarios', $id, null, ['accion' => $accion, 'motivo' => $error]);
        flash('error', $error);
        redirigir($detalle);
    }

    $mensaje = '';
    switch ($accion) {
        case 'activar':
            $pdo->prepare("UPDATE usuarios SET estatus = 'activo', usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")->execute([$actorId, $id]);
            $mensaje = 'Cuenta activada.';
            break;
        case 'suspender':
            $pdo->prepare("UPDATE usuarios SET estatus = 'suspendido', usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")->execute([$actorId, $id]);
            sesiones_revocar_todas($id);
            $mensaje = 'Cuenta suspendida y sesiones cerradas.';
            break;
        case 'eliminar':
            if (!validar_confirmacion_eliminar($_POST['confirmar'] ?? null)) {
                $pdo->rollBack();
                flash('error', 'Escribe ' . VALIDAR_PALABRA_ELIMINAR . ' para confirmar la eliminación.');
                redirigir($detalle);
            }
            $pdo->prepare('UPDATE usuarios SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actorId, $id]);
            sesiones_revocar_todas($id);
            $clubBaja = integrante_baja_por_cuenta_eliminada($id, $actor);
            $mensaje = 'Cuenta eliminada.' . ($clubBaja !== null ? ' Quedó dada de baja en su motoclub (su expediente se conserva como integrante sin cuenta).' : '');
            break;
        case 'cambiar_rol':
            $pdo->prepare('UPDATE usuarios SET rol_id = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$rolNuevo['id'], $actorId, $id]);
            sesiones_revocar_todas($id);
            $mensaje = 'Rol cambiado a ' . $rolNuevo['nombre'] . '. Sus sesiones se cerraron.';
            break;
        case 'reenviar_verificacion':
            if (!empty($objetivo['email_verificado_en'])) {
                $mensaje = 'El correo ya estaba verificado.';
                break;
            }
            $token = tokens_crear($id, 'verificacion_email');
            $mensaje = correo_enviar_plantilla('verificacion', (string) $objetivo['email'], ['nombre' => (string) $objetivo['nombre'], 'enlace' => url_absoluta('verificar.php?token=' . $token)])
                ? 'Correo de verificación enviado.' : 'No se pudo enviar el correo (revisa la configuración SMTP).';
            break;
        case 'verificar_manual':
            $pdo->prepare("UPDATE usuarios SET email_verificado_en = COALESCE(email_verificado_en, NOW()), estatus = IF(estatus = 'pendiente', 'activo', estatus),
                           usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")->execute([$actorId, $id]);
            tokens_invalidar_usuario($id, 'verificacion_email');
            $mensaje = 'Correo verificado manualmente.';
            break;
        case 'forzar_contrasena':
            $pdo->prepare('UPDATE usuarios SET debe_cambiar_contrasena = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actorId, $id]);
            $mensaje = 'Deberá cambiar su contraseña en su próximo acceso.';
            break;
        case 'restablecer_2fa':
            $pdo->prepare('UPDATE usuarios SET totp_secreto_cifrado = NULL, totp_activado_en = NULL, totp_ultimo_paso = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actorId, $id]);
            $pdo->prepare('DELETE FROM codigos_respaldo_2fa WHERE usuario_id = ?')->execute([$id]);
            sesiones_revocar_todas($id);
            $mensaje = '2FA restablecido y sesiones cerradas. Deberá configurarlo de nuevo.';
            break;
        case 'cerrar_sesiones':
            $n = sesiones_revocar_todas($id);
            $mensaje = "Se cerraron {$n} sesión(es).";
            break;
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$despues = datos_usuario_por_id($id);
$eventos = [
    'activar' => 'usuario_activado', 'suspender' => 'usuario_suspendido', 'eliminar' => 'usuario_eliminado',
    'cambiar_rol' => 'rol_cambiado', 'reenviar_verificacion' => 'verificacion_reenviada', 'verificar_manual' => 'email_verificado_manual',
    'forzar_contrasena' => 'contrasena_forzada', 'restablecer_2fa' => '2fa_restablecido', 'cerrar_sesiones' => 'sesiones_revocadas',
];
auditoria_registrar($eventos[$accion], 'usuarios', $id, $antes, $despues !== null ? datos_usuario_para_auditoria($despues) : ['eliminado' => true]);
flash('exito', $mensaje);
redirigir($accion === 'eliminar' ? 'admin/usuarios.php' : $detalle);
