<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('2fa.php');

$pendiente = $_SESSION['2fa_pendiente'] ?? null;
if (!is_array($pendiente) || time() - (int) ($pendiente['inicio'] ?? 0) > 300) {
    unset($_SESSION['2fa_pendiente']);
    flash('info', 'El tiempo para verificar expiró. Inicia sesión de nuevo.');
    redirigir('login.php');
}

$uid = (int) $pendiente['uid'];
$identificador = 'uid:' . $uid;

if (limite_bloqueado('2fa', $identificador)) {
    unset($_SESSION['2fa_pendiente']);
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inicia sesión de nuevo.');
    redirigir('login.php');
}

$usuario = datos_usuario_por_id($uid);
if ($usuario === null || $usuario['estatus'] !== 'activo' || empty($usuario['totp_activado_en'])) {
    unset($_SESSION['2fa_pendiente']);
    flash('error', 'No se pudo completar el acceso. Inicia sesión de nuevo.');
    redirigir('login.php');
}

$metodo = totp_verificar_usuario($usuario, post_texto('codigo'));
if ($metodo === null) {
    limite_fallo('2fa', $identificador);
    auditoria_registrar('2fa_fallido', 'usuarios', $uid, null, null, $uid);
    flash('error', totp_secreto_ilegible($usuario)
        ? 'El servidor no pudo leer tu verificación en dos pasos por un problema de configuración del cifrado (no es tu código). Avisa a la administración del portal.'
        : 'Código incorrecto.');
    redirigir('2fa.php');
}

limite_exito('2fa', $identificador);
auditoria_registrar('2fa_correcto', 'usuarios', $uid, null, ['metodo' => $metodo], $uid);
$volver = volver_seguro($pendiente['volver'] ?? null, '');
Auth::iniciarSesion($usuario);

if ($metodo === 'respaldo') {
    $restantes = totp_respaldo_restantes($uid);
    flash($restantes <= 3 ? 'aviso' : 'info', "Usaste un código de respaldo. Te quedan {$restantes}." . ($restantes <= 3 ? ' Genera códigos nuevos en tu perfil.' : ''));
}
redirigir($volver !== '' && Auth::restriccionPendiente($usuario) === null ? $volver : Auth::rutaInicio($usuario));
