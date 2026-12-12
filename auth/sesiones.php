<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$volver = volver_seguro($_POST['volver'] ?? null, 'index.php');
post_exigir($volver);

$accion = validar_enum($_POST['accion'] ?? null, ['revocar', 'revocar_otras']);
// Cerrar las propias sesiones está permitido a cualquier usuario con sesión.
$usuario = Auth::requireUser(true);
$uid = (int) $usuario['id'];

if ($accion === 'revocar_otras') {
    $n = sesiones_revocar_todas($uid, true);
    auditoria_registrar('sesiones_revocadas', 'usuarios', $uid, null, ['propias' => true, 'cantidad' => $n]);
    flash('exito', "Cerraste {$n} sesión(es) en otros dispositivos.");
    redirigir($volver);
}

if ($accion === 'revocar') {
    $sesion = sesiones_obtener((int) validar_entero($_POST['sesion_id'] ?? null, 1));
    if ($sesion === null) {
        flash('error', 'La sesión no existe.');
        redirigir($volver);
    }
    $esPropia = (int) $sesion['usuario_id'] === $uid;
    // Anti-IDOR: una sesión ajena solo con permiso, y respetando las reglas sobre cuentas admin.
    if (!$esPropia) {
        Auth::requirePermiso('sesiones.gestionar');
        $duenio = datos_usuario_por_id((int) $sesion['usuario_id']);
        if ($duenio !== null && (int) $duenio['es_admin'] === 1 && !reglas_es_superadmin($usuario)) {
            flash('error', 'Solo un superadmin puede cerrar sesiones de cuentas de administración.');
            redirigir($volver);
        }
    }
    sesiones_revocar((int) $sesion['id'], $esPropia ? $uid : null);
    auditoria_registrar('sesion_revocada', 'sesiones_usuario', (int) $sesion['id'], null, ['usuario_id' => (int) $sesion['usuario_id']]);
    if ($esPropia && hash_equals((string) $sesion['sesion_hash'], sesiones_hash_id(session_id()))) {
        Auth::logout();
        flash('info', 'Cerraste esta sesión.');
        redirigir('login.php');
    }
    flash('exito', 'Sesión cerrada.');
    redirigir($volver);
}

flash('error', 'Acción no válida.');
redirigir($volver);
