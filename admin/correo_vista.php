<?php
declare(strict_types=1);

/*
 * Vista previa de un correo tal como se envía (maqueta + estilos en línea), con datos
 * de ejemplo. Se muestra dentro de un <iframe> en Configuración → Plantillas de correo.
 *
 * CSP propia: los correos usan estilos en línea (style="…"), que la CSP general del portal
 * bloquea. Aquí se permiten SOLO estilos en línea; scripts, formularios y objetos, no.
 * frame-ancestors 'self' deja enmarcarla únicamente desde el propio portal (los navegadores
 * actuales dan prioridad a frame-ancestors sobre el X-Frame-Options del .htaccess).
 */

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('configuracion.ver');

$plantilla = datos_plantilla(get_texto('plantilla'));
if ($plantilla === null) {
    pagina_error(404);
}

$ejemplo = correo_datos_ejemplo($plantilla);
$asunto = correo_renderizar((string) $plantilla['asunto'], $ejemplo, false);
$html = correo_maquetar(correo_cuerpo_html((string) $plantilla['cuerpo_html'], $ejemplo), $asunto, (string) $plantilla['nombre']);

header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; font-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');
echo $html;
