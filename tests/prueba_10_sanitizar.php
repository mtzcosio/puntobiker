<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Sanitizador HTML con cargas XSS conocidas.

$cargas = [
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    '<svg onload=alert(1)>',
    '<svg><script>alert(1)</script></svg>',
    '<a href="javascript:alert(1)">x</a>',
    '<a href="JaVaScRiPt:alert(1)">x</a>',
    '<a href="java&#x09;script:alert(1)">x</a>',
    '<a href="&#106;&#97;&#118;&#97;&#115;&#99;&#114;&#105;&#112;&#116;&#58;alert(1)">x</a>',
    '<a href=" javascript:alert(1)">x</a>',
    '<a href="vbscript:msgbox(1)">x</a>',
    '<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>',
    '<a href="//evil.example/x">x</a>',
    '<iframe src="https://evil.example"></iframe>',
    '<body onload=alert(1)>',
    '<div style="background:url(javascript:alert(1))">x</div>',
    '<p onclick="alert(1)" onmouseover="alert(1)">x</p>',
    '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>',
    '<form action="https://evil.example"><input name=x></form>',
    '<object data="x.swf"></object><embed src="x.swf">',
    '<meta http-equiv="refresh" content="0;url=javascript:alert(1)">',
    '<style>body{background:red}</style>',
    '<!--<script>alert(1)</script>-->',
    '<p>hola<script>alert(1)</script></p>',
    '"><script>alert(1)</script>',
    '<a href="https://ok.example" onclick="alert(1)">x</a>',
    '<base href="https://evil.example/">',
    '<details open ontoggle=alert(1)>',
    '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
];

prueba('Ninguna carga XSS sobrevive', function () use ($cargas): void {
    foreach ($cargas as $c) {
        $s = strtolower(sanitizar_html($c));
        foreach (['<script', 'onerror', 'onload', 'onclick', 'onmouseover', 'ontoggle', 'javascript:', 'vbscript:', 'data:', '<iframe', '<svg', '<style', 'style=', '<object', '<embed', '<form', '<meta', '<base', '<img', '//evil'] as $prohibido) {
            afirmar(!str_contains($s, $prohibido), "'{$prohibido}' sobrevivió en: {$c} → {$s}");
        }
    }
});

prueba('Conserva el formato permitido', function (): void {
    $s = sanitizar_html('<p>Hola <strong>Juan</strong> <em>x</em></p><ul><li>uno</li></ul>');
    afirmar_igual('<p>Hola <strong>Juan</strong> <em>x</em></p><ul><li>uno</li></ul>', $s);
});

prueba('Enlaces seguros y variables {{enlace}} se conservan', function (): void {
    $s = sanitizar_html('<a href="https://puntobiker.com/x?a=1&b=2" title="t">ir</a> <a href="{{enlace}}">v</a> <a href="mailto:a@b.mx">m</a>');
    afirmar(str_contains($s, 'href="https://puntobiker.com/x?a=1&amp;b=2"'), $s);
    afirmar(str_contains($s, 'href="%7B%7Benlace%7D%7D"') || str_contains($s, 'href="{{enlace}}"'), $s);
    afirmar(str_contains($s, 'rel="noopener noreferrer"'));
    afirmar(str_contains($s, 'mailto:a@b.mx'));
});

prueba('Etiquetas desconocidas se quitan pero el texto se conserva', function (): void {
    afirmar_igual('<p>texto</p>', sanitizar_html('<p><blink>texto</blink></p>'));
    afirmar_igual('', sanitizar_html('   '));
});

prueba('Acentos y emojis se conservan (UTF-8)', function (): void {
    afirmar_igual('<p>Rodada a Cuernavaca: ñandú 🏍</p>', sanitizar_html('<p>Rodada a Cuernavaca: ñandú 🏍</p>'));
});

prueba('Plantillas: las variables se escapan al renderizar', function (): void {
    $html = correo_renderizar('<p>Hola {{nombre}}</p>', ['nombre' => '<img src=x onerror=alert(1)>'], true);
    afirmar(!str_contains($html, '<img'), $html);
    afirmar_igual('Hola <b>', correo_renderizar('Hola {{nombre}}', ['nombre' => '<b>'], false), 'texto plano sin escapar');
});

prueba('Plantillas: el {{enlace}} dentro de href llega al correo (cruda o ya sanitizada al guardar)', function (): void {
    $plantilla = '<p><a href="{{enlace}}">Restablecer contraseña</a></p>';
    $enlace = 'https://puntobiker.com/restablecer.php?token=abc123&x=1';
    $esperado = 'href="https://puntobiker.com/restablecer.php?token=abc123&amp;x=1"';
    afirmar(str_contains(correo_cuerpo_html($plantilla, ['enlace' => $enlace]), $esperado), 'plantilla cruda');
    // Al guardar desde el admin se sanitiza y DOM codifica las llaves: %7B%7Benlace%7D%7D.
    $guardada = sanitizar_html($plantilla);
    afirmar(str_contains($guardada, '%7B%7Benlace%7D%7D'), 'premisa: DOM codifica las llaves en href');
    afirmar(str_contains(correo_cuerpo_html($guardada, ['enlace' => $enlace]), $esperado), 'plantilla guardada');
    // El valor sustituido también pasa la validación de href.
    $malo = correo_cuerpo_html($plantilla, ['enlace' => 'javascript:alert(1)']);
    afirmar(!str_contains($malo, 'javascript'), $malo);
    // Las plantillas sembradas de verificación y recuperación traen el enlace.
    if (function_exists('datos_plantilla')) {
        foreach (['verificacion', 'recuperacion'] as $clave) {
            try {
                $fila = datos_plantilla($clave);
            } catch (Throwable) {
                continue; // sin BD en esta corrida
            }
            if ($fila !== null) {
                afirmar(str_contains(correo_cuerpo_html((string) $fila['cuerpo_html'], ['enlace' => $enlace]), $esperado), "plantilla $clave");
            }
        }
    }
});
