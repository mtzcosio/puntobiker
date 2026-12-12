<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Términos y condiciones y Aviso de privacidad: formato seguro, versiones
// (cada publicación es nueva y el historial no cambia), aceptación al registrarse.

function legal_texto_prueba(string $extra = ''): string
{
    return "# Términos de prueba\n\nTexto de prueba con suficiente longitud para cumplir el mínimo de caracteres que pide el sistema. "
        . str_repeat('Lorem ipsum dolor sit amet. ', 6) . "\n\n## Apartado\n- uno\n- dos\n" . $extra;
}

prueba('Formato: títulos, listas, párrafos, negritas y enlaces https', function (): void {
    $html = legal_a_html("# Título\n## Sub\nLínea 1\nLínea 2\n\n- a\n- **b**\n\n1. uno\n2. dos\n\nVer https://puntobiker.com/contacto.php.");
    afirmar(str_contains($html, '<h2>Título</h2>'));
    afirmar(str_contains($html, '<h3>Sub</h3>'));
    afirmar(str_contains($html, '<p>Línea 1<br>Línea 2</p>'));
    afirmar(str_contains($html, "<ul>\n<li>a</li>\n<li><strong>b</strong></li>\n</ul>"));
    afirmar(str_contains($html, "<ol>\n<li>uno</li>\n<li>dos</li>\n</ol>"));
    afirmar(str_contains($html, '<a href="https://puntobiker.com/contacto.php" rel="nofollow noopener noreferrer" target="_blank">https://puntobiker.com/contacto.php</a>.'), 'el punto final no entra al enlace');
});

prueba('Formato: el HTML del texto se escapa siempre (no hay XSS posible)', function (): void {
    $html = legal_a_html("# <script>alert(1)</script>\n<img src=x onerror=alert(1)>\n- <b>x</b>\n**<i>y</i>**\njavascript:alert(1)\nhttps://x.mx/\"onmouseover=alert(1)");
    afirmar(!str_contains($html, '<script'), 'script');
    afirmar(!str_contains($html, '<img'), 'img');
    afirmar(!str_contains($html, '<b>') && !str_contains($html, '<i>'), 'etiquetas');
    afirmar(!str_contains($html, 'href="javascript'), 'javascript:');
    afirmar(!preg_match('/<a [^>]*onmouseover/', $html), 'atributo inyectado');
});

prueba_bd('Publicar: validaciones (marcador de plantilla, longitud, título) y versión 1', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $id = (int) $actor['id'];
    afirmar_igual(null, legal_vigente('terminos'));
    $r = legal_publicar('terminos', 'Términos', legal_plantilla('terminos'), '', $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'COMPLETAR'), 'la plantilla sin completar no se publica');
    afirmar(!legal_publicar('terminos', 'Términos', 'muy corto', '', $id)['ok'], 'corto');
    afirmar(!legal_publicar('terminos', 'X', legal_texto_prueba(), '', $id)['ok'], 'título corto');
    afirmar(!legal_publicar('cookies', 'Cookies', legal_texto_prueba(), '', $id)['ok'], 'tipo desconocido');
    afirmar(!legal_publicar('terminos', 'Términos', legal_texto_prueba("\x07"), '', $id)['ok'], 'caracteres de control');

    $r = legal_publicar('terminos', 'Términos y condiciones', legal_texto_prueba() . "\r\n\r\n\r\n", '', $id);
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar_igual(1, $r['version']);
    $v = legal_vigente('terminos');
    afirmar_igual(1, (int) $v['version']);
    afirmar(!str_contains((string) $v['contenido'], "\r"), 'saltos normalizados');
});

