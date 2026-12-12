<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/* Catálogo de parches e insignias: guardar (alta o edición, con imagen opcional) y eliminar. */

post_exigir('admin/insignias.php');
$accion = validar_enum($_POST['accion'] ?? null, ['guardar', 'eliminar']);
$actor = Auth::requirePermiso('retos.gestionar');
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('admin/insignias.php');
}
$id = validar_entero($_POST['id'] ?? '0', 0) ?? 0;

if ($accion === 'eliminar') {
    $error = validar_confirmacion_eliminar($_POST['confirmar'] ?? null)
        ? insignia_eliminar($actor, $id)
        : 'Escribe ' . VALIDAR_PALABRA_ELIMINAR . ' para confirmar la eliminación.';
    flash($error === null ? 'exito' : 'error', $error ?? 'Parche eliminado.');
    redirigir($error === null ? 'admin/insignias.php' : 'admin/insignias.php?id=' . $id);
}

[$datos, $error] = insignia_validar($_POST);
if ($error === null) {
    $r = insignia_guardar($actor, $id, $datos, $_FILES['imagen'] ?? null, ($_POST['quitar_imagen'] ?? '') === '1');
    $error = $r['ok'] ? null : $r['error'];
    $id = $r['id'] ?? $id;
}
if ($error !== null) {
    formulario_recordar(['_insignia' => '1'] + array_intersect_key($_POST, array_flip(['nombre', 'descripcion', 'clase', 'forma', 'color', 'icono'])));
    flash('error', $error);
    redirigir($id > 0 ? 'admin/insignias.php?id=' . $id : 'admin/insignias.php?nuevo=1');
}
flash('exito', 'Parche guardado.');
redirigir('admin/insignias.php');
