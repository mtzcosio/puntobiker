<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Mis motos: alta, edición, principal y baja de las motos del propio integrante.
 * Con id > 0, el Administrador de Club gestiona las de un integrante SIN cuenta.
 * El club sale de la SESIÓN; el integrante lo decide emergencia_objetivo() y la moto
 * se busca por id Y integrante (IDOR).
 */

const ACCIONES_MIS_MOTOS = ['guardar', 'principal', 'eliminar'];

post_exigir('app/mis_motos.php');
$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_MIS_MOTOS);
$actor = Auth::requirePermiso('perfil.propio.editar');
$id = validar_entero($_POST['id'] ?? '0', 0) ?? 0;
$sufijo = $id > 0 ? '?id=' . $id : '';
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('app/mis_motos.php' . $sufijo);
}
$club = motoclub_de_usuario((int) $actor['id']);
[$integrante, $motivo] = emergencia_objetivo($actor, $club, $id);
if ($integrante === null) {
    auditoria_registrar('accion_rechazada', 'integrantes', $id > 0 ? $id : null, null, ['accion' => 'moto_' . $accion, 'motivo' => $motivo]);
    flash('error', (string) $motivo);
    redirigir($id > 0 ? 'app/integrantes.php' : 'app/index.php');
}
$motoId = validar_entero($_POST['moto_id'] ?? '0', 0) ?? 0;
$volver = 'app/mis_motos.php' . $sufijo;

switch ($accion) {
    case 'guardar':
        [$datos, $error] = moto_validar($_POST);
        if ($error === null) {
            $r = moto_guardar($actor, $integrante, $motoId, $datos, $_FILES['foto'] ?? null, ($_POST['quitar_foto'] ?? '') === '1');
            $error = $r['ok'] ? null : $r['error'];
        }
        if ($error !== null) {
            // Se recuerda lo capturado (sin series ni póliza: van cifradas y se vuelven a escribir).
            $viejo = ['_moto' => $motoId, '_id' => (int) $integrante['id']];
            foreach (['marca', 'modelo', 'anio', 'cilindrada', 'tipo', 'color', 'apodo', 'placa', 'placa_estado', 'kilometraje',
                'seguro_aseguradora', 'seguro_vence', 'tarjeta_vence', 'notas', 'principal'] as $c) {
                $viejo[$c] = is_string($_POST[$c] ?? null) ? mb_substr($_POST[$c], 0, 1000) : '';
            }
            $_SESSION['_moto_viejo'] = $viejo;
            $volver .= ($sufijo === '' ? '?' : '&') . ($motoId > 0 ? 'moto=' . $motoId : 'nueva=1');
        }
        $exito = $motoId > 0 ? 'Moto actualizada.' : 'Moto registrada.';
        break;
    case 'principal':
        $error = moto_principal($actor, $integrante, $motoId);
        $exito = 'Moto principal actualizada.';
        break;
    default: // eliminar
        $error = moto_eliminar($actor, $integrante, $motoId);
        $exito = 'Moto eliminada.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', (int) $integrante['id'], null, ['accion' => 'moto_' . $accion, 'motivo' => mb_substr($error, 0, 300)]);
    flash('error', $error);
    redirigir($volver);
}
flash('exito', $exito);
redirigir($volver);
