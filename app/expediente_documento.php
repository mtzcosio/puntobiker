<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Descarga de un documento del expediente: app/expediente_documento.php?id=N
 * Solo con club.expedientes.ver, del club de la sesión (IDOR: el documento se busca
 * por id Y club). Se descifra en memoria y se entrega como descarga, sin caché.
 * Cada descarga queda en la auditoría.
 */

$usuario = Auth::requirePermiso('club.expedientes.ver');
$club = motoclub_de_usuario((int) $usuario['id']);
if (expediente_puede_ver($club) !== null) {
    pagina_error(403);
}
$doc = expediente_documento_obtener(get_entero('id'), (int) $club['id']);
if ($doc === null) {
    pagina_error(404, 'El documento no existe en tu club.');
}
$contenido = expediente_documento_contenido($doc);
if ($contenido === null) {
    pagina_error(404, 'No se pudo leer el documento (el archivo falta o la clave de cifrado cambió).');
}
auditoria_registrar('expediente_documento_descargado', 'integrantes', (int) $doc['integrante_id'], null, ['documento_id' => (int) $doc['id'], 'tipo' => $doc['tipo']]);

$nombre = (string) $doc['nombre_original'];
$ascii = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $nombre) ?: 'documento';
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
header('Content-Type: ' . (isset(EXPEDIENTE_DOC_MIMES[$doc['mime']]) ? $doc['mime'] : 'application/octet-stream'));
header('Content-Length: ' . strlen($contenido));
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cross-Origin-Resource-Policy: same-origin');
header('Cache-Control: no-store, private, max-age=0');
header('Referrer-Policy: no-referrer');
echo $contenido;
