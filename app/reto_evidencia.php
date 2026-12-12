<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Foto de evidencia de una participación: app/reto_evidencia.php?id=N (id de la participación).
 * La ven la administración (retos.gestionar), quien participó y, si participó el club, su
 * club; las de un integrante también quien gestiona integrantes de SU club. Se descifra al vuelo.
 */

$usuario = Auth::requireUser();
$id = get_entero('id');
$participacion = null;
if (Auth::tienePermiso('retos.gestionar')) {
    $participacion = reto_participacion_obtener($id);
} elseif (Auth::tienePermiso('retos.participar')) {
    $club = motoclub_de_usuario((int) $usuario['id']);
    $participacion = $club !== null ? reto_participacion_de_club($id, (int) $club['id']) : null;
    if ($participacion !== null) {
        $propia = $participacion['integrante_id'] !== null && (int) ($participacion['integrante_usuario'] ?? 0) === (int) $usuario['id'];
        if (!$propia && $participacion['integrante_id'] !== null && !Auth::tienePermiso('club.integrantes.gestionar')) {
            pagina_error(403);
        }
    }
} else {
    pagina_error(403);
}
if ($participacion === null || !$participacion['evidencia']) {
    pagina_error(404);
}
$contenido = reto_evidencia_contenido($participacion);
if ($contenido === null) {
    pagina_error(404, 'No se pudo leer la foto.');
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contenido);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
    pagina_error(404);
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($contenido));
header('Content-Disposition: inline; filename="evidencia.' . explode('/', $mime)[1] . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cross-Origin-Resource-Policy: same-origin');
echo $contenido;
