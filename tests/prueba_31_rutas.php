<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Mapa de la ruta de los retos: coordenadas en texto, paradas, lectura segura de GPX,
// simplificación del trazo, liga de Google Maps, bloque HTML escapado y CSP de Leaflet.
// Usa prueba_reto_entrada() (prueba 30).

/** GPX de prueba: línea recta hacia el norte con $n puntos y dos waypoints. */
function prueba_gpx(int $n = 3, string $extra = ''): string
{
    $puntos = '';
    for ($i = 0; $i < $n; $i++) {
        $puntos .= sprintf('<trkpt lat="%.6f" lon="%.6f"><ele>2200</ele></trkpt>', 19.0 + $i / max(1, $n - 1), -98.5 + ($i % 2) * 0.00001);
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . $extra
        . '<gpx version="1.1" creator="prueba" xmlns="http://www.topografix.com/GPX/1/1">'
        . '<wpt lat="19.25" lon="-98.5"><name>Mirador &lt;b&gt;del Paso&lt;/b&gt;</name></wpt>'
        . '<wpt lat="19.5" lon="-98.5"><name>Gasolinera</name></wpt>'
        . '<trk><name>Volcanes</name><trkseg>' . $puntos . '</trkseg></trk></gpx>';
}

prueba('Rutas: coordenadas dentro del texto y paradas', function (): void {
    $p = reto_punto_parsear('Mirador del Paso de Cortés (19.0843, -98.6427)');
    afirmar_igual('Mirador del Paso de Cortés', $p['nombre']);
    afirmar_igual(19.0843, $p['lat']);
    afirmar_igual(-98.6427, $p['lng']);
    $solo = reto_punto_parsear('19.43260,-99.13320');
    afirmar_igual('', $solo['nombre']);
    afirmar_igual('19.43260, -99.13320', reto_punto_nombre($solo));
    // Números de una dirección no son coordenadas (pide al menos 3 decimales) y fuera de rango tampoco.
    afirmar_igual(null, reto_punto_parsear('Calle 5, 23')['lat']);
    afirmar_igual(null, reto_punto_parsear('Km 12.5, 30.25')['lat']);
    afirmar_igual(null, reto_punto_parsear('Punto (95.0000, 10.0000)')['lat']);
    afirmar_igual("A\nB (19.1000, -98.2000)", reto_paradas_validar("  A \r\n\r\nB (19.1000, -98.2000)\n"));
    afirmar_igual('', reto_paradas_validar(''));
    afirmar_igual(null, reto_paradas_validar(implode("\n", array_fill(0, RETO_PARADAS_MAX + 1, 'Parada'))));
    afirmar_igual(null, reto_paradas_validar(str_repeat('x', 161)));
});

prueba('Rutas: GPX válido, waypoints, distancia y rechazo de XML peligroso', function (): void {
    $r = reto_gpx_leer(prueba_gpx(3));
    afirmar($r['ok'], (string) ($r['error'] ?? ''));
    afirmar_igual(3, count($r['trazo']));
    afirmar_igual([19.0, -98.5], $r['trazo'][0]);
    afirmar(abs($r['km'] - 111.2) < 1, 'un grado de latitud ≈ 111 km: ' . $r['km']);
    afirmar_igual(2, count($r['paradas']));
    afirmar_igual('Mirador <b>del Paso</b> (19.25000, -98.50000)', $r['paradas'][0]);
    afirmar_igual('Mirador <b>del Paso</b>', reto_punto_parsear($r['paradas'][0])['nombre']);
    // Ruta (rte) en lugar de trazo (trk) y prefijo de espacio de nombres.
    $rte = '<g:gpx xmlns:g="http://www.topografix.com/GPX/1/1"><g:rte><g:rtept lat="19" lon="-99"/><g:rtept lat="19.1" lon="-99.1"/></g:rte></g:gpx>';
    afirmar(reto_gpx_leer($rte)['ok'], 'rte con prefijo');
    $xxe = prueba_gpx(3, '<!DOCTYPE gpx [<!ENTITY x SYSTEM "file:///etc/passwd">]>');
    afirmar(!reto_gpx_leer($xxe)['ok'], 'rechaza DOCTYPE/entidades (XXE)');
    afirmar(!reto_gpx_leer('<kml><Document/></kml>')['ok'], 'rechaza lo que no es GPX');
    afirmar(!reto_gpx_leer('no es xml')['ok'], 'rechaza basura');
    afirmar(!reto_gpx_leer(prueba_gpx(1))['ok'], 'pide al menos dos puntos');
    afirmar(!reto_gpx_leer('<gpx><trk><trkseg><trkpt lat="200" lon="0"/><trkpt lat="abc" lon="0"/></trkseg></trk></gpx>')['ok'], 'descarta coordenadas inválidas');
    afirmar_igual(null, reto_gpx_desde_subida(['error' => UPLOAD_ERR_NO_FILE]));
    afirmar(!reto_gpx_desde_subida(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => 10])['ok'], 'solo archivos subidos por HTTP');
});

