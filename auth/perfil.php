<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('index.php');

const ACCIONES_PERFIL = ['cambiar_contrasena', '2fa_iniciar', '2fa_cancelar', '2fa_activar', '2fa_desactivar', 'respaldo_regenerar'];

// El perfil es siempre el propio (sin id en la petición: no hay IDOR posible).
// Se permite aunque haya restricciones pendientes: aquí es donde se resuelven.
$usuario = Auth::requireUser(true);
$uid = (int) $usuario['id'];
$regreso = Auth::rutaPerfil($usuario);

$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_PERFIL);
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir($regreso);
}

$identificador = 'uid:' . $uid;
if (in_array($accion, ['cambiar_contrasena', '2fa_activar', '2fa_desactivar', 'respaldo_regenerar'], true) && limite_bloqueado('perfil', $identificador)) {
    flash('error', 'Demasiados intentos fallidos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos.');
    redirigir($regreso);
}

/** Registra un fallo de verificación y regresa. */
$fallo = static function (string $mensaje, string $evento) use ($identificador, $uid, $regreso): never {
    limite_fallo('perfil', $identificador);
    auditoria_registrar($evento, 'usuarios', $uid);
    flash('error', $mensaje);
    redirigir($regreso);
};

switch ($accion) {
    case 'cambiar_contrasena':
        if (!contrasena_verificar(post_crudo('actual'), (string) $usuario['password_hash'])) {
            $fallo('La contraseña actual no es correcta.', 'contrasena_cambio_fallido');
        }
        $nueva = post_crudo('nueva');
        $error = contrasena_validar_politica($nueva, (string) $usuario['email'], (string) $usuario['nombre']);
        if ($error === null && !hash_equals($nueva, post_crudo('confirmar'))) {
            $error = 'Las contraseñas nuevas no coinciden.';
        }
        if ($error === null && password_verify($nueva, (string) $usuario['password_hash'])) {
            $error = 'La contraseña nueva debe ser distinta de la actual.';
        }
        if ($error !== null) {
            flash('error', $error);
            redirigir($regreso);
        }
        db()->prepare('UPDATE usuarios SET password_hash = ?, contrasena_cambiada_en = NOW(), debe_cambiar_contrasena = 0,
                       usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')
            ->execute([contrasena_hash($nueva), $uid, $uid]);
        sesion_regenerar();
        $revocadas = sesiones_revocar_todas($uid, true);
        limite_exito('perfil', $identificador);
        auditoria_registrar('contrasena_cambiada', 'usuarios', $uid, null, ['sesiones_revocadas' => $revocadas]);
        correo_enviar_plantilla('contrasena_cambiada', (string) $usuario['email'], [
            'nombre' => (string) $usuario['nombre'],
            'fecha' => date('d/m/Y H:i'),
            'enlace' => url_absoluta('recuperar.php'),
        ]);
        flash('exito', 'Contraseña cambiada. Cerramos tus demás sesiones.');
        break;

    case '2fa_iniciar':
        if (!cifrado_disponible()) {
            flash('error', 'El servidor no tiene APP_CLAVE configurada: no se puede activar 2FA. Avisa al administrador.');
            redirigir($regreso);
        }
        $_SESSION['2fa_alta'] = ['secreto' => totp_generar_secreto(), 'inicio' => time()];
        break;

    case '2fa_cancelar':
        unset($_SESSION['2fa_alta']);
        break;

    case '2fa_activar':
        $alta = $_SESSION['2fa_alta'] ?? null;
        if (!is_array($alta) || time() - (int) $alta['inicio'] > 900) {
            unset($_SESSION['2fa_alta']);
            flash('error', 'El proceso expiró. Empieza de nuevo.');
            redirigir($regreso);
        }
        $paso = totp_verificar((string) $alta['secreto'], post_texto('codigo'));
        if ($paso === null) {
            $fallo('El código no coincide. Revisa la hora de tu teléfono e inténtalo de nuevo.', '2fa_alta_fallida');
        }
        $codigos = totp_respaldo_generar();
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE usuarios SET totp_secreto_cifrado = ?, totp_activado_en = NOW(), totp_ultimo_paso = ?, fecha_modificacion = NOW() WHERE id = ?')
            ->execute([cifrado_cifrar((string) $alta['secreto']), $paso, $uid]);
        totp_respaldo_guardar($uid, $codigos);
        $pdo->commit();
        unset($_SESSION['2fa_alta']);
        sesion_regenerar();
        limite_exito('perfil', $identificador);
        auditoria_registrar('2fa_activado', 'usuarios', $uid);
        $_SESSION['codigos_respaldo'] = $codigos; // se muestran una sola vez
        flash('exito', 'Verificación en dos pasos activada. Guarda tus códigos de respaldo.');
        break;

    case '2fa_desactivar':
        if (Auth::exigeDosPasos($usuario)) {
            flash('error', 'Tu rol exige la verificación en dos pasos: no se puede desactivar.');
            redirigir($regreso);
        }
        if (!contrasena_verificar(post_crudo('actual'), (string) $usuario['password_hash'])) {
            $fallo('La contraseña no es correcta.', '2fa_baja_fallida');
        }
        if (totp_verificar_usuario($usuario, post_texto('codigo')) === null) {
            $fallo('El código no es correcto.', '2fa_baja_fallida');
        }
        db()->prepare('UPDATE usuarios SET totp_secreto_cifrado = NULL, totp_activado_en = NULL, totp_ultimo_paso = NULL, fecha_modificacion = NOW() WHERE id = ?')->execute([$uid]);
        db()->prepare('DELETE FROM codigos_respaldo_2fa WHERE usuario_id = ?')->execute([$uid]);
        limite_exito('perfil', $identificador);
        auditoria_registrar('2fa_desactivado', 'usuarios', $uid);
        flash('exito', 'Verificación en dos pasos desactivada.');
        break;

    case 'respaldo_regenerar':
        if (empty($usuario['totp_activado_en'])) {
            flash('error', 'Primero activa la verificación en dos pasos.');
            redirigir($regreso);
        }
        $codigo = post_texto('codigo');
        if (!preg_match('/^\d{6}$/', $codigo) || totp_verificar_usuario($usuario, $codigo) !== 'totp') {
            $fallo('El código de tu app no es correcto.', 'respaldo_regenerar_fallido');
        }
        $codigos = totp_respaldo_generar();
        totp_respaldo_guardar($uid, $codigos);
        limite_exito('perfil', $identificador);
        auditoria_registrar('2fa_respaldo_regenerado', 'usuarios', $uid);
        $_SESSION['codigos_respaldo'] = $codigos;
        flash('exito', 'Códigos de respaldo nuevos generados. Los anteriores ya no sirven.');
        break;
}

redirigir($regreso);
