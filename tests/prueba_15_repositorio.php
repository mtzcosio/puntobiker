<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Repositorio de archivos: documentos, Office reales y falsos, imágenes grandes,
// duplicados, edición, borrado y permisos.

$tmp = sys_get_temp_dir() . '/pb_pruebas_repositorio';
if (!is_dir($tmp)) {
    mkdir($tmp, 0700, true);
}
$generados = [];

/** Procesa con las reglas del repositorio. */
$procesar = static function (string $ruta, string $nombreOriginal) use (&$generados): array {
    $r = archivo_procesar($ruta, (int) filesize($ruta), REPOSITORIO_MIMES, REPOSITORIO_MAX_BYTES, [
        'nombre_original' => $nombreOriginal,
        'max_entrada' => REPOSITORIO_MAX_ENTRADA,
        'lado_maximo' => REPOSITORIO_LADO_MAXIMO,
    ]);
    if ($r['ok']) {
        $generados[] = $r['nombre'];
    }
    return $r;
};

/** Crea un Office mínimo (ZIP con su estructura). */
$crearOffice = static function (string $ruta, string $parte, string $extra = ''): void {
    $zip = new ZipArchive();
    $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships/>');
    $zip->addFromString($parte, '<?xml version="1.0"?><x/>');
    if ($extra !== '') {
        $zip->addFromString($extra, 'binario');
    }
    $zip->close();
};

$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

prueba('PDF real se acepta como documento con sha256 y nombre hash .pdf', function () use ($tmp, $pdf, $procesar): void {
    file_put_contents($tmp . '/reglamento.pdf', $pdf);
    $r = $procesar($tmp . '/reglamento.pdf', 'Reglamento 2026.pdf');
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual('documento', $r['tipo']);
    afirmar_igual('pdf', $r['extension']);
    afirmar(archivo_nombre_valido($r['nombre']));
    afirmar_igual(hash('sha256', $pdf), $r['sha256']);
    afirmar_igual(null, $r['ancho']);
});

prueba('DOCX y XLSX reales se aceptan; la extensión la decide el contenido', function () use ($tmp, $procesar, $crearOffice): void {
    afirmar(class_exists('ZipArchive'), 'Falta la extensión zip');
    $crearOffice($tmp . '/a.docx', 'word/document.xml');
    $r = $procesar($tmp . '/a.docx', 'Convocatoria.docx');
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual('docx', $r['extension']);
    $crearOffice($tmp . '/b.xlsx', 'xl/workbook.xml');
    $r = $procesar($tmp . '/b.xlsx', 'Rutas.xlsx');
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual('xlsx', $r['extension']);
});

