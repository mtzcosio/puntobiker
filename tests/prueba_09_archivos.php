<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Subidas: tipo real, tamaño, nombre hash, recodificación y borrado seguro.

$tmp = sys_get_temp_dir() . '/pb_pruebas_archivos';
if (!is_dir($tmp)) {
    mkdir($tmp, 0700, true);
}
$creados = [];

prueba('La extensión GD está disponible', function (): void {
    afirmar(extension_loaded('gd'), 'Activa extension=gd en php.ini');
});

prueba('Imagen PNG válida: se acepta con nombre hash y se recodifica sin carga oculta', function () use ($tmp, &$creados): void {
    if (!extension_loaded('gd')) {
        throw new FalloPrueba('GD no disponible');
    }
    $img = imagecreatetruecolor(20, 20);
    imagefilledrectangle($img, 0, 0, 19, 19, imagecolorallocate($img, 200, 60, 10));
    $ruta = $tmp . '/foto.png';
    imagepng($img, $ruta);
    // Carga útil escondida después de la imagen (polyglot)
    file_put_contents($ruta, '<?php system($_GET["c"]); ?>', FILE_APPEND);
    $r = archivo_procesar($ruta, filesize($ruta));
    afirmar($r['ok'], $r['error'] ?? '');
    $creados[] = $r['nombre'];
    afirmar(archivo_nombre_valido($r['nombre']), 'nombre hash');
    afirmar(!str_contains($r['nombre'], 'foto'), 'no usa el nombre original');
    $contenido = (string) file_get_contents(ARCHIVOS_DIR . '/' . $r['nombre']);
    afirmar(!str_contains($contenido, '<?php'), 'la recodificación elimina la carga');
});

prueba('JPEG con metadatos EXIF: se eliminan', function () use ($tmp, &$creados): void {
    $img = imagecreatetruecolor(10, 10);
    $ruta = $tmp . '/foto.jpg';
    imagejpeg($img, $ruta);
    // Insertar un segmento COM con texto justo después de SOI.
    $datos = (string) file_get_contents($ruta);
    $coment = 'GPS-SECRETO-19.4326';
    $datos = substr($datos, 0, 2) . "\xFF\xFE" . pack('n', strlen($coment) + 2) . $coment . substr($datos, 2);
    file_put_contents($ruta, $datos);
    $r = archivo_procesar($ruta, filesize($ruta));
    afirmar($r['ok'], $r['error'] ?? '');
    $creados[] = $r['nombre'];
    afirmar(!str_contains((string) file_get_contents(ARCHIVOS_DIR . '/' . $r['nombre']), 'GPS-SECRETO'));
});

prueba('Un PHP disfrazado de imagen se rechaza (tipo real con finfo)', function () use ($tmp): void {
    $ruta = $tmp . '/shell.png';
    file_put_contents($ruta, "<?php echo 'hola'; ?>");
    afirmar(!archivo_procesar($ruta, filesize($ruta))['ok']);
    $ruta = $tmp . '/img.svg';
    file_put_contents($ruta, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    afirmar(!archivo_procesar($ruta, filesize($ruta))['ok'], 'SVG no permitido');
});

prueba('Tamaño máximo y archivo vacío', function () use ($tmp): void {
    $ruta = $tmp . '/grande.png';
    file_put_contents($ruta, str_repeat('a', 100));
    afirmar(!archivo_procesar($ruta, filesize($ruta), ARCHIVOS_IMAGENES, 50)['ok'], 'excede');
    afirmar(!archivo_procesar($ruta, 0)['ok'], 'vacío');
});

prueba('Una subida que no viene de HTTP se rechaza', function () use ($tmp): void {
    $r = archivo_guardar_subida(['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp . '/foto.png', 'size' => 10]);
    afirmar(!$r['ok']);
    afirmar(!archivo_guardar_subida(['error' => UPLOAD_ERR_INI_SIZE])['ok']);
});

prueba('archivo_borrar() rechaza rutas maliciosas', function (): void {
    $malas = ['../config.php', '..\\config.php', '../../index.php', '/etc/passwd', 'C:\\Windows\\win.ini',
        'config.php', '.htaccess', 'index.html', str_repeat('a', 32) . '.php', str_repeat('a', 32) . '.png/../../config.php',
        str_repeat('a', 32) . ".png\0.php", '', 'ABCDEF' . str_repeat('0', 26) . '.png'];
    foreach ($malas as $m) {
        afirmar(!archivo_borrar($m), 'debió rechazar: ' . $m);
    }
    afirmar(is_file(RAIZ . '/config.php'), 'config.php sigue ahí');
    afirmar(is_file(ARCHIVOS_DIR . '/.htaccess'), '.htaccess sigue ahí');
    afirmar(!archivo_borrar(str_repeat('b', 32) . '.png'), 'inexistente');
});

prueba('archivo_borrar() borra un archivo subido válido', function () use (&$creados): void {
    afirmar($creados !== [], 'no hay archivos de prueba');
    foreach ($creados as $n) {
        afirmar(archivo_borrar($n), $n);
        afirmar(!is_file(ARCHIVOS_DIR . '/' . $n));
    }
});

prueba('assets/uploads tiene .htaccess que impide ejecutar PHP', function (): void {
    $h = (string) file_get_contents(ARCHIVOS_DIR . '/.htaccess');
    afirmar(str_contains($h, 'php_flag engine off') && str_contains($h, 'RemoveHandler'));
});
