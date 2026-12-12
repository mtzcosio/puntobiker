<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Diseño de los correos: maqueta con el estilo del portal, estilos en línea solo
// definidos por el código, botón para el enlace principal y vista previa con CSP propia.

$tema = ['primario' => '#ff5500', 'sobre' => '#111215', 'enlace' => '#ff8a52'];

prueba('Estilizar: enlace solo en su párrafo = botón; enlace dentro del texto = enlace normal', function () use ($tema): void {
    $html = correo_estilizar(sanitizar_html('<p><a href="https://ej.com/a">Entrar</a></p><p>Visita <a href="https://ej.com/b">el sitio</a> hoy.</p>'), $tema);
    afirmar((bool) preg_match('#<a href="https://ej.com/a"[^>]*style="display:inline-block;background:\#ff5500;color:\#111215;#', $html), 'botón con colores del tema');
    afirmar((bool) preg_match('#<a href="https://ej.com/b"[^>]*style="color:\#ff8a52;text-decoration:underline;#', $html), 'enlace en línea');
    afirmar(str_contains($html, 'margin:24px 0;'), 'el párrafo del botón lleva aire');
});

prueba('Estilizar: el style del usuario no sobrevive; solo quedan estilos del código', function () use ($tema): void {
    $entrada = '<p style="background:url(javascript:alert(1))">Hola</p><a href="javascript:alert(1)" style="position:fixed">x</a><script>alert(1)</script>';
    $html = correo_estilizar(sanitizar_html($entrada), $tema);
    afirmar(!str_contains($html, 'javascript'), $html);
    afirmar(!str_contains($html, 'position:fixed'), 'style del usuario eliminado');
    afirmar(!str_contains($html, '<script'), 'sin scripts');
    $estilos = array_values(correo_estilos_etiquetas($tema));
    preg_match_all('/style="([^"]*)"/', $html, $m);
    foreach ($m[1] as $estilo) {
        $propio = in_array(html_entity_decode($estilo), $estilos, true) || str_starts_with(html_entity_decode($estilo), 'display:inline-block');
        afirmar($propio, 'estilo no reconocido: ' . $estilo);
    }
    afirmar_igual('', correo_estilizar('', $tema), 'cuerpo vacío');
});

prueba_bd('Maqueta: documento completo con el color del tema, insignia, asunto escapado y pie', function (): void {
    $antes = configuracion_valor('tema.color_primario');
    try {
        configuracion_guardar('tema.color_primario', '#323ee7');
        $html = correo_maquetar('<p>Hola</p>', 'Prueba <b>con</b> "comillas"', 'Mi insignia');
        afirmar(str_starts_with($html, '<!DOCTYPE html>'), 'documento');
        afirmar(str_contains($html, 'background:#323ee7'), 'color primario del tema');
        afirmar(str_contains($html, 'color:#ffffff;') && str_contains($html, 'Mi insignia'), 'texto blanco sobre azul e insignia');
        afirmar(str_contains($html, 'Prueba &lt;b&gt;con&lt;/b&gt; &quot;comillas&quot;'), 'asunto escapado');
        afirmar(!str_contains($html, '<b>con</b>'), 'asunto sin HTML');
        afirmar(str_contains($html, 'name="color-scheme" content="dark"'), 'declara esquema oscuro');
        afirmar(str_contains($html, 'Gestión integral para motoclubs'), 'pie');
        afirmar(!preg_match('/<script/i', $html), 'sin scripts');
    } finally {
        configuracion_guardar('tema.color_primario', $antes);
    }
});

prueba_bd('Texto plano: el cuerpo con enlaces visibles y una firma, sin el texto de la maqueta', function (): void {
    $texto = correo_texto_plano('<p>Hola</p><p><a href="https://ej.com/r?t=1">Restablecer</a></p>');
    afirmar(str_contains($texto, 'Restablecer (https://ej.com/r?t=1)'), $texto);
    afirmar(str_contains($texto, '— ' . configuracion_valor('portal.nombre', 'Puntobiker')), 'firma');
    afirmar(!str_contains($texto, 'Gestión integral'), 'sin maqueta');
});

prueba('Envío y vista previa usan la maqueta; la vista previa tiene CSP propia sin scripts', function (): void {
    $correo = (string) file_get_contents(RAIZ . '/includes/correo.php');
    afirmar(str_contains($correo, 'correo_maquetar($html, $asunto, $etiqueta), correo_texto_plano($html)'), 'correo_enviar envuelve todo correo');
    afirmar(str_contains($correo, "correo_enviar(\$para, \$asunto, \$cuerpo, (string) \$plantilla['nombre'])"), 'la insignia es el nombre de la plantilla');
    $vista = (string) file_get_contents(RAIZ . '/admin/correo_vista.php');
    afirmar(strpos($vista, "Auth::requirePermiso('configuracion.ver')") < strpos($vista, 'correo_maquetar('), 'permiso antes de pintar');
    afirmar(str_contains($vista, "default-src 'none'; style-src 'unsafe-inline'"), 'sin scripts, solo estilos en línea');
    afirmar(str_contains($vista, "frame-ancestors 'self'"), 'solo enmarcable por el portal');
    $config = (string) file_get_contents(RAIZ . '/admin/configuracion.php');
    afirmar(substr_count($config, 'sandbox="allow-same-origin"') === 2, 'iframes con sandbox (sin allow-scripts)');
});
