<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Foto privada de una moto: app/moto_foto.php?id=N (id de la moto).
 * La ven su dueño y quien consulta expedientes de SU club. Se descifra al vuelo.
 */

$usuario = Auth::requirePermiso('perfil.propio.editar');
$club = motoclub_de_usuario((int) $usuario['id']);
$moto = $club !== null ? moto_obtener_de_club(get_entero('id'), (int) $club['id']) : null;
if ($moto === null || !$moto['foto']) {
    pagina_error(404);
}
$st = db()->prepare('SELECT usuario_id FROM integrantes WHERE id = ? AND eliminado = 0');
$st->execute([$moto['integrante_id']]);
$duenio = $st->fetchColumn();
$esDuenio = $duenio !== false && $duenio !== null && (int) $duenio === (int) $usuario['id'];
$puedeEditarSinCuenta = ($duenio === null) && expediente_puede_editar($club) === null;
if (!$esDuenio && !$puedeEditarSinCuenta && expediente_puede_ver($club) !== null) {
    pagina_error(403);
}
$contenido = moto_foto_contenido($moto);
if ($contenido === null) {
    pagina_error(404, 'No se pudo leer la foto.');
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contenido);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
    pagina_error(404);
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($contenido));
header('Content-Disposition: inline; filename="moto.' . explode('/', $mime)[1] . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cross-Origin-Resource-Policy: same-origin');
echo $contenido;
