<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Motoclubs: solicitud de alta (usuario) y revisión (administración del portal).
 */

const ACCIONES_MOTOCLUBS = [
    'solicitar' => 'motoclubs.solicitar',
    'aprobar' => 'motoclubs.gestionar',
    'rechazar' => 'motoclubs.gestionar',
    'suspender' => 'motoclubs.gestionar',
    'reactivar' => 'motoclubs.gestionar',
    'editar' => 'motoclubs.gestionar',
    'liga' => 'motoclubs.gestionar',
    'eliminar' => 'motoclubs.gestionar',
];

$regresoSolicitud = 'app/motoclub.php';
post_exigir(($_POST['accion'] ?? '') === 'solicitar' ? $regresoSolicitud : 'admin/motoclubs.php');
$accion = validar_enum($_POST['accion'] ?? null, array_keys(ACCIONES_MOTOCLUBS));
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('admin/motoclubs.php');
}
$actor = Auth::requirePermiso(ACCIONES_MOTOCLUBS[$accion]);

// ---------------------------------------------------------------------------
// Solicitud de alta (desde el panel del usuario)
// ---------------------------------------------------------------------------
if ($accion === 'solicitar') {
    $campos = ['nombre', 'siglas', 'lema', 'descripcion', 'ciudad', 'estado', 'estado_otro', 'pais', 'anio_fundacion', 'cargo', 'telefono'];
    formulario_recordar(array_map(static fn (string $c): string => post_texto($c), array_combine($campos, $campos)));
    [$datos, $error] = motoclub_validar($_POST, true);
    if ($datos === null) {
        flash('error', $error);
        redirigir($regresoSolicitud);
    }
    $resultado = motoclub_solicitar($actor, $datos, is_array($_FILES['logo'] ?? null) ? $_FILES['logo'] : null);
    if (!$resultado['ok']) {
        flash('error', $resultado['error']);
        redirigir($regresoSolicitud);
    }
    formulario_recordar([]);
    flash('exito', 'Recibimos tu solicitud. La administración la revisará y te avisaremos por correo.');
    redirigir($regresoSolicitud);
}

// ---------------------------------------------------------------------------
// Administración del portal
// ---------------------------------------------------------------------------
$id = validar_entero($_POST['id'] ?? null, 1);
$club = $id !== null ? motoclub_obtener($id) : null;
if ($club === null) {
    flash('error', 'El motoclub no existe.');
    redirigir('admin/motoclubs.php');
}
$detalle = 'admin/motoclub.php?id=' . $id;
$correo = false;

switch ($accion) {
    case 'aprobar':
        $nota = validar_linea(post_texto('nota'), 0, 500);
        $error = $nota === null ? 'La nota admite hasta 500 caracteres en una sola línea.' : motoclub_aprobar($id, $actor, $nota, $correo);
        $exito = 'Motoclub aprobado. ' . $club['solicitante_nombre'] . ' ya es su administrador. '
            . ($correo ? 'Se le envió el aviso por correo.' : 'No se pudo enviar el aviso por correo (revisa el SMTP): avísale por otro medio.');
        break;
    case 'rechazar':
        $motivo = validar_texto(post_texto('motivo'), 5, 500);
        $error = $motivo === null ? 'Escribe el motivo del rechazo (5 a 500 caracteres).' : motoclub_rechazar($id, $actor, $motivo, $correo);
        $exito = 'Solicitud rechazada. ' . ($correo ? 'Se envió el motivo al solicitante.' : 'No se pudo enviar el motivo por correo (revisa el SMTP): avísale por otro medio.');
        break;
    case 'suspender':
        $motivo = validar_linea(post_texto('motivo'), 5, 500);
        $error = $motivo === null ? 'Escribe el motivo de la suspensión (5 a 500 caracteres).' : motoclub_cambiar_estatus($id, $actor, 'suspendido', $motivo);
        $exito = 'Motoclub suspendido.';
        break;
    case 'reactivar':
        $error = motoclub_cambiar_estatus($id, $actor, 'activo');
        $exito = 'Motoclub reactivado.';
        break;
    case 'eliminar':
        $error = validar_confirmacion_eliminar($_POST['confirmar'] ?? null)
            ? motoclub_eliminar($id, $actor)
            : 'Escribe ' . VALIDAR_PALABRA_ELIMINAR . ' para confirmar la eliminación.';
        if ($error === null) {
            flash('exito', 'Motoclub «' . $club['nombre'] . '» eliminado. Sus integrantes quedaron libres y su ficha dejó de publicarse.');
            redirigir('admin/motoclubs.php');
        }
        $exito = '';
        break;
    case 'liga':
        $error = motoclub_cambiar_slug($id, $actor, post_texto('slug'));
        $exito = 'Liga de la ficha actualizada.';
        break;
    default: // editar
        [$datos, $error] = motoclub_validar($_POST, false);
        if ($datos !== null) {
            $error = motoclub_editar($id, $actor, $datos, is_array($_FILES['logo'] ?? null) ? $_FILES['logo'] : null, validar_casilla($_POST['quitar_logo'] ?? null));
        }
        $exito = 'Datos del motoclub guardados.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'motoclubs', $id, null, ['accion' => $accion, 'motivo' => $error]);
    flash('error', $error);
    redirigir($detalle);
}
flash('exito', $exito);
redirigir($detalle);
