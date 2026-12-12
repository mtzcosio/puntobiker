<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('login.php');

$email = mb_strtolower(post_texto('email'));
$contrasena = post_crudo('contrasena');
$volver = volver_seguro($_POST['volver'] ?? null, '');
$regresoLogin = 'login.php' . ($volver !== '' ? '?volver=' . rawurlencode($volver) : '');
formulario_recordar(['email' => $email]);

$mensajeGenerico = 'Correo o contraseña incorrectos.';

if (limite_bloqueado('login', $email)) {
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inténtalo de nuevo.');
    redirigir($regresoLogin);
}

$usuario = validar_email($email) !== null ? datos_usuario_por_email($email) : null;
$nuevoHash = null;
// Si la cuenta no existe se verifica contra un hash ficticio: mismo tiempo de respuesta.
$correcta = contrasena_verificar($contrasena, $usuario['password_hash'] ?? null, $nuevoHash);

if (!$correcta || $usuario === null) {
    limite_fallo('login', $email);
    auditoria_registrar('login_fallido', 'usuarios', $usuario['id'] ?? null, null, ['email' => mb_substr($email, 0, 190)], $usuario !== null ? (int) $usuario['id'] : null);
    flash('error', $mensajeGenerico);
    redirigir($regresoLogin);
}

$id = (int) $usuario['id'];
if ($nuevoHash !== null) {
    db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')->execute([$nuevoHash, $id]);
}

// Solo quien conoce la contraseña llega a estos mensajes.
if ($usuario['estatus'] === 'pendiente') {
    auditoria_registrar('login_rechazado', 'usuarios', $id, null, ['motivo' => 'pendiente'], $id);
    flash('aviso', 'Tu cuenta aún no está activa. Revisa tu correo y abre el enlace de verificación.');
    redirigir($regresoLogin);
}
if ($usuario['estatus'] !== 'activo') {
    auditoria_registrar('login_rechazado', 'usuarios', $id, null, ['motivo' => $usuario['estatus']], $id);
    flash('error', 'Tu cuenta no está disponible. Contacta al administrador.');
    redirigir($regresoLogin);
}

limite_exito('login', $email);
unset($_SESSION['_viejo']);

if (!empty($usuario['totp_activado_en'])) {
    // Falta el segundo paso: todavía no hay sesión de usuario.
    sesion_regenerar();
    $_SESSION['2fa_pendiente'] = ['uid' => $id, 'inicio' => time(), 'volver' => $volver];
    redirigir('2fa.php');
}

Auth::iniciarSesion($usuario);
redirigir($volver !== '' && Auth::restriccionPendiente($usuario) === null ? $volver : Auth::rutaInicio($usuario));
