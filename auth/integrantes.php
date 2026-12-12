<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Gestión de integrantes por el Administrador de Club: solo dentro de SU club
 * (el club sale de la sesión, nunca del formulario).
 */

const ACCIONES_INTEGRANTES = ['crear', 'editar', 'invitar', 'cancelar_invitacion', 'baja', 'reactivar'];

post_exigir('app/integrantes.php');
$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_INTEGRANTES);
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('app/integrantes.php');
}
$actor = Auth::requirePermiso('club.integrantes.gestionar');
$club = motoclub_de_usuario((int) $actor['id']);
$motivo = integrante_puede_gestionar($club);
if ($motivo !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', null, null, ['accion' => $accion, 'motivo' => $motivo]);
    flash('error', $motivo);
    redirigir('app/integrantes.php');
}

if ($accion === 'crear') {
    $correo = mb_strtolower(post_texto('correo'));
    formulario_recordar(['nombre' => post_texto('nombre'), 'apodo' => post_texto('apodo'), 'cargo' => post_texto('cargo'), 'correo' => $correo]);
    [$datos, $error] = integrante_validar($_POST);
    if ($error === null && $correo !== '' && validar_email($correo) === null) {
        $error = 'El correo de la invitación no es válido.';
    }
    if ($error !== null) {
        flash('error', $error);
        redirigir('app/integrantes.php');
    }
    $r = integrante_crear($club, $actor, $datos, $correo);
    formulario_recordar([]);
    $detalle = 'app/integrantes.php?id=' . $r['id'];
    if (isset($r['error'])) {
        flash('aviso', 'Integrante dado de alta, pero la invitación no se envió: ' . $r['error']);
        redirigir($detalle);
    }
    flash('exito', match ($r['invitacion']) {
        null => 'Integrante dado de alta.',
        true => 'Integrante dado de alta. Le enviamos la invitación a ' . $correo . '.',
        false => 'Integrante dado de alta. La invitación quedó lista, pero el correo no se pudo enviar (revisa el SMTP): vuelve a enviarla más tarde.',
    });
    redirigir($correo !== '' ? $detalle : 'app/integrantes.php');
}

$id = validar_entero($_POST['id'] ?? null, 1);
if ($id === null || integrante_obtener($id, (int) $club['id']) === null) {
    // IDOR: un id de otro club se trata igual que uno inexistente.
    auditoria_registrar('accion_rechazada', 'integrantes', $id, null, ['accion' => $accion, 'motivo' => 'fuera de su club o inexistente']);
    flash('error', 'El integrante no existe en tu club.');
    redirigir('app/integrantes.php');
}
$detalle = 'app/integrantes.php?id=' . $id;
$enviado = false;

switch ($accion) {
    case 'editar':
        [$datos, $error] = integrante_validar($_POST);
        $rol = isset($_POST['rol']) ? validar_enum($_POST['rol'], INTEGRANTE_ROLES_ASIGNABLES) : null;
        if ($error === null && isset($_POST['rol']) && $rol === null) {
            $error = 'Rol no permitido.';
        }
        $error ??= integrante_editar($club, $actor, $id, $datos, $rol);
        $exito = 'Cambios guardados.';
        break;
    case 'invitar':
        $correo = mb_strtolower(post_texto('correo'));
        $error = integrante_invitar($club, $actor, $id, $correo, $enviado);
        $exito = $enviado ? 'Invitación enviada a ' . $correo . '. Vence en ' . INTEGRANTE_INVITACION_DIAS . ' días.'
            : 'La invitación quedó lista, pero el correo no se pudo enviar (revisa el SMTP): inténtalo más tarde.';
        break;
    case 'cancelar_invitacion':
        $error = integrante_cancelar_invitacion($club, $actor, $id);
        $exito = 'Invitación cancelada.';
        break;
    case 'baja':
        $error = integrante_baja($club, $actor, $id);
        $exito = 'Integrante dado de baja.';
        break;
    default: // reactivar
        $error = integrante_reactivar($club, $actor, $id);
        $exito = 'Integrante reactivado.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', $id, null, ['accion' => $accion, 'motivo' => $error]);
    flash('error', $error);
    redirigir($detalle);
}
flash($accion === 'invitar' && !$enviado ? 'aviso' : 'exito', $exito);
redirigir($detalle);
