<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/roles.php');
$actor = Auth::requirePermiso('roles.editar');

$rol = datos_rol((int) validar_entero($_POST['rol_id'] ?? null, 1));
if ($rol === null) {
    flash('error', 'Rol inválido.');
    redirigir('admin/roles.php');
}
$error = reglas_validar_edicion_matriz($actor, $rol);
if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'roles', (int) $rol['id'], null, ['accion' => 'editar_permisos', 'motivo' => $error]);
    flash('error', $error);
    redirigir('admin/roles.php');
}

// 2FA obligatorio del rol. Los roles de administración lo exigen siempre.
if (($_POST['accion'] ?? '') === 'dos_pasos') {
    if ((int) $rol['es_admin'] === 1) {
        flash('error', 'Los roles de administración siempre exigen la verificación en dos pasos.');
        redirigir('admin/roles.php');
    }
    $exige = validar_casilla($_POST['exige_2fa'] ?? null) ? 1 : 0;
    if ($exige === (int) $rol['exige_2fa']) {
        flash('info', 'Sin cambios.');
        redirigir('admin/roles.php');
    }
    db()->prepare('UPDATE roles SET exige_2fa = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$exige, $actor['id'], $rol['id']]);
    auditoria_registrar('rol_2fa_cambiado', 'roles', (int) $rol['id'], ['rol' => $rol['clave'], 'exige_2fa' => (int) $rol['exige_2fa']], ['rol' => $rol['clave'], 'exige_2fa' => $exige]);
    flash('exito', $exige === 1
        ? 'El rol «' . $rol['nombre'] . '» ahora exige la verificación en dos pasos: quien no la tenga deberá activarla en su siguiente visita.'
        : 'El rol «' . $rol['nombre'] . '» ya no exige la verificación en dos pasos (quien la tenga activa la conserva).');
    redirigir('admin/roles.php');
}

// Solo ids de permisos existentes (lista blanca contra la BD).
$existentes = array_column(datos_permisos(), 'clave', 'id');
$recibidos = is_array($_POST['permisos'] ?? null) ? $_POST['permisos'] : [];
$nuevos = [];
foreach ($recibidos as $valor) {
    $pid = validar_entero($valor, 1);
    if ($pid !== null && isset($existentes[$pid])) {
        $nuevos[$pid] = true;
    }
}

$antes = datos_permisos_de_rol((int) $rol['id']);
$pdo = db();
$pdo->beginTransaction();
try {
    $pdo->prepare('DELETE FROM rol_permiso WHERE rol_id = ?')->execute([$rol['id']]);
    $ins = $pdo->prepare('INSERT INTO rol_permiso (rol_id, permiso_id) VALUES (?, ?)');
    foreach (array_keys($nuevos) as $pid) {
        $ins->execute([$rol['id'], $pid]);
    }
    $pdo->prepare('UPDATE roles SET usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actor['id'], $rol['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$despues = datos_permisos_de_rol((int) $rol['id']);
sort($antes);
sort($despues);
auditoria_registrar('permisos_cambiados', 'roles', (int) $rol['id'], ['rol' => $rol['clave'], 'permisos' => $antes], ['rol' => $rol['clave'], 'permisos' => $despues]);
// Los permisos se leen de la BD en cada petición: el cambio aplica de inmediato.
flash('exito', 'Permisos del rol «' . $rol['nombre'] . '» actualizados.');
redirigir('admin/roles.php?rol=' . (int) $rol['id']);
