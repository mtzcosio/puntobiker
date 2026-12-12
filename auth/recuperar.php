<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('recuperar.php');

$email = mb_strtolower(post_texto('email'));
$mensaje = 'Si el correo pertenece a una cuenta, te enviamos un enlace para restablecer tu contraseña. Vence en 1 hora.';

if (limite_bloqueado('recuperar', $email)) {
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inténtalo de nuevo.');
    redirigir('recuperar.php');
}
// Cada solicitud cuenta (evita usar el formulario para inundar un buzón).
limite_fallo('recuperar', $email);

if (validar_email($email) === null) {
    flash('error', 'Escribe un correo válido.');
    redirigir('recuperar.php');
}

$usuario = datos_usuario_por_email($email);
if ($usuario !== null && $usuario['estatus'] !== 'suspendido') {
    $token = tokens_crear((int) $usuario['id'], 'recuperacion_password');
    correo_enviar_plantilla('recuperacion', (string) $usuario['email'], [
        'nombre' => (string) $usuario['nombre'],
        'enlace' => url_absoluta('restablecer.php?token=' . $token),
    ]);
    auditoria_registrar('recuperacion_solicitada', 'usuarios', (int) $usuario['id'], null, null, (int) $usuario['id']);
} else {
    auditoria_registrar('recuperacion_solicitada', 'usuarios', null, null, ['existe' => false], null);
}

// Misma respuesta exista o no la cuenta.
flash('exito', $mensaje);
redirigir('login.php');
