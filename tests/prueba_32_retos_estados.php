<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Clasificación de los eventos y retos por estado: estados que recorre (a mano o detectados
// del trazo con los contornos del mapa), textos, filtro de las listas y conteo por estado.
// Usa prueba_reto_entrada() (prueba 30) y prueba_gpx() (prueba 31).

prueba('Retos por estado: el punto cae en su estado y el trazo da los estados en orden', function (): void {
    $ciudades = [
        'Ciudad de México' => [19.4326, -99.1332], 'Sinaloa' => [23.2420, -106.4280], 'Nuevo León' => [25.6779, -100.2836],
        'Oaxaca' => [17.0607, -96.7253], 'Quintana Roo' => [21.1619, -86.8515], 'Baja California' => [32.5149, -117.0382],
        'Yucatán' => [20.9674, -89.5926], 'Jalisco' => [20.6767, -103.3475], 'Chihuahua' => [28.6353, -106.0889],
    ];
    foreach ($ciudades as $estado => [$lat, $lng]) {
        afirmar_igual($estado, reto_estado_de_punto($lat, $lng), "{$lat}, {$lng}");
    }
    afirmar_igual(null, reto_estado_de_punto(0.0, 0.0), 'fuera de México');
    afirmar_igual(null, reto_estado_de_punto(34.05, -118.24), 'Los Ángeles no es de México');
    // De Guadalajara a la Ciudad de México, en línea recta: pasa por varios estados en orden.
    $trazo = [];
    for ($i = 0; $i <= 200; $i++) {
        $trazo[] = [20.6767 + (19.4326 - 20.6767) * $i / 200, -103.3475 + (-99.1332 + 103.3475) * $i / 200];
    }
    $estados = reto_estados_de_trazo($trazo);
    afirmar_igual('Jalisco', $estados[0]);
    afirmar_igual('Ciudad de México', end($estados));
    afirmar(in_array('Michoacán', $estados, true) && in_array('Estado de México', $estados, true), implode(', ', $estados));
    afirmar_igual([], reto_estados_de_trazo([[34.05, -118.24], [34.06, -118.25]]));
});

prueba('Retos por estado: validación, textos y filtro', function (): void {
    afirmar_igual('', reto_estados_validar(null, 'Puebla'));
    afirmar_igual('Tlaxcala|Veracruz', reto_estados_validar(['Tlaxcala', 'Puebla', 'Veracruz', 'Tlaxcala'], 'Puebla'), 'sin el principal ni repetidos, en orden');
    afirmar_igual(null, reto_estados_validar(['Texas'], ''));
    afirmar_igual(null, reto_estados_validar('Puebla', ''));
    afirmar_igual(null, reto_estados_validar([['Puebla']], ''));

    $r = ['lugar' => 'Valles Centrales', 'estado' => 'Sinaloa', 'estados_extra' => 'Durango|Coahuila|Nuevo León|Tamaulipas'];
    afirmar_igual(['Sinaloa', 'Durango', 'Coahuila', 'Nuevo León', 'Tamaulipas'], reto_estados($r));
    afirmar_igual('Sinaloa, Durango, Coahuila, Nuevo León y Tamaulipas', reto_estados_texto($r));
    afirmar_igual('Sinaloa, Durango, Coahuila y 2 estados más', reto_estados_texto($r, 3));
    afirmar_igual('Sinaloa, Durango, Coahuila, Nuevo León y 1 estado más', reto_estados_texto($r, 4));
    afirmar_igual('Valles Centrales · Sinaloa, Durango, Coahuila, Nuevo León y Tamaulipas', reto_ubicacion_texto($r));
    $libre = ['lugar' => '', 'estado' => '', 'estados_extra' => ''];
    afirmar_igual(RETO_SIN_ESTADO_ETIQUETA, reto_estados_texto($libre));
    afirmar_igual('', reto_ubicacion_texto($libre));
    afirmar_igual('Puebla', reto_estados_texto(['estado' => '', 'estados_extra' => 'Puebla']));

    afirmar_igual('Puebla', reto_filtro_estado('Puebla'));
    afirmar_igual(RETO_SIN_ESTADO, reto_filtro_estado(RETO_SIN_ESTADO));
    foreach (['Texas', "Puebla' OR 1=1", ['Puebla'], null, ''] as $malo) {
        afirmar_igual('', reto_filtro_estado($malo), 'rechaza ' . json_encode($malo));
    }
    [$sql, $valores] = reto_condicion_estado('Nuevo León');
    afirmar(!str_contains($sql, 'Nuevo') && $valores === ['Nuevo León', '%|Nuevo León|%'], 'filtro con parámetros');

    $html = reto_estados_chips_html(['Puebla' => 2, RETO_SIN_ESTADO => 1, 'Oaxaca' => 1], 'Puebla', static fn (string $e): string => '/r?estado=' . $e, 3);
    afirmar(strpos($html, 'Oaxaca (1)') < strpos($html, 'Puebla (2)') && strpos($html, 'Puebla (2)') < strpos($html, RETO_SIN_ESTADO_ETIQUETA), 'orden: estados y al final sin estado');
    afirmar(str_contains($html, 'Todos (3)') && str_contains($html, 'class="activo" href="/r?estado=Puebla" aria-current="true"'), 'chip activo');
});

prueba('Retos por estado: al subir un GPX se detectan los estados si no se eligieron', function (): void {
    $gpx = reto_gpx_leer(prueba_gpx(60)); // de 19.0 a 20.0 de latitud en -98.5: Puebla, Tlaxcala, Hidalgo...
    [$d] = reto_validar(prueba_reto_entrada(['estado' => '']), $gpx);
    $detectados = reto_estados_de_trazo($gpx['trazo']);
    afirmar($detectados !== [], 'el GPX de prueba cruza estados');
    afirmar_igual($detectados[0], $d['estado'], 'el primero es el principal');
    afirmar_igual(implode('|', array_slice($detectados, 1)), $d['estados_extra']);
    // Lo elegido a mano manda.
    [$d] = reto_validar(prueba_reto_entrada(['estado' => 'Puebla', 'estados_extra' => ['Veracruz']]), $gpx);
    afirmar_igual('Puebla', $d['estado']);
    afirmar_igual('Veracruz', $d['estados_extra']);
    [, $error] = reto_validar(prueba_reto_entrada(['estados_extra' => ['Texas']]));
    afirmar($error !== null, 'estado fuera de la lista');
});

prueba_bd('Retos por estado: las listas filtran por el principal o por los que recorre', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $marca = bin2hex(random_bytes(3));
    $crear = static function (array $cambios) use ($super, $marca): int {
        [$d, $error] = reto_validar(prueba_reto_entrada(['titulo' => 'Reto ' . $marca . ' ' . ($cambios['titulo'] ?? '')] + $cambios));
        if ($error !== null) {
            throw new FalloPrueba($error);
        }
        $id = reto_guardar($super, 0, $d)['id'];
        reto_cambiar_estatus($super, $id, 'publicado');
        return $id;
    };
    $costa = $crear(['titulo' => 'costa', 'estado' => 'Sinaloa', 'estados_extra' => ['Durango', 'Tamaulipas']]);
    $puebla = $crear(['titulo' => 'puebla', 'estado' => 'Puebla']);
    $libre = $crear(['titulo' => 'libre', 'estado' => '']);
    $ids = static fn (string $estado): array => array_values(array_intersect([$costa, $puebla, $libre], array_map('intval', array_column(reto_listar_publicos('vigentes', 200, $estado), 'id'))));
    afirmar_igual([$costa], $ids('Durango'), 'Durango: solo la que lo recorre');
    afirmar_igual([$costa], $ids('Sinaloa'));
    afirmar_igual([$puebla], $ids('Puebla'));
    afirmar_igual([$libre], $ids(RETO_SIN_ESTADO));
    afirmar_igual([$costa, $puebla, $libre], $ids(''));
    afirmar_igual([], $ids('Yucatán'));
    $admin = array_map('intval', array_column(reto_listar_admin('publicado', 'Tamaulipas'), 'id'));
    afirmar(in_array($costa, $admin, true) && !in_array($puebla, $admin, true), 'filtro de la administración');
    // Un reto cuenta en cada estado que recorre; el borrador no cuenta.
    $antes = reto_conteo_por_estado();
    [$d] = reto_validar(prueba_reto_entrada(['titulo' => 'Borrador ' . $marca, 'estado' => 'Durango']));
    reto_guardar($super, 0, $d);
    afirmar_igual($antes, reto_conteo_por_estado(), 'los borradores no cuentan');
    afirmar(($antes['Durango'] ?? 0) >= 1 && ($antes['Tamaulipas'] ?? 0) >= 1 && ($antes[RETO_SIN_ESTADO] ?? 0) >= 1, json_encode($antes));
});
