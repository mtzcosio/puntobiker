<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Rediseño (plantilla oscura con acento): contraste automático, recursos solo locales
// (la CSP no admite CDNs de estilos ni fuentes) y portada configurable desde el repositorio.

prueba('Texto sobre el color primario: se elige el de mayor contraste (WCAG)', function (): void {
    afirmar_igual('#111215', tema_texto_sobre('#ff5500'), 'naranja de la plantilla: texto oscuro (6.5:1 vs 3.2:1)');
    afirmar_igual('#ffffff', tema_texto_sobre('#323ee7'), 'azul: texto blanco');
    afirmar_igual('#111215', tema_texto_sobre('#facc15'), 'amarillo: texto oscuro');
    afirmar_igual('#ffffff', tema_texto_sobre('#000000'));
    $l = tema_luminancia('#ffffff');
    afirmar(abs($l - 1.0) < 0.0001, 'luminancia del blanco = 1');
});

prueba_bd('tema_css(): variables validadas; un color manipulado cae al predeterminado', function (): void {
    $antes = configuracion_valor('tema.color_primario');
    try {
        configuracion_guardar('tema.color_primario', '#ff5500');
        afirmar(str_contains(tema_css(), '--primario:#ff5500;') && str_contains(tema_css(), '--sobre-primario:#111215;'));
        configuracion_guardar('tema.color_primario', 'red;}body{display:none');
        afirmar(str_contains(tema_css(), '--primario:' . TEMA_PRIMARIO_DEFECTO . ';'), 'valor inválido → predeterminado');
        afirmar(!str_contains(tema_css(), 'display:none'), 'sin inyección de CSS');
    } finally {
        configuracion_guardar('tema.color_primario', $antes);
    }
});

prueba('Recursos locales: el CSS no carga nada externo y las fuentes existen con su licencia', function (): void {
    $css = (string) file_get_contents(RAIZ . '/assets/css/app.css');
    afirmar(!preg_match('#url\(\s*["\']?(https?:)?//#i', $css), 'sin url() externas');
    afirmar(!preg_match('/@import/i', $css), 'sin @import');
    preg_match_all('#url\("\.\./fonts/([^"]+)"\)#', $css, $m);
    afirmar(count($m[1]) === 4, 'cuatro archivos de fuente');
    foreach ($m[1] as $fuente) {
        $ruta = RAIZ . '/assets/fonts/' . $fuente;
        afirmar(is_file($ruta) && str_starts_with((string) file_get_contents($ruta, false, null, 0, 4), 'wOF2'), "fuente woff2: $fuente");
    }
    afirmar(is_file(RAIZ . '/assets/fonts/OFL-Montserrat.txt') && is_file(RAIZ . '/assets/fonts/OFL-Nunito.txt'), 'licencias OFL');
});

prueba('Páginas: sin CDNs de estilos o iconos y sin scripts en línea nuevos', function (): void {
    foreach (['index.php', 'app/index.php', 'includes/layout.php'] as $archivo) {
        $codigo = (string) file_get_contents(RAIZ . '/' . $archivo);
        // cdnjs sigue permitido solo para el QR del 2FA (con SRI); lo que traía la plantilla no.
        afirmar(!preg_match('#fonts\.googleapis|fonts\.gstatic|font-awesome|unsplash#i', $codigo), "$archivo sin recursos externos");
        afirmar(!preg_match('/\sonclick=/i', $codigo), "$archivo sin manejadores en línea");
    }
});

prueba_bd('Portada: id vacío, inválido o de documento usa la ilustración; una imagen vigente se usa', function (): void {
    $antes = configuracion_valor('portal.portada');
    try {
        configuracion_guardar('portal.portada', '');
        afirmar_igual(null, repositorio_portada());
        configuracion_guardar('portal.portada', '999999');
        afirmar_igual(null, repositorio_portada(), 'inexistente');
        configuracion_guardar('portal.portada', 'abc');
        afirmar_igual(null, repositorio_portada(), 'no numérico');

        db()->prepare("INSERT INTO archivos (titulo, descripcion, tipo, nombre_archivo, nombre_original, mime, extension, tamano, ancho, alto, sha256)
                       VALUES ('Doc', '', 'documento', ?, 'doc.pdf', 'application/pdf', 'pdf', 10, NULL, NULL, ?)")
            ->execute([str_repeat('d', 32) . '.pdf', str_repeat('d', 64)]);
        $doc = (int) db()->lastInsertId();
        db()->prepare("INSERT INTO archivos (titulo, descripcion, tipo, nombre_archivo, nombre_original, mime, extension, tamano, ancho, alto, sha256)
                       VALUES ('Foto', '', 'imagen', ?, 'foto.jpg', 'image/jpeg', 'jpg', 10, 1200, 900, ?)")
            ->execute([str_repeat('e', 32) . '.jpg', str_repeat('e', 64)]);
        $img = (int) db()->lastInsertId();

        configuracion_guardar('portal.portada', (string) $doc);
        afirmar_igual(null, repositorio_portada(), 'un documento no es portada');
        configuracion_guardar('portal.portada', (string) $img);
        afirmar_igual($img, (int) (repositorio_portada()['id'] ?? 0), 'imagen vigente');
        db()->prepare('UPDATE archivos SET eliminado = 1 WHERE id = ?')->execute([$img]);
        afirmar_igual(null, repositorio_portada(), 'eliminada → ilustración');
        db()->prepare('DELETE FROM archivos WHERE id IN (?, ?)')->execute([$doc, $img]);
    } finally {
        configuracion_guardar('portal.portada', $antes);
    }
});

prueba('Endpoint de identidad: la portada se valida contra el repositorio', function (): void {
    $codigo = (string) file_get_contents(RAIZ . '/auth/configuracion.php');
    afirmar(str_contains($codigo, "validar_entero(\$_POST['portal_portada'] ?? '0', 0)"), 'entero >= 0');
    afirmar(str_contains($codigo, "\$f['tipo'] === 'imagen'"), 'solo imágenes');
});
