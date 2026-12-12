<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Edición del expediente de un integrante (club.expedientes.ver + club.integrantes.gestionar).
 * El club sale de la SESIÓN; el integrante se busca por id Y club, y los documentos
 * también (IDOR). Los datos personales nunca se guardan en claro ni van a la auditoría.
 */

const ACCIONES_EXPEDIENTE = ['guardar', 'historial_agregar', 'documento_subir', 'documento_eliminar'];

post_exigir('app/integrantes.php');
$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_EXPEDIENTE);
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('app/integrantes.php');
}
$actor = Auth::requirePermiso('club.expedientes.ver');
$club = motoclub_de_usuario((int) $actor['id']);
$motivo = expediente_puede_editar($club);
if ($motivo !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', null, null, ['accion' => 'expediente_' . $accion, 'motivo' => $motivo]);
    flash('error', $motivo);
    redirigir('app/integrantes.php');
}
$id = validar_entero($_POST['id'] ?? null, 1);
$integrante = $id !== null ? integrante_obtener($id, (int) $club['id']) : null;
if ($integrante === null) {
    auditoria_registrar('accion_rechazada', 'integrantes', $id, null, ['accion' => 'expediente_' . $accion, 'motivo' => 'integrante de otro club o inexistente']);
    flash('error', 'El integrante no existe en tu club.');
    redirigir('app/integrantes.php');
}
$volver = 'app/expediente.php?id=' . (int) $integrante['id'];

switch ($accion) {
    case 'guardar':
        [$datos, $error] = expediente_validar($_POST);
        if ($error === null) {
            $error = expediente_guardar($club, $actor, $integrante, $datos);
        }
        if ($error !== null) {
            // Se recuerda lo capturado (en la sesión, del lado del servidor) para no perderlo.
            $viejo = ['_id' => (int) $integrante['id']];
            foreach (array_merge(EXPEDIENTE_PLANOS, array_keys(EXPEDIENTE_CIFRADOS)) as $c) {
                $viejo[$c] = is_string($_POST[$c] ?? null) ? mb_substr($_POST[$c], 0, 2000) : '';
            }
            $_SESSION['_expediente_viejo'] = $viejo;
        }
        $exito = 'Expediente guardado.';
        break;
    case 'historial_agregar':
        $error = expediente_historial_agregar($club, $actor, $integrante, $_POST);
        $exito = 'Suceso agregado al historial.';
        break;
    case 'documento_subir':
        $error = expediente_documento_subir($club, $actor, $integrante, $_FILES['documento'] ?? null, $_POST);
        $exito = 'Documento guardado (cifrado).';
        break;
    default: // documento_eliminar
        $docId = validar_entero($_POST['documento_id'] ?? null, 1);
        $doc = $docId !== null ? expediente_documento_obtener($docId, (int) $club['id']) : null;
        $error = $doc === null || (int) $doc['integrante_id'] !== (int) $integrante['id']
            ? 'El documento no existe en este expediente.'
            : expediente_documento_eliminar($club, $actor, $docId);
        $exito = 'Documento eliminado.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', (int) $integrante['id'], null, ['accion' => 'expediente_' . $accion, 'motivo' => mb_substr($error, 0, 300)]);
    flash('error', $error);
    redirigir($volver);
}
flash('exito', $exito);
redirigir($volver);
