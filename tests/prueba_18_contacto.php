<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Información de contacto: teléfonos, WhatsApp, redes sociales y mapa
// (listas blancas y URLs reconstruidas), guardado y salida escapada.

prueba('Teléfono: formatos válidos y rechazados; enlace tel:', function (): void {
    afirmar_igual('55 1234 5678', contacto_normalizar_telefono('55 1234 5678'));
    afirmar_igual('(55) 1234-5678 ext. 10', contacto_normalizar_telefono('(55) 1234-5678 ext. 10'));
    afirmar_igual('+1 415 555 0100', contacto_normalizar_telefono('+1 415 555 0100'));
    afirmar_igual(null, contacto_normalizar_telefono('12345'), 'muy corto');
    afirmar_igual(null, contacto_normalizar_telefono('55 1234 abcd'), 'letras');
    afirmar_igual(null, contacto_normalizar_telefono('<script>'), 'html');
    afirmar_igual('tel:+525512345678', contacto_enlace_telefono('55 1234 5678 ext. 10'));
    afirmar_igual('tel:+14155550100', contacto_enlace_telefono('+1 415 555 0100'));
});

prueba('WhatsApp: 10 dígitos = México, formato 521 antiguo, internacional y rechazos', function (): void {
    afirmar_igual('525512345678', contacto_normalizar_whatsapp('55 1234 5678'));
    afirmar_igual('525512345678', contacto_normalizar_whatsapp('+52 1 55 1234 5678'));
    afirmar_igual('525512345678', contacto_normalizar_whatsapp('+52 55 1234 5678'));
    afirmar_igual('14155550100', contacto_normalizar_whatsapp('+1 (415) 555-0100'));
    afirmar_igual(null, contacto_normalizar_whatsapp('555-1234'), 'corto');
    afirmar_igual(null, contacto_normalizar_whatsapp('wa.me/5512345678'), 'texto extra');
    afirmar_igual('+52 55 1234 5678', contacto_formato_whatsapp('525512345678'));
    afirmar_igual('https://wa.me/525512345678?text=Hola%20%C2%BFprecios%3F', contacto_enlace_whatsapp('525512345678', 'Hola ¿precios?'));
});

prueba('Redes: @usuario, usuario o enlace se reconstruyen con el dominio oficial', function (): void {
    afirmar_igual('https://www.instagram.com/puntobiker/', contacto_normalizar_red('instagram', '@puntobiker'));
    afirmar_igual('https://www.instagram.com/punto.biker_mx/', contacto_normalizar_red('instagram', 'https://instagram.com/punto.biker_mx?igsh=abc'));
    afirmar_igual('https://www.facebook.com/puntobikermx', contacto_normalizar_red('facebook', 'http://m.facebook.com/puntobikermx/'));
    afirmar_igual('https://www.facebook.com/profile.php?id=1000123', contacto_normalizar_red('facebook', 'https://www.facebook.com/profile.php?id=1000123&ref=x'));
    afirmar_igual('https://www.facebook.com/groups/motoclubs.cdmx', contacto_normalizar_red('facebook', 'facebook.com/groups/motoclubs.cdmx'));
    afirmar_igual('https://www.tiktok.com/@punto.biker', contacto_normalizar_red('tiktok', 'https://www.tiktok.com/@punto.biker?lang=es'));
    afirmar_igual('https://www.tiktok.com/@punto.biker', contacto_normalizar_red('tiktok', '@punto.biker'));
});

prueba('Redes: se rechazan esquemas peligrosos, dominios parecidos y credenciales en la URL', function (): void {
    foreach ([
        ['instagram', 'javascript:alert(1)'],
        ['instagram', 'https://instagram.com.evil.mx/puntobiker'],
        ['instagram', 'https://evil.mx/instagram.com/puntobiker'],
        ['instagram', 'https://instagram.com@evil.mx/x'],
        ['instagram', 'https://instagram.com:8080/x'],
        ['instagram', 'https://instagram.com/'],
        ['instagram', 'pu"nto<b>'],
        ['facebook', 'https://www.facebook.com/profile.php?id=abc'],
        ['facebook', 'https://facebook.com/a/b/c/d'],
        ['tiktok', 'https://www.tiktok.com/puntobiker'],
        ['tiktok', 'data:text/html,hola'],
        ['youtube', '@canal'],
    ] as [$red, $valor]) {
        afirmar_igual(null, contacto_normalizar_red($red, $valor), "{$red}: {$valor}");
    }
});

