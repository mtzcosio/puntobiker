<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Participar en eventos y retos: inscribir (al integrante o al club), enviar evidencia y
 * retirarse. El club sale de la SESIÓN y la participación se busca por id Y club (IDOR);
 * reto_puede_actuar() decide si es del actor (o del club y el actor lo gestiona).
 */

post_exigir('app/retos.php');
$accion = validar_enum($_POST['accion'] ?? null, ['inscribir', 'enviar', 'retirar']);
$actor = Auth::requirePermiso('retos.participar');
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('app/retos.php');
}
$club = motoclub_de_usuario((int) $actor['id']);
if ($club === null || $club['estatus'] !== 'activo') {
    flash('error', $club === null ? 'Para participar debes pertenecer a un motoclub.' : 'Tu motoclub no está activo.');
    redirigir('app/retos.php');
}

if ($accion === 'inscribir') {
    $retoId = validar_entero($_POST['reto_id'] ?? null, 1) ?? 0;
    $reto = reto_obtener_publico($retoId);
    if ($reto === null) {
        flash('error', 'El evento o reto no existe.');
        redirigir('app/retos.php');
    }
    $r = reto_inscribir($actor, $club, $reto);
    if (!$r['ok']) {
        auditoria_registrar('accion_rechazada', 'retos', $retoId, null, ['accion' => 'reto_inscribir', 'motivo' => $r['error']]);
    }
    flash($r['ok'] ? 'exito' : 'error', $r['ok'] ? ($reto['modalidad'] === 'motoclub' ? 'Tu club quedó inscrito.' : 'Quedaste inscrito.') . ' Envía la evidencia antes de la fecha límite.' : $r['error']);
    redirigir('app/retos.php?id=' . $retoId);
}

$participacion = reto_participacion_de_club(validar_entero($_POST['participacion_id'] ?? null, 1) ?? 0, (int) $club['id']);
if ($participacion === null) {
    auditoria_registrar('accion_rechazada', 'retos', null, null, ['accion' => 'reto_' . $accion, 'motivo' => 'participación inexistente o de otro club']);
    flash('error', 'La participación no existe.');
    redirigir('app/retos.php');
}
$volver = 'app/retos.php?id=' . (int) $participacion['reto_id'];

if ($accion === 'retirar') {
    $error = reto_retirar($actor, $club, $participacion);
    $exito = 'Inscripción retirada.';
} else {
    [$datos, $error] = reto_evidencia_validar($_POST);
    if ($error === null) {
        $error = reto_enviar_evidencia($actor, $club, $participacion, $datos, $_FILES['foto'] ?? null);
    }
    $exito = 'Evidencia enviada: la administración la revisará.';
}
if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'retos', (int) $participacion['reto_id'], null, ['accion' => 'reto_' . $accion, 'motivo' => mb_substr($error, 0, 300)]);
    flash('error', $error);
    redirigir($volver);
}
flash('exito', $exito);
redirigir($volver);