prueba('Rutas: el trazo se simplifica sin perder extremos ni forma', function (): void {
    $puntos = [];
    for ($i = 0; $i < 6000; $i++) {
        $puntos[] = [19 + $i * 0.0001, -98.5 + sin($i / 300) * 0.05];
    }
    $s = reto_ruta_simplificar($puntos);
    afirmar(count($s) <= RETO_RUTA_MAX_PUNTOS && count($s) > 20, 'puntos: ' . count($s));
    afirmar_igual([19.0, -98.5], $s[0]);
    afirmar_igual([round($puntos[5999][0], 5), round($puntos[5999][1], 5)], $s[count($s) - 1]);
    afirmar(abs(reto_distancia_km($s) - reto_distancia_km($puntos)) / reto_distancia_km($puntos) < 0.02, 'la distancia casi no cambia');
    afirmar_igual([[1.0, 2.0], [3.0, 4.0]], reto_ruta_simplificar([[1.0, 2.0], [3.0, 4.0]]));
});

prueba('Rutas: liga de Google Maps y bloque HTML escapado', function (): void {
    $base = ['punto_partida' => '', 'punto_llegada' => '', 'paradas' => null, 'ruta_trazo' => null, 'distancia_km' => null, 'mapa_url' => ''];
    afirmar_igual(null, reto_google_maps_url($base));
    afirmar_igual('', reto_ruta_html($base));
    afirmar_igual(null, reto_ruta_datos_mapa($base));

    $soloLlegada = reto_google_maps_url(['punto_llegada' => 'Atlixco, Puebla'] + $base);
    afirmar_igual('https://www.google.com/maps/dir/?api=1&destination=Atlixco%2C%20Puebla&travelmode=driving', $soloLlegada);

    $reto = ['punto_partida' => 'Cholula (19.0633, -98.3064)', 'punto_llegada' => 'Atlixco',
        'paradas' => "Mirador <script>x</script> (19.0500, -98.3500)\nGasolinera Huejotzingo", 'distancia_km' => 42] + $base;
    $url = reto_google_maps_url($reto);
    afirmar(str_starts_with($url, 'https://www.google.com/maps/dir/?api=1&origin=19.063300%2C-98.306400&destination=Atlixco'), $url);
    afirmar(str_contains($url, '&waypoints=19.050000%2C-98.350000%7CGasolinera%20Huejotzingo&travelmode=driving'), $url);

    $html = reto_ruta_html($reto);
    afirmar(!str_contains($html, '<script>'), 'nombres escapados');
    afirmar(str_contains($html, 'Mirador &lt;script&gt;x&lt;/script&gt;'), 'parada visible escapada');
    afirmar(str_contains($html, 'Navegar en Google Maps') && str_contains($html, 'rel="noopener noreferrer nofollow"'), 'botón de Google Maps');
    afirmar(preg_match('/data-ruta-mapa="([^"]*)"/', $html, $m) === 1 && !str_contains($m[1], '<'), 'datos del mapa sin < crudo');
    $mapa = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    afirmar_igual(['partida', 'parada'], array_column($mapa['puntos'], 't'), 'solo puntos con coordenadas (Atlixco y la gasolinera no)');
    afirmar(!str_contains($html, 'style='), 'sin estilos en línea (CSP)');

    // Con trazo: partida y llegada sin coordenadas toman los extremos; sin paradas, tres puntos del trazo guían a Google.
    $trazo = [];
    for ($i = 0; $i < 9; $i++) {
        $trazo[] = [19 + $i / 10, -98.0];
    }
    $conTrazo = ['ruta_trazo' => json_encode($trazo), 'punto_partida' => 'Plaza'] + $base;
    $url = reto_google_maps_url($conTrazo);
    afirmar(str_contains($url, 'origin=19.000000%2C-98.000000&destination=19.800000%2C-98.000000&waypoints=19.200000%2C-98.000000%7C19.400000%2C-98.000000%7C19.600000%2C-98.000000'), $url);
    afirmar_igual(9, count(reto_ruta_datos_mapa($conTrazo)['trazo']));
    afirmar_igual([], reto_trazo(['ruta_trazo' => '{"x":1}']), 'trazo dañado = sin trazo');
});