prueba('Mapa: solo Google Maps u OpenStreetMap por https', function (): void {
    afirmar_igual('https://maps.app.goo.gl/AbC123', contacto_normalizar_mapa('https://maps.app.goo.gl/AbC123'));
    afirmar(contacto_normalizar_mapa('https://www.google.com/maps/place/Z%C3%B3calo') !== null, 'google.com/maps');
    afirmar_igual(null, contacto_normalizar_mapa('https://www.google.com/search?q=x'), 'google sin /maps');
    afirmar_igual(null, contacto_normalizar_mapa('http://maps.app.goo.gl/AbC'), 'sin https');
    afirmar_igual(null, contacto_normalizar_mapa('https://maps.app.goo.gl.evil.mx/x'), 'dominio parecido');
    afirmar_igual(null, contacto_normalizar_mapa('javascript:alert(1)'));
});

prueba('contacto_validar: todo vacío es válido; un campo malo detiene el guardado', function (): void {
    $r = contacto_validar([]);
    afirmar($r['ok']);
    afirmar_igual(CONTACTO_CLAVES, array_keys($r['valores']), 'devuelve exactamente las claves de contacto');
    $r = contacto_validar(['correo' => 'no-es-correo']);
    afirmar(!$r['ok'] && str_contains($r['error'], 'Correo'));
    $r = contacto_validar(['tiktok' => 'javascript:alert(1)']);
    afirmar(!$r['ok'] && str_contains($r['error'], 'TikTok'));
    $r = contacto_validar(['horario' => "Lunes a viernes\r\n9 a 18"]);
    afirmar_igual("Lunes a viernes\n9 a 18", $r['valores']['contacto.horario'], 'saltos normalizados');
    afirmar(!contacto_validar(['whatsapp_mensaje' => "a\nb"])['ok'], 'mensaje en una línea');
});

prueba_bd('Migración 006: claves sembradas y portal.correo_contacto retirado', function (): void {
    $claves = db()->query("SELECT clave FROM configuracion WHERE clave LIKE 'contacto.%' OR clave = 'portal.correo_contacto'")->fetchAll(PDO::FETCH_COLUMN);
    sort($claves);
    $esperadas = CONTACTO_CLAVES;
    sort($esperadas);
    afirmar_igual($esperadas, $claves);
});

prueba_bd('Guardar y mostrar: el pie y la página escapan todo y solo usan URLs válidas', function (): void {
    $r = contacto_validar([
        'correo' => 'atencion@puntobiker.com', 'telefono' => '55 1234 5678', 'whatsapp' => '5512345678',
        'whatsapp_mensaje' => 'Hola <b>', 'horario' => 'L-V <9 a 18>', 'domicilio' => "Av. Siempre Viva 742\nCDMX",
        'instagram' => '@puntobiker', 'facebook' => 'facebook.com/puntobikermx', 'tiktok' => '@punto.biker',
    ]);
    afirmar($r['ok'], $r['error'] ?? '');
    foreach ($r['valores'] as $clave => $valor) {
        configuracion_guardar($clave, $valor);
    }
    $pie = contacto_pie_html();
    afirmar(str_contains($pie, 'mailto:atencion@puntobiker.com'));
    afirmar(str_contains($pie, 'tel:+525512345678'));
    afirmar(str_contains($pie, 'https://wa.me/525512345678?text=Hola%20%3Cb%3E'), 'mensaje codificado en la URL');
    afirmar(str_contains($pie, 'https://www.instagram.com/puntobiker/'));
    afirmar(str_contains($pie, 'rel="noopener noreferrer"'));
    afirmar(!str_contains($pie, '<b>'), 'sin HTML del usuario');

    // Un valor alterado directamente en la BD no llega al HTML.
    configuracion_guardar('contacto.facebook', 'javascript:alert(1)');
    afirmar(!str_contains(contacto_pie_html(), 'javascript:'), 'se revalida al mostrar');
    afirmar(!isset(contacto_redes()['facebook']));

    foreach (CONTACTO_CLAVES as $clave) {
        configuracion_guardar($clave, '');
    }
    afirmar_igual('', contacto_pie_html(), 'sin datos no hay pie');
});
