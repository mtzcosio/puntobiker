<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Favicon configurable: recorte cuadrado a PNG con transparencia, rechazo de
// lo que no es imagen y favicon predeterminado con el color del tema.

/** Crea una imagen temporal de prueba y devuelve su ruta. */
function prueba_favicon_imagen(int $ancho, int $alto, string $formato = 'png'): string
{
    $img = imagecreatetruecolor($ancho, $alto);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    // Banda roja opaca al centro: tras el recorte debe quedar en medio.
    imagefilledrectangle($img, intdiv($ancho, 2) - 10, 0, intdiv($ancho, 2) + 10, $alto - 1, imagecolorallocatealpha($img, 255, 0, 0, 0));
    $ruta = tempnam(sys_get_temp_dir(), 'fav');
    $formato === 'jpg' ? imagejpeg($img, $ruta) : imagepng($img, $ruta);
    return $ruta;
}

prueba('Favicon: imagen rectangular → PNG cuadrado de 192 px, recortado al centro y con transparencia', function (): void {
    $origen = prueba_favicon_imagen(600, 300);
    $r = archivo_favicon($origen, (int) filesize($origen));
    @unlink($origen);
    afirmar($r['ok'] ?? false, 'debe aceptarse: ' . ($r['error'] ?? ''));
    $ruta = archivo_ruta($r['nombre']);
    try {
        afirmar($ruta !== null, 'el archivo debe existir en uploads');
        afirmar((bool) preg_match('/^[a-f0-9]{32}\.png$/', $r['nombre']), 'nombre hash .png');
        afirmar_igual('image/png', archivo_mime_real($ruta));
        [$ancho, $alto] = getimagesize($ruta);
        afirmar_igual([ARCHIVOS_FAVICON_LADO, ARCHIVOS_FAVICON_LADO], [$ancho, $alto]);
        $img = imagecreatefrompng($ruta);
        $esquina = imagecolorsforindex($img, imagecolorat($img, 2, 2));
        afirmar_igual(127, $esquina['alpha'], 'la esquina conserva la transparencia');
        $centro = imagecolorsforindex($img, imagecolorat($img, 96, 96));
        afirmar($centro['red'] > 200 && $centro['alpha'] === 0, 'la banda central queda en el centro');
    } finally {
        archivo_borrar($r['nombre']);
    }
});

prueba('Favicon: JPG también se acepta y sale como PNG', function (): void {
    $origen = prueba_favicon_imagen(64, 64, 'jpg');
    $r = archivo_favicon($origen, (int) filesize($origen));
    @unlink($origen);
    afirmar($r['ok'] ?? false, 'jpg aceptado');
    afirmar(str_ends_with($r['nombre'], '.png'), 'se guarda como png');
    archivo_borrar($r['nombre']);
});

prueba('Favicon: rechaza lo que no es imagen, imágenes diminutas y archivos grandes', function (): void {
    $texto = tempnam(sys_get_temp_dir(), 'fav');
    file_put_contents($texto, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    afirmar_igual(false, archivo_favicon($texto, (int) filesize($texto))['ok'], 'svg/texto');
    file_put_contents($texto, '%PDF-1.4 hola');
    afirmar_igual(false, archivo_favicon($texto, (int) filesize($texto))['ok'], 'pdf');
    @unlink($texto);

    $chica = prueba_favicon_imagen(8, 8);
    afirmar_igual(false, archivo_favicon($chica, (int) filesize($chica))['ok'], 'menor de 16 px');
    @unlink($chica);

    $normal = prueba_favicon_imagen(64, 64);
    afirmar_igual(false, archivo_favicon($normal, ARCHIVOS_MAX_BYTES + 1)['ok'], 'tamaño declarado excesivo');
    @unlink($normal);
});

prueba_bd('Favicon predeterminado: SVG con el color primario del tema en data-URI', function (): void {
    $antes = configuracion_valor('tema.color_primario');
    configuracion_guardar('tema.color_primario', '#123abc');
    configuracion_guardar('portal.favicon', '');
    try {
        afirmar(str_contains(favicon_svg(), 'fill="#123abc"'), 'usa el color primario');
        $html = favicon_html();
        afirmar(str_contains($html, 'rel="icon" type="image/svg+xml" href="data:image/svg+xml,'), 'data-URI svg');
        afirmar(!str_contains($html, 'apple-touch-icon'), 'iOS no acepta SVG: sin apple-touch-icon');
        afirmar(!str_contains($html, '<svg'), 'el SVG va codificado, no en crudo');
    } finally {
        configuracion_guardar('tema.color_primario', $antes);
    }
});

prueba_bd('Favicon subido: se usa en icon y apple-touch-icon; valor manipulado cae al predeterminado', function (): void {
    $origen = prueba_favicon_imagen(200, 200);
    $r = archivo_favicon($origen, (int) filesize($origen));
    @unlink($origen);
    try {
        configuracion_guardar('portal.favicon', $r['nombre']);
        afirmar_igual($r['nombre'], favicon_archivo());
        $html = favicon_html();
        $url = e(archivo_url($r['nombre']));
        afirmar(str_contains($html, 'rel="icon" type="image/png" sizes="192x192" href="' . $url . '"'), 'icon png');
        afirmar(str_contains($html, 'rel="apple-touch-icon" href="' . $url . '"'), 'apple-touch-icon');

        configuracion_guardar('portal.favicon', '../../database/.env');
        afirmar_igual('', favicon_archivo(), 'ruta manipulada');
        configuracion_guardar('portal.favicon', str_repeat('a', 32) . '.png');
        afirmar_igual('', favicon_archivo(), 'nombre válido pero inexistente');
        afirmar(str_contains(favicon_html(), 'image/svg+xml'), 'cae al predeterminado');
    } finally {
        configuracion_guardar('portal.favicon', '');
        archivo_borrar($r['nombre']);
    }
});

prueba('favicon.php: público, sin sesión, solo GET/HEAD; /favicon.ico se reescribe hacia él', function (): void {
    $codigo = (string) file_get_contents(RAIZ . '/favicon.php');
    afirmar(str_contains($codigo, 'const SIN_SESION = true;'), 'sin sesión');
    afirmar(strpos($codigo, 'SIN_SESION') < strpos($codigo, 'bootstrap.php'), 'SIN_SESION antes del bootstrap');
    afirmar(str_contains($codigo, "['GET', 'HEAD']"), 'solo GET/HEAD');
    afirmar(str_contains($codigo, 'nosniff'), 'nosniff');
    $htaccess = (string) file_get_contents(RAIZ . '/.htaccess');
    afirmar(str_contains($htaccess, 'RewriteRule ^favicon\.ico$ favicon.php [L]'), 'regla en .htaccess');
});