prueba_bd('Cada publicación crea una versión nueva; las anteriores no cambian', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $id = (int) $actor['id'];
    $v1 = legal_vigente('terminos');
    afirmar(!legal_publicar('terminos', 'Términos y condiciones', legal_texto_prueba(), 'Nada', $id)['ok'], 'idéntica a la vigente');
    $r = legal_publicar('terminos', 'Términos y condiciones', legal_texto_prueba('Nuevo apartado de pagos.'), '', $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'resumen'), 'resumen obligatorio desde la v2');
    $r = legal_publicar('terminos', 'Términos y condiciones', legal_texto_prueba('Nuevo apartado de pagos.'), 'Se agregaron pagos.', $id);
    afirmar($r['ok'] && $r['version'] === 2, $r['error'] ?? '');
    afirmar_igual(2, (int) legal_vigente('terminos')['version']);
    afirmar_igual($v1, legal_version('terminos', 1), 'la versión 1 quedó intacta en el historial');
    $historial = legal_historial('terminos');
    afirmar_igual([2, 1], array_map('intval', array_column($historial, 'version')));
    afirmar_igual('Se agregaron pagos.', $historial[0]['resumen_cambios']);
    afirmar_igual(null, legal_vigente('privacidad'), 'los tipos son independientes');
    $r = legal_publicar('privacidad', 'Aviso de privacidad', legal_texto_prueba(), '', $id);
    afirmar($r['ok'] && $r['version'] === 1, 'privacidad empieza en 1');
});

prueba_bd('Aceptación: se guarda la versión exacta; si se publica otra, el formulario viejo ya no vale', function (): void {
    $usuario = crear_usuario_prueba('prospecto');
    $idsVistos = legal_ids_vigentes();
    afirmar(legal_ids_siguen_vigentes($idsVistos));
    legal_registrar_aceptacion((int) $usuario['id']);
    legal_registrar_aceptacion((int) $usuario['id']);   // idempotente
    $st = db()->prepare('SELECT d.tipo, d.version FROM legales_aceptaciones a JOIN documentos_legales d ON d.id = a.documento_id WHERE a.usuario_id = ? ORDER BY d.tipo');   // ENUM: ordena por su posición (terminos, privacidad)
    $st->execute([(int) $usuario['id']]);
    afirmar_igual([['tipo' => 'terminos', 'version' => 2], ['tipo' => 'privacidad', 'version' => 1]], array_map(static fn ($f) => ['tipo' => $f['tipo'], 'version' => (int) $f['version']], $st->fetchAll()));
    afirmar_igual(1, (int) legal_historial('terminos')[0]['aceptaciones'], 'conteo por versión');

    $actor = crear_usuario_prueba('superadmin');
    afirmar(legal_publicar('privacidad', 'Aviso de privacidad', legal_texto_prueba('Cambio.'), 'Ajuste', (int) $actor['id'])['ok']);
    afirmar(!legal_ids_siguen_vigentes($idsVistos), 'el formulario abierto antes de publicar queda obsoleto');
});

prueba_bd('Permisos y pie: solo superadmin publica; el pie enlaza los documentos vigentes', function (): void {
    foreach (['superadmin' => true, 'admin' => false, 'soporte' => false, 'miembro' => false] as $rol => $tiene) {
        afirmar_igual($tiene, in_array('legales.publicar', datos_permisos_de_rol((int) datos_rol_por_clave($rol)['id']), true), $rol);
    }
    $pie = contacto_pie_html();
    afirmar(str_contains($pie, 'terminos.php') && str_contains($pie, 'privacidad.php'), 'enlaces en el pie');
    $codigo = (string) file_get_contents(RAIZ . '/auth/legales.php');
    afirmar(str_contains($codigo, "Auth::requirePermiso('legales.publicar')"));
    afirmar(!str_contains((string) file_get_contents(RAIZ . '/includes/legales.php'), 'UPDATE documentos_legales'), 'nunca se edita una versión');
    afirmar(!str_contains((string) file_get_contents(RAIZ . '/includes/legales.php'), 'DELETE FROM documentos_legales'), 'nunca se borra una versión');
});

prueba('Las plantillas iniciales traen los apartados clave y marcadores para completar', function (): void {
    $privacidad = legal_plantilla('privacidad');
    foreach (['LFPDPPP', 'sensibles', 'Finalidades', 'ARCO', 'Transferencias', LEGAL_MARCADOR] as $texto) {
        afirmar(str_contains($privacidad, $texto), "privacidad: {$texto}");
    }
    afirmar(str_contains(legal_plantilla('terminos'), LEGAL_MARCADOR));
});
