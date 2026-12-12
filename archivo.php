<?php
declare(strict_types=1);

/*
 * Entrega pública de un archivo del repositorio: archivo.php?id=N
 * Imágenes en línea; documentos como descarga con su nombre original.
 * &descargar=1 fuerza la descarga también para imágenes.
 */

require __DIR__ . '/includes/bootstrap.php';

$fila = repositorio_obtener(get_entero('id'));
$ruta = $fila === null ? null : archivo_ruta((string) $fila['nombre_archivo']);
if ($fila === null || $ruta === null) {
    pagina_error(404);
}

$enLinea = $fila['tipo'] === 'imagen' && get_texto('descargar') !== '1';
$nombre = repositorio_nombre_original_limpio((string) $fila['nombre_original']);
$extension = (string) $fila['extension'];
if (strtolower((string) pathinfo($nombre, PATHINFO_EXTENSION)) !== $extension) {
    $nombre .= '.' . $extension;
}
$ascii = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $nombre) ?: 'archivo.' . $extension;

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
header_remove('Pragma');
header_remove('Expires');
header('Content-Type: ' . ($fila['mime'] === 'text/csv' ? 'text/csv; charset=UTF-8' : $fila['mime']));
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: ' . ($enLinea ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Cross-Origin-Resource-Policy: same-site');
header('Cache-Control: public, max-age=3600');
header('ETag: "' . $fila['sha256'] . '"');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), '" ') === $fila['sha256']) {
    http_response_code(304);
    exit;
}
readfile($ruta);
