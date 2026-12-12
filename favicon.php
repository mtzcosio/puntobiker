<?php
declare(strict_types=1);

/*
 * Favicon para quien lo pide directo en /favicon.ico (navegadores, lectores RSS,
 * buscadores). .htaccess reescribe /favicon.ico hacia este archivo.
 * Las páginas ya lo declaran en el <head> con favicon_html().
 * Sin sesión: es un recurso público que se pide en cada visita.
 */

const SIN_SESION = true;

require __DIR__ . '/includes/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$archivo = favicon_archivo();
$ruta = $archivo !== '' ? archivo_ruta($archivo) : null;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');

if ($ruta !== null) {
    header('Content-Type: image/png');
    header('Content-Length: ' . (string) filesize($ruta));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($ruta);
    }
    exit;
}

$svg = favicon_svg();
header('Content-Type: image/svg+xml; charset=UTF-8');
header('Content-Length: ' . (string) strlen($svg));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    echo $svg;
}
