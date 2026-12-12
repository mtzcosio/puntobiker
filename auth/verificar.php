<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('login.php');

$token = post_texto('token');

if (limite_bloqueado('verificar')) {
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inténtalo de nuevo.');
    redirigir('login.php');
}

$usuarioId = tokens_consumir($token, 'verificacion_email');
if ($usuarioId === null) {
    limite_fallo('verificar');
    auditoria_registrar('verificacion_fallida', 'usuarios', null, null, null, null);
    flash('error', 'El enlace no es válido o ya venció. Si tu cuenta sigue pendiente, regístrate de nuevo con el mismo correo para recibir otro enlace.');
    redirigir('login.php');
}

$usuario = datos_usuario_por_id($usuarioId);
if ($usuario === null) {
    flash('error', 'La cuenta ya no existe.');
    redirigir('login.php');
}

db()->prepare("UPDATE usuarios SET email_verificado_en = COALESCE(email_verificado_en, NOW()),
               estatus = IF(estatus = 'pendiente', 'activo', estatus), fecha_modificacion = NOW() WHERE id = ?")
    ->execute([$usuarioId]);
auditoria_registrar('email_verificado', 'usuarios', $usuarioId, ['estatus' => $usuario['estatus']], ['estatus' => $usuario['estatus'] === 'pendiente' ? 'activo' : $usuario['estatus']], $usuarioId);

flash('exito', 'Tu correo quedó verificado. Ya puedes iniciar sesión.');
redirigir('login.php');
