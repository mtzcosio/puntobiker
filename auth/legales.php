<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/configuracion.php?seccion=legales');

$tipo = validar_enum($_POST['tipo'] ?? null, array_keys(LEGAL_TIPOS));
if ($tipo === null || ($_POST['accion'] ?? '') !== 'publicar') {
    flash('error', 'Acción no válida.');
    redirigir('admin/configuracion.php?seccion=legales');
}
$actor = Auth::requirePermiso('legales.publicar');
$regreso = 'admin/configuracion.php?seccion=legales&doc=' . $tipo;

$contenido = post_crudo('contenido');
if (strlen($contenido) > LEGAL_MAX_BYTES) {
    flash('error', 'El contenido es demasiado largo (máximo 200 KB).');
    redirigir($regreso);
}
$r = legal_publicar($tipo, post_texto('titulo'), $contenido, post_texto('resumen_cambios'), (int) $actor['id']);
if (!$r['ok']) {
    // Conserva lo escrito para no perder el trabajo.
    $_SESSION['_legal_borrador'][$tipo] = ['titulo' => post_texto('titulo'), 'contenido' => mb_substr($contenido, 0, 200000), 'resumen' => post_texto('resumen_cambios')];
    flash('error', $r['error']);
    redirigir($regreso);
}
unset($_SESSION['_legal_borrador'][$tipo]);
auditoria_registrar('legal_publicado', 'documentos_legales', $r['id'], null, [
    'tipo' => $tipo, 'version' => $r['version'], 'resumen_cambios' => post_texto('resumen_cambios'),
]);
flash('exito', legal_nombre($tipo) . ': versión ' . $r['version'] . ' publicada. Ya es la vigente.');
redirigir($regreso);
