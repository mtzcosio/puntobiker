<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Administración de eventos y retos: guardar, cambiar estatus, eliminar (borrador) y
 * revisar participaciones (aprobar otorga el parche; rechazar una aprobada lo revoca).
 */

post_exigir('admin/retos.php');
$accion = validar_enum($_POST['accion'] ?? null, ['guardar', 'estatus', 'eliminar', 'aprobar', 'rechazar']);
$actor = Auth::requirePermiso('retos.gestionar');
$id = validar_entero($_POST['id'] ?? '0', 0) ?? 0;
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir($id > 0 ? 'admin/reto.php?id=' . $id : 'admin/retos.php');
}

switch ($accion) {
    case 'guardar':
        [$datos, $error] = reto_validar($_POST, reto_gpx_desde_subida($_FILES['gpx'] ?? null));
        if ($error === null) {
            $r = reto_guardar($actor, $id, $datos);
            $error = $r['ok'] ? null : $r['error'];
            $id = $r['id'] ?? $id;
        }
        if ($error !== null) {
            $extra = is_array($_POST['estados_extra'] ?? null) ? implode('|', array_filter($_POST['estados_extra'], 'is_string')) : '';
            formulario_recordar(['_reto' => '1', 'estados_extra' => $extra] + array_intersect_key($_POST, array_flip([
                'tipo', 'titulo', 'descripcion', 'modalidad', 'inicio', 'fin', 'lugar', 'estado', 'punto_partida', 'punto_llegada', 'paradas',
                'distancia_km', 'mapa_url', 'requisitos', 'requiere_foto', 'insignia_id',
            ])));
            flash('error', $error);
            redirigir($id > 0 ? 'admin/reto.php?id=' . $id . '&editar=1' : 'admin/reto.php?nuevo=1');
        }
        flash('exito', 'Evento o reto guardado.');
        redirigir('admin/reto.php?id=' . $id);
        // no break: redirigir() termina
    case 'estatus':
        $nuevo = validar_enum($_POST['estatus'] ?? null, array_keys(RETO_ESTATUS)) ?? '';
        $error = reto_cambiar_estatus($actor, $id, $nuevo);
        flash($error === null ? 'exito' : 'error', $error ?? 'Estatus actualizado: ' . RETO_ESTATUS[$nuevo] . '.');
        redirigir('admin/reto.php?id=' . $id);
        // no break
    case 'eliminar':
        $error = validar_confirmacion_eliminar($_POST['confirmar'] ?? null)
            ? reto_eliminar($actor, $id)
            : 'Escribe ' . VALIDAR_PALABRA_ELIMINAR . ' para confirmar la eliminación.';
        flash($error === null ? 'exito' : 'error', $error ?? 'Evento o reto eliminado.');
        redirigir($error === null ? 'admin/retos.php' : 'admin/reto.php?id=' . $id);
        // no break
    default: // aprobar | rechazar
        $participacionId = validar_entero($_POST['participacion_id'] ?? null, 1) ?? 0;
        $nota = validar_linea(post_texto('nota'), 0, 300);
        $p = reto_participacion_obtener($participacionId);
        if ($p === null || (int) $p['reto_id'] !== $id) {
            flash('error', 'La participación no existe.');
            redirigir('admin/reto.php?id=' . $id);
        }
        $error = $nota === null ? 'La nota admite hasta 300 caracteres en una línea.' : reto_revisar($actor, $participacionId, $accion === 'aprobar', $nota);
        $exito = $accion === 'aprobar' ? 'Participación aprobada.' : ($p['estatus'] === 'aprobada' ? 'Aprobación revocada: se retiró el parche.' : 'Evidencia rechazada.');
        flash($error === null ? 'exito' : 'error', $error ?? $exito);
        redirigir('admin/reto.php?id=' . $id);
}