prueba('Rutas: guardar con GPX llena paradas y distancia; quitar borra el trazo', function (): void {
    $gpx = reto_gpx_leer(prueba_gpx(3));
    [$d, $error] = reto_validar(prueba_reto_entrada(['distancia_km' => '', 'paradas' => '']), $gpx);
    afirmar($error === null, (string) $error);
    afirmar_igual(111, $d['distancia_km']);
    afirmar_igual(3, count(json_decode($d['ruta_trazo'], true)));
    afirmar_igual(2, count(explode("\n", $d['paradas'])));
    // Lo capturado manda sobre el GPX.
    [$d] = reto_validar(prueba_reto_entrada(['distancia_km' => '150', 'paradas' => 'Mía']), $gpx);
    afirmar_igual(150, $d['distancia_km']);
    afirmar_igual('Mía', $d['paradas']);
    // Sin GPX nuevo el trazo no se toca; con la casilla se borra.
    [$d] = reto_validar(prueba_reto_entrada());
    afirmar(!array_key_exists('ruta_trazo', $d), 'sin GPX no se envía ruta_trazo');
    afirmar_igual(null, $d['paradas']);
    [$d] = reto_validar(prueba_reto_entrada(['quitar_trazo' => '1']));
    afirmar(array_key_exists('ruta_trazo', $d) && $d['ruta_trazo'] === null, 'quitar trazo');
    [, $error] = reto_validar(prueba_reto_entrada(), ['ok' => false, 'error' => 'GPX malo']);
    afirmar_igual('GPX malo', $error);
});

prueba('Rutas: Leaflet y las teselas están permitidos en la CSP con integridad', function (): void {
    afirmar(str_starts_with(LEAFLET_CDN['src'], LAYOUT_CDN_SCRIPTS[0] . '/'), 'script desde un CDN permitido');
    afirmar(str_starts_with(LEAFLET_CSS['href'], LAYOUT_CDN_ESTILOS[0] . '/'), 'estilos desde un CDN permitido');
    afirmar(str_starts_with(LEAFLET_CDN['integrity'], 'sha384-') && str_starts_with(LEAFLET_CSS['integrity'], 'sha384-'), 'SRI');
    afirmar(str_contains((string) file_get_contents(__DIR__ . '/../assets/js/app.js'), LAYOUT_MAPA_TESELAS . '/{z}/{x}/{y}.png'), 'app.js usa las teselas permitidas');
});

prueba_bd('Rutas: el trazo se guarda y la auditoría solo anota cuántos puntos', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$d, $error] = reto_validar(prueba_reto_entrada(), reto_gpx_leer(prueba_gpx(50)));
    afirmar($error === null, (string) $error);
    $r = reto_guardar($super, 0, $d);
    $reto = reto_obtener($r['id']);
    afirmar_igual(50, count(reto_trazo($reto)));
    afirmar(reto_ruta_tiene_mapa($reto), 'tiene mapa');
    $st = db()->prepare("SELECT datos_despues FROM auditoria WHERE accion = 'reto_creado' AND entidad_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([(string) $r['id']]);
    $despues = json_decode((string) $st->fetchColumn(), true);
    afirmar_igual('50 puntos', $despues['ruta_trazo']);
    // Editar sin GPX conserva el trazo; con la casilla lo quita.
    [$d] = reto_validar(prueba_reto_entrada(['titulo' => 'Otro título']));
    reto_guardar($super, $r['id'], $d);
    afirmar_igual(50, count(reto_trazo(reto_obtener($r['id']))));
    [$d] = reto_validar(prueba_reto_entrada(['quitar_trazo' => '1']));
    reto_guardar($super, $r['id'], $d);
    afirmar_igual([], reto_trazo(reto_obtener($r['id'])));
});
