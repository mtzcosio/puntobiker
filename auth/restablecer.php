<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$token = post_texto('token');
$regreso = tokens_formato_valido($token) ? 'restablecer.php?token=' . $token : 'recuperar.php';
post_exigir($regreso);

if (limite_bloqueado('restablecer')) {
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inténtalo de nuevo.');
    redirigir('recuperar.php');
}

$fila = tokens_validar($token, 'recuperacion_password');
$usuario = $fila !== null ? datos_usuario_por_id((int) $fila['usuario_id']) : null;
if ($fila === null || $usuario === null || $usuario['estatus'] === 'suspendido') {
    limite_fallo('restablecer');
    flash('error', 'El enlace no es válido o ya venció. Solicita uno nuevo.');
    redirigir('recuperar.php');
}

$contrasena = post_crudo('contrasena');
$error = contrasena_validar_politica($contrasena, (string) $usuario['email'], (string) $usuario['nombre']);
if ($error === null && !hash_equals($contrasena, post_crudo('confirmar'))) {
    $error = 'Las contraseñas no coinciden.';
}
if ($error !== null) {
    flash('error', $error);
    redirigir($regreso);
}

// Consumir el token justo antes de cambiar (un solo uso, atómico).
if (tokens_consumir($token, 'recuperacion_password') !== (int) $usuario['id']) {
    flash('error', 'El enlace ya se usó. Solicita uno nuevo.');
    redirigir('recuperar.php');
}

$id = (int) $usuario['id'];
// Restablecer por correo demuestra que el correo es suyo.
db()->prepare("UPDATE usuarios SET password_hash = ?, contrasena_cambiada_en = NOW(), debe_cambiar_contrasena = 0,
               email_verificado_en = COALESCE(email_verificado_en, NOW()),
               estatus = IF(estatus = 'pendiente', 'activo', estatus),
               usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")
    ->execute([contrasena_hash($contrasena), $id, $id]);
tokens_invalidar_usuario($id, 'recuperacion_password');
$revocadas = sesiones_revocar_todas($id);
auditoria_registrar('contrasena_restablecida', 'usuarios', $id, null, ['sesiones_revocadas' => $revocadas], $id);

correo_enviar_plantilla('contrasena_cambiada', (string) $usuario['email'], [
    'nombre' => (string) $usuario['nombre'],
    'fecha' => date('d/m/Y H:i'),
    'enlace' => url_absoluta('recuperar.php'),
]);

flash('exito', 'Tu contraseña se cambió. Cerramos tus demás sesiones. Ya puedes iniciar sesión.');
redirigir('login.php');