prueba('ZIP disfrazado de .docx, Office con macros y docx sin su parte se rechazan; el tipo lo decide el contenido', function () use ($tmp, $procesar, $crearOffice): void {
    $zip = new ZipArchive();
    $zip->open($tmp . '/falso.docx', ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('malware.exe', 'MZ');
    $zip->close();
    afirmar(!$procesar($tmp . '/falso.docx', 'Oficio.docx')['ok'], 'zip cualquiera');
    $crearOffice($tmp . '/macro.docx', 'word/document.xml', 'word/vbaProject.bin');
    afirmar(!$procesar($tmp . '/macro.docx', 'Oficio.docx')['ok'], 'con macros');
    $crearOffice($tmp . '/cruzado.docx', 'xl/workbook.xml');
    $r = $procesar($tmp . '/cruzado.docx', 'Oficio.docx');
    afirmar(!$r['ok'] || $r['extension'] === 'xlsx', 'xlsx renombrado a docx: se rechaza o se guarda como xlsx, nunca como docx');
    $crearOffice($tmp . '/vacio.docx', 'otra/cosa.xml');
    afirmar(!$procesar($tmp . '/vacio.docx', 'Oficio.docx')['ok'], 'docx sin word/document.xml');
    afirmar(!$procesar($tmp . '/falso.docx', 'paquete.zip')['ok'], '.zip no permitido');
});

prueba('CSV solo con extensión .csv; texto plano o binario con otra extensión se rechaza', function () use ($tmp, $procesar): void {
    file_put_contents($tmp . '/rutas.csv', "fecha,destino\n2026-12-07,Valle de Bravo\n");
    $r = $procesar($tmp . '/rutas.csv', 'rutas.csv');
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual('csv', $r['extension']);
    afirmar(!$procesar($tmp . '/rutas.csv', 'notas.txt')['ok'], 'txt');
    afirmar(!$procesar($tmp . '/rutas.csv', 'pagina.html')['ok'], 'html');
    file_put_contents($tmp . '/bin.csv', "a,b\n\0\0\0");
    afirmar(!$procesar($tmp . '/bin.csv', 'bin.csv')['ok'], 'binario con extensión csv');
});

prueba('HTML, SVG y PHP disfrazados de PDF o imagen se rechazan', function () use ($tmp, $procesar): void {
    file_put_contents($tmp . '/x.pdf', '<html><script>alert(1)</script></html>');
    afirmar(!$procesar($tmp . '/x.pdf', 'x.pdf')['ok'], 'html');
    file_put_contents($tmp . '/x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    afirmar(!$procesar($tmp . '/x.svg', 'logo.png')['ok'], 'svg');
});

prueba('Imagen grande se reduce a 2560 px y conserva proporción', function () use ($tmp, $procesar): void {
    afirmar(extension_loaded('gd'), 'GD');
    $img = imagecreatetruecolor(3200, 1600);
    imagefilledrectangle($img, 0, 0, 3199, 1599, imagecolorallocate($img, 20, 120, 200));
    imagejpeg($img, $tmp . '/panoramica.jpg', 70);
    $r = $procesar($tmp . '/panoramica.jpg', 'Panorámica.jpg');
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual('imagen', $r['tipo']);
    afirmar_igual(2560, $r['ancho']);
    afirmar_igual(1280, $r['alto']);
});

prueba('Nombre original: sin rutas ni caracteres peligrosos', function (): void {
    afirmar_igual('passwd', repositorio_nombre_original_limpio('../../etc/passwd'));
    afirmar_igual('evil.pdf', repositorio_nombre_original_limpio('C:\\temp\\evil.pdf'));
    afirmar_igual('a_b_.pdf', repositorio_nombre_original_limpio("a<b>\".pdf"));
    afirmar_igual('archivo', repositorio_nombre_original_limpio('...'));
    afirmar_igual('Reglamento Año.pdf', repositorio_nombre_original_limpio("Reglamento A\xF1o.pdf"), 'nombre en Latin-1');
    afirmar_igual('Rodada de Año Nuevo', repositorio_titulo_desde_nombre('Rodada_de-Año  Nuevo.pdf'));
    afirmar_igual('1.5 MB', repositorio_formato_tamano(1572864));
});

prueba('Normaliza $_FILES de un input multiple y descarta vacíos', function (): void {
    $lista = repositorio_normalizar_files([
        'name' => ['a.pdf', ''], 'type' => ['', ''], 'tmp_name' => ['/t/a', ''],
        'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], 'size' => [10, 0],
    ]);
    afirmar_igual(1, count($lista));
    afirmar_igual('a.pdf', $lista[0]['name']);
    afirmar_igual([], repositorio_normalizar_files('basura'));
});

prueba_bd('Registrar, listar, detectar duplicado, editar y eliminar (archivo físico incluido)', function () use ($tmp, $pdf, $procesar): void {
    $actor = crear_usuario_prueba('admin');
    file_put_contents($tmp . '/convocatoria.pdf', $pdf . '% unico ' . bin2hex(random_bytes(4)));
    $r = repositorio_registrar($procesar($tmp . '/convocatoria.pdf', 'Convocatoria.pdf'), 'Convocatoria.pdf', (int) $actor['id'], '', 'Para el sitio');
    afirmar($r['ok'], $r['error'] ?? '');
    $fila = repositorio_obtener($r['id']);
    afirmar_igual('Convocatoria', $fila['titulo']);
    afirmar_igual('Convocatoria.pdf', $fila['nombre_original']);
    afirmar(is_file(ARCHIVOS_DIR . '/' . $fila['nombre_archivo']));
    afirmar(str_ends_with(repositorio_url($fila), 'archivo.php?id=' . $r['id']));

    $dup = $procesar($tmp . '/convocatoria.pdf', 'Copia.pdf');
    $r2 = repositorio_registrar($dup, 'Copia.pdf', (int) $actor['id']);
    afirmar(!$r2['ok'] && $r2['duplicado'] === $r['id'], 'duplicado detectado');
    afirmar(!is_file(ARCHIVOS_DIR . '/' . $dup['nombre']), 'el duplicado no queda en disco');

    $lista = repositorio_listar(['q' => 'convoca', 'tipo' => 'documento']);
    afirmar(in_array($r['id'], array_map('intval', array_column($lista['filas'], 'id')), true), 'aparece en la búsqueda');
    afirmar_igual(0, repositorio_listar(['q' => 'convoca', 'tipo' => 'imagen'])['total']);
    afirmar_igual(0, repositorio_listar(['q' => '_'])['total'], 'comodín _ escapado');

    afirmar(repositorio_editar($r['id'], 'Convocatoria nacional', 'Nueva', (int) $actor['id']));
    afirmar_igual('Convocatoria nacional', repositorio_obtener($r['id'])['titulo']);

    afirmar(repositorio_eliminar($r['id'], (int) $actor['id']));
    afirmar_igual(null, repositorio_obtener($r['id']), 'filtra eliminado = 0');
    afirmar(!is_file(ARCHIVOS_DIR . '/' . $fila['nombre_archivo']), 'archivo físico borrado');
    afirmar(!repositorio_eliminar($r['id'], (int) $actor['id']), 'no se elimina dos veces');
});

prueba_bd('Permisos del repositorio: admin sube y elimina, soporte solo ve, roles del club nada', function (): void {
    $por = static fn (string $rol): array => datos_permisos_de_rol((int) datos_rol_por_clave($rol)['id']);
    foreach (['archivos.ver', 'archivos.subir', 'archivos.eliminar'] as $p) {
        afirmar(in_array($p, $por('superadmin'), true), "superadmin {$p}");
        afirmar(in_array($p, $por('admin'), true), "admin {$p}");
    }
    afirmar(in_array('archivos.ver', $por('soporte'), true), 'soporte ve');
    afirmar(!in_array('archivos.subir', $por('soporte'), true), 'soporte no sube');
    foreach (['admin_club', 'oficial_ruta', 'miembro', 'prospecto'] as $rol) {
        afirmar(!array_filter($por($rol), static fn ($p) => str_starts_with($p, 'archivos.')), $rol);
    }
    simular_sesion(crear_usuario_prueba('soporte', ['totp_activado_en' => date('Y-m-d H:i:s')]));
    afirmar_excepcion(AccesoDenegado::class, static fn () => Auth::requirePermiso('archivos.eliminar'));
});

prueba('El .htaccess de subidas fuerza descarga de documentos', function (): void {
    $h = (string) file_get_contents(ARCHIVOS_DIR . '/.htaccess');
    afirmar(str_contains($h, 'pdf|docx|xlsx|pptx|csv') && str_contains($h, 'attachment'));
    afirmar(str_contains($h, 'sandbox'));
});

foreach ($generados as $n) {
    archivo_borrar($n);
}
