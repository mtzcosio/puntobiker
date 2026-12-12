<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * «Mi expediente»: datos básicos, ficha de emergencia y QR del propio integrante.
 * Con id > 0, el Administrador de Club captura la ficha de un integrante SIN cuenta.
 * El club sale de la SESIÓN y el integrante lo decide emergencia_objetivo() (IDOR).
 */

const ACCIONES_MI_EXPEDIENTE = ['guardar_basicos', 'guardar_ficha', 'qr_activar', 'qr_opciones', 'qr_desactivar', 'qr_regenerar'];

post_exigir('app/mi_expediente.php');
$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_MI_EXPEDIENTE);
$actor = Auth::requirePermiso('perfil.propio.editar');
$id = validar_entero($_POST['id'] ?? '0', 0) ?? 0;
$volver = 'app/mi_expediente.php' . ($id > 0 ? '?id=' . $id : '');
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir($volver);
}
$club = motoclub_de_usuario((int) $actor['id']);
[$integrante, $motivo] = emergencia_objetivo($actor, $club, $id);
if ($integrante === null) {
    auditoria_registrar('accion_rechazada', 'integrantes', $id > 0 ? $id : null, null, ['accion' => 'mi_expediente_' . $accion, 'motivo' => $motivo]);
    flash('error', (string) $motivo);
    redirigir($id > 0 ? 'app/integrantes.php' : 'app/index.php');
}
$propio = (int) ($integrante['usuario_id'] ?? 0) === (int) $actor['id'];

switch ($accion) {
    case 'guardar_basicos':
        // Solo el propio integrante; los de un integrante sin cuenta se editan en su expediente.
        $error = $propio ? emergencia_guardar_basicos($club, $actor, $integrante, $_POST) : 'Edita estos datos desde el expediente del integrante.';
        if ($error !== null && $propio) {
            $viejo = ['_tipo' => 'basicos'];
            foreach (EMERGENCIA_BASICOS as $c) {
                $viejo[$c] = is_string($_POST[$c] ?? null) ? mb_substr($_POST[$c], 0, 300) : '';
            }
            $_SESSION['_mi_expediente_viejo'] = $viejo;
        }
        $exito = 'Datos básicos guardados.';
        break;
    case 'guardar_ficha':
        [$datos, $error] = emergencia_validar($_POST);
        if ($error === null) {
            $error = emergencia_guardar($actor, $integrante, $datos);
        }
        if ($error !== null) {
            $viejo = ['_tipo' => 'ficha', '_id' => (int) $integrante['id']];
            foreach (['sangre', 'donador', ...array_keys(EMERGENCIA_TEXTOS)] as $c) {
                $viejo[$c] = is_string($_POST[$c] ?? null) ? mb_substr($_POST[$c], 0, 600) : '';
            }
            $viejo['contactos'] = [];
            for ($i = 0; $i < EMERGENCIA_CONTACTOS_MAX; $i++) {
                $viejo['contactos'][] = [
                    'nombre' => is_string($_POST['contacto_nombre'][$i] ?? null) ? mb_substr($_POST['contacto_nombre'][$i], 0, 80) : '',
                    'parentesco' => is_string($_POST['contacto_parentesco'][$i] ?? null) ? mb_substr($_POST['contacto_parentesco'][$i], 0, 40) : '',
                    'telefono' => is_string($_POST['contacto_telefono'][$i] ?? null) ? mb_substr($_POST['contacto_telefono'][$i], 0, 30) : '',
                ];
            }
            $_SESSION['_mi_expediente_viejo'] = $viejo;
        }
        $exito = 'Ficha de emergencia guardada.';
        break;
    case 'qr_activar':
        $error = emergencia_qr_activar($actor, $integrante, $_POST);
        $exito = 'QR de emergencia activado. Descárgalo o imprime las etiquetas.';
        break;
    case 'qr_opciones':
        $error = emergencia_qr_opciones($actor, $integrante, $_POST);
        $exito = 'Se actualizó lo que muestra el QR.';
        break;
    case 'qr_desactivar':
        $error = emergencia_qr_desactivar($actor, $integrante);
        $exito = 'QR desactivado: quien lo escanee ya no verá tu ficha.';
        break;
    default: // qr_regenerar
        $error = emergencia_qr_regenerar($actor, $integrante);
        $exito = 'Se generó un QR nuevo. Los impresos anteriores ya no funcionan: imprime y pega el nuevo.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'integrantes', (int) $integrante['id'], null, ['accion' => 'mi_expediente_' . $accion, 'motivo' => mb_substr($error, 0, 300)]);
    flash('error', $error);
    redirigir($volver);
}
flash('exito', $exito);
redirigir($volver);
