<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

// Si el envío excede post_max_size PHP vacía $_POST y $_FILES (y con ello el
// token CSRF): se avisa del tamaño en lugar de "la sesión expiró". No se hace nada más.
if (metodo_es_post() && $_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('error', 'El envío es demasiado grande (máximo ' . ini_get('post_max_size') . ' en total). Sube menos archivos a la vez.');
    redirigir('admin/archivos.php');
}

post_exigir('admin/archivos.php');

$accion = validar_enum($_POST['accion'] ?? null, ['subir', 'editar', 'eliminar']);
$volver = volver_seguro(post_texto('volver'), 'admin/archivos.php');
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir($volver);
}
$actor = Auth::requirePermiso($accion === 'eliminar' ? 'archivos.eliminar' : 'archivos.subir');
$actorId = (int) $actor['id'];
$descripcion = validar_texto(post_texto('descripcion'), 0, 500);

switch ($accion) {
    case 'subir':
        $archivos = repositorio_normalizar_files($_FILES['archivos'] ?? null);
        if ($archivos === []) {
            flash('error', 'Selecciona al menos un archivo.');
            redirigir($volver);
        }
        if (count($archivos) > REPOSITORIO_MAX_ARCHIVOS) {
            flash('error', 'Máximo ' . REPOSITORIO_MAX_ARCHIVOS . ' archivos por envío.');
            redirigir($volver);
        }
        $titulo = validar_linea(post_texto('titulo'), 0, 150);
        if ($titulo === null || $descripcion === null) {
            flash('error', $titulo === null ? 'El título admite hasta 150 caracteres en una línea.' : 'La descripción admite hasta 500 caracteres.');
            redirigir($volver);
        }
        $subidos = 0;
        $errores = [];
        foreach ($archivos as $archivo) {
            $nombre = repositorio_nombre_original_limpio(is_string($archivo['name']) ? $archivo['name'] : 'archivo');
            $r = repositorio_subir($archivo, $actorId, count($archivos) === 1 ? $titulo : '', $descripcion);
            if ($r['ok']) {
                $subidos++;
                auditoria_registrar('archivo_subido', 'archivos', $r['id'], null, repositorio_para_auditoria(repositorio_obtener($r['id'])));
            } else {
                $errores[] = $nombre . ': ' . $r['error'];
            }
        }
        if ($subidos > 0) {
            flash('exito', $subidos === 1 ? 'Archivo subido.' : $subidos . ' archivos subidos.');
        }
        if ($errores) {
            flash('error', implode(' · ', array_slice($errores, 0, REPOSITORIO_MAX_ARCHIVOS)));
        }
        redirigir($volver);

    case 'editar':
        $id = validar_entero($_POST['id'] ?? null, 1);
        $antes = $id === null ? null : repositorio_obtener($id);
        if ($antes === null) {
            flash('error', 'El archivo no existe.');
            redirigir($volver);
        }
        $titulo = validar_linea(post_texto('titulo'), 1, 150);
        if ($titulo === null || $descripcion === null) {
            flash('error', $titulo === null ? 'El título es obligatorio (hasta 150 caracteres).' : 'La descripción admite hasta 500 caracteres.');
            redirigir($volver);
        }
        repositorio_editar($id, $titulo, $descripcion, $actorId);
        auditoria_registrar('archivo_editado', 'archivos', $id, repositorio_para_auditoria($antes), repositorio_para_auditoria(repositorio_obtener($id)));
        flash('exito', 'Archivo actualizado.');
        redirigir($volver);

    case 'eliminar':
        $id = validar_entero($_POST['id'] ?? null, 1);
        $antes = $id === null ? null : repositorio_obtener($id);
        if ($antes === null || !repositorio_eliminar($id, $actorId)) {
            flash('error', 'El archivo no existe.');
            redirigir($volver);
        }
        auditoria_registrar('archivo_eliminado', 'archivos', $id, repositorio_para_auditoria($antes), null);
        flash('exito', 'Archivo eliminado.');
        redirigir($volver);
}
