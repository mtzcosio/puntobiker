<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Ficha pública del motoclub: liga (slug), validación de campos, capítulos, galería, mesa directiva y directorio.

/** Datos de ficha válidos con cambios. */
function prueba_ficha_entrada(array $cambios = []): array
{
    return array_merge([
        'tipo' => 'MC', 'colores' => 'Negro y naranja', 'significado_escudo' => 'El lobo es lealtad.', 'historia' => "Nacimos en 2010.\nPrimera rodada a Álamos.",
        'fundadores' => 'Juan y Pedro', 'estilos_moto' => ['touring', 'custom'], 'enfoques' => ['familiar'], 'acepta_prospectos' => '1',
        'requisitos_ingreso' => 'Seis meses de prospect.', 'punto_reunion' => 'Gasolinera del bulevar', 'reunion_horario' => 'Sábados 8:00',
        'reunion_mapa' => 'https://maps.app.goo.gl/abc', 'reunion_visibilidad' => 'registrados', 'frecuencia_rodadas' => 'Cada fin de semana',
        'mostrar_mesa' => '1', 'facebook' => 'lobos', 'instagram' => '@lobos', 'tiktok' => '', 'correo_publico' => 'Club@Lobos.test',
        'whatsapp' => '662 123 4567', 'eventos' => "Aniversario\n\nBendición de cascos", 'alianzas' => 'Halcones MC',
        'videos' => "https://www.youtube.com/watch?v=x1\nhttps://vimeo.com/1",
    ], $cambios);
}

seccion('Ficha del motoclub');

prueba('Liga: base sin acentos, formato y palabras reservadas', function (): void {
    afirmar_igual('Lobos_de_Acero_MC', motoclub_slug_base('Lobos de Acero  MC.'));
    afirmar_igual('Aguilas_del_Nino', motoclub_slug_base('Águilas del Niño'));
    afirmar_igual('Motoclub', motoclub_slug_base('¡¿?!'));
    afirmar_igual('JAMC_BIKERS', motoclub_slug_valido('JAMC_BIKERS'));
    foreach (['ab', '_abc', 'a b c', 'abc.php', 'admin', 'ADMIN', 'login', 'directorio', 'club', str_repeat('a', 61), "a\nbc"] as $malo) {
        afirmar_igual(null, motoclub_slug_valido($malo), "rechaza «{$malo}»");
    }
    afirmar_igual(0, preg_match(MOTOCLUB_SLUG_PATRON, "abc\n"), 'el patrón no acepta salto de línea final');
    afirmar_igual(null, motoclub_por_slug("abc\n"));
});

prueba('Liga: toda carpeta y página de la raíz está reservada (no las tapa una ficha)', function (): void {
    foreach (glob(RAIZ . '/*') as $ruta) {
        $nombre = basename($ruta);
        $base = is_dir($ruta) ? $nombre : (str_ends_with($nombre, '.php') ? substr($nombre, 0, -4) : null);
        if ($base === null || preg_match(MOTOCLUB_SLUG_PATRON, $base) !== 1) {
            continue;
        }
        afirmar(motoclub_slug_reservado($base), "«{$base}» debe estar en MOTOCLUB_SLUG_RESERVADOS");
    }
    $htaccess = (string) file_get_contents(RAIZ . '/.htaccess');
    afirmar(str_contains($htaccess, 'club.php?c=$1') && str_contains($htaccess, '!-f') && str_contains($htaccess, '!-d'), 'regla de la liga en .htaccess');
});

prueba('Videos: solo https de los sitios permitidos, reconstruidos', function (): void {
    afirmar_igual('https://www.youtube.com/watch?v=abc', motoclub_normalizar_video(' https://www.youtube.com/watch?v=abc '));
    afirmar_igual('TikTok', motoclub_video_sitio('https://www.tiktok.com/@x/video/1'));
    foreach (['http://youtube.com/watch?v=1', 'https://evil.com/youtube.com', 'javascript:alert(1)', 'https://user@youtube.com/x',
        'https://youtube.com:8080/x', 'https://youtube.com/"onmouseover=x', 'https://youtube.com.evil.com/x'] as $malo) {
        afirmar_igual(null, motoclub_normalizar_video($malo), $malo);
    }
});

prueba('Validación de la ficha: normaliza redes, WhatsApp, listas y renglones', function (): void {
    [$d, $error] = motoclub_ficha_validar(prueba_ficha_entrada());
    afirmar_igual(null, $error);
    afirmar_igual('custom,touring', $d['estilos_moto'], 'orden del catálogo');
    afirmar_igual('https://www.instagram.com/lobos/', $d['instagram']);
    afirmar_igual('526621234567', $d['whatsapp']);
    afirmar_igual('club@lobos.test', $d['correo_publico']);
    afirmar_igual("Aniversario\nBendición de cascos", $d['eventos'], 'sin renglones vacíos');
    afirmar_igual(1, $d['acepta_prospectos']);
    [, $e] = motoclub_ficha_validar(prueba_ficha_entrada(['acepta_prospectos' => null, 'mostrar_mesa' => null]));
    afirmar_igual(null, $e, 'casillas sin marcar');

    $malos = [
        ['tipo' => 'XX'], ['estilos_moto' => ['touring', 'nave']], ['enfoques' => 'familiar'], ['reunion_visibilidad' => 'todos'],
        ['reunion_mapa' => 'https://evil.com/maps'], ['facebook' => 'https://evil.com/x'], ['correo_publico' => 'no-es-correo'],
        ['whatsapp' => '123'], ['videos' => 'https://evil.com/v'], ['historia' => str_repeat('a', 3001)], ['colores' => "a\nb"],
        ['videos' => implode("\n", array_fill(0, MOTOCLUB_VIDEOS_MAX + 1, 'https://vimeo.com/1'))],
    ];
    foreach ($malos as $cambio) {
        [$datos, $error] = motoclub_ficha_validar(prueba_ficha_entrada($cambio));
        afirmar($datos === null && is_string($error), 'rechaza ' . json_encode($cambio, JSON_UNESCAPED_UNICODE));
    }
});

prueba_bd('Migración 013: columnas y tablas documentadas, idempotente', function (): void {
    foreach (['motoclubs', 'motoclub_capitulos', 'motoclub_fotos'] as $tabla) {
        foreach (db()->query("SHOW FULL COLUMNS FROM {$tabla}")->fetchAll() as $c) {
            afirmar($c['Comment'] !== '', "comentario de {$tabla}.{$c['Field']}");
        }
    }
    $migracion = require RAIZ . '/database/migrate_013_ficha_motoclub.php';
    $migracion(db());
    $migracion(db());
    afirmar(in_array('uq_motoclubs_slug', array_column(db()->query('SHOW INDEX FROM motoclubs')->fetchAll(), 'Key_name'), true), 'índice único de la liga');
});

prueba('Redes: YouTube, X, Threads y sitio web normalizados a su URL canónica', function (): void {
    $buenos = [
        ['youtube', '@JamcBikers', 'https://www.youtube.com/@JamcBikers'],
        ['youtube', 'https://m.youtube.com/@JamcBikers/videos', 'https://www.youtube.com/@JamcBikers'],
        ['youtube', 'youtube.com/channel/UCabcdefghijklmnopqrstuv', 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv'],
        ['x', '@jamc_mx', 'https://x.com/jamc_mx'],
        ['x', 'https://twitter.com/jamc_mx', 'https://x.com/jamc_mx'],
        ['threads', 'https://www.threads.net/@jamc.bikers', 'https://www.threads.com/@jamc.bikers'],
        ['sitio_web', 'jamcbikers.com', 'https://jamcbikers.com'],
        ['sitio_web', 'https://club.mx/contacto?x=1#f', 'https://club.mx/contacto?x=1'],
        ['instagram', '@lobos', 'https://www.instagram.com/lobos/'],
    ];
    foreach ($buenos as [$red, $entrada, $esperado]) {
        afirmar_igual($esperado, motoclub_normalizar_red($red, $entrada), "{$red} {$entrada}");
    }
    $malos = [
        ['youtube', 'https://evil.com/@x'], ['youtube', 'https://youtube.com/watch?v=1'], ['x', 'usuario_demasiado_largo'],
        ['x', 'https://x.com/a/status/1'], ['threads', 'https://threads.com/sinarroba'], ['sitio_web', 'http://jamc.com'],
        ['sitio_web', 'javascript:alert(1)'], ['sitio_web', 'https://user@jamc.com'], ['sitio_web', 'https://jamc.com:8080'],
        ['sitio_web', 'https://jamc.com/a"b'], ['sitio_web', 'https://localhost'], ['otra', 'x'],
    ];
    foreach ($malos as [$red, $entrada]) {
        afirmar_igual(null, motoclub_normalizar_red($red, $entrada), "rechaza {$red} {$entrada}");
    }
    foreach (array_keys(MOTOCLUB_REDES) as $red) {
        afirmar(in_array($red, MOTOCLUB_FICHA_CAMPOS, true), "{$red} se guarda con la ficha");
        afirmar(isset(ICONO_ALIAS[$red]), "{$red} usa un icono genérico (sin logotipo)");
        afirmar(icono($red) === icono(ICONO_ALIAS[$red]) && icono($red) !== icono('info'), "icono genérico de {$red}");
    }
    foreach (MOTOCLUB_REDES_OTRAS as $dominio => [, $icono]) {
        afirmar(icono($icono) !== icono('info'), "icono de {$dominio}");
    }
    [$d, $e] = motoclub_ficha_validar(prueba_ficha_entrada(['x' => '@lobos', 'sitio_web' => 'lobos.mx']));
    afirmar_igual(null, $e);
    afirmar_igual('https://x.com/lobos', $d['x']);
    [, $e] = motoclub_ficha_validar(prueba_ficha_entrada(['threads' => 'https://evil.com/@x']));
    afirmar(is_string($e) && str_contains($e, 'Threads'), 'el error nombra la red');
    afirmar_igual('@lobos', motoclub_red_etiqueta('x', 'https://x.com/lobos'));
    afirmar_igual('@lobos', motoclub_red_etiqueta('tiktok', 'https://www.tiktok.com/@lobos'));
    afirmar_igual('lobos.mx/club', motoclub_red_etiqueta('sitio_web', 'https://www.lobos.mx/club/'));
    afirmar_igual('Facebook', motoclub_red_etiqueta('facebook', 'https://www.facebook.com/profile.php?id=123'));
});

prueba('Otras redes: ligas https una por renglón, reconocidas por dominio', function (): void {
    afirmar_igual(['Telegram', 'avion'], motoclub_red_por_dominio('https://t.me/club'));
    afirmar_igual(['Spotify', 'nota'], motoclub_red_por_dominio('https://open.spotify.com/playlist/x'), 'subdominio');
    afirmar_igual(['Strava', 'ruta'], motoclub_red_por_dominio('https://www.strava.com/clubs/1'));
    afirmar_igual(['miclub.org.mx', 'enlace'], motoclub_red_por_dominio('https://miclub.org.mx'), 'desconocida');
    afirmar_igual(['t.me.evil.com', 'enlace'], motoclub_red_por_dominio('https://t.me.evil.com'), 'no se confunde por prefijo');

    [$d, $e] = motoclub_ficha_validar(prueba_ficha_entrada(['otras_redes' => "t.me/club\n\nhttps://www.twitch.tv/club\nt.me/club"]));
    afirmar_igual(null, $e);
    afirmar_igual("https://t.me/club\nhttps://www.twitch.tv/club", $d['otras_redes'], 'normaliza, sin vacíos ni repetidos');
    foreach (['javascript:alert(1)', 'http://t.me/club', 'https://user@t.me/x', implode("\n", array_fill(0, MOTOCLUB_OTRAS_REDES_MAX + 1, 'https://t.me/a'))] as $malo) {
        [$datos, $error] = motoclub_ficha_validar(prueba_ficha_entrada(['otras_redes' => $malo]));
        afirmar($datos === null && is_string($error), 'rechaza ' . json_encode($malo));
    }

    $club = ['instagram' => 'https://www.instagram.com/club/', 'otras_redes' => "https://t.me/club\njavascript:alert(1)"];
    foreach (array_keys(MOTOCLUB_REDES) as $red) {
        $club[$red] ??= '';
    }
    $redes = motoclub_redes_ficha($club);
    afirmar_igual(2, count($redes), 'una liga guardada inválida no se muestra');
    afirmar_igual(['Instagram', 'camara'], [$redes[0]['nombre'], $redes[0]['icono']]);
    afirmar_igual(['Telegram', 'avion', 't.me/club'], [$redes[1]['nombre'], $redes[1]['icono'], $redes[1]['etiqueta']]);
});

prueba_bd('Migración 016: otras_redes documentada, idempotente', function (): void {
    $migracion = require RAIZ . '/database/migrate_016_otras_redes_motoclub.php';
    $migracion(db());
    $migracion(db());
    $c = array_column(db()->query('SHOW FULL COLUMNS FROM motoclubs')->fetchAll(), null, 'Field')['otras_redes'] ?? null;
    afirmar($c !== null && strtolower((string) $c['Type']) === 'text' && $c['Comment'] !== '', 'columna otras_redes TEXT con comentario');
});

prueba_bd('Migración 015: redes nuevas y textos largos en TEXT, idempotente', function (): void {
    $migracion = require RAIZ . '/database/migrate_015_redes_motoclub.php';
    $migracion(db());
    $migracion(db());
    $columnas = array_column(db()->query('SHOW FULL COLUMNS FROM motoclubs')->fetchAll(), null, 'Field');
    foreach (['youtube', 'x', 'threads', 'sitio_web'] as $c) {
        afirmar(isset($columnas[$c]) && $columnas[$c]['Comment'] !== '', "columna {$c} documentada");
    }
    foreach (['historia', 'eventos', 'videos'] as $c) {
        afirmar_igual('text', strtolower((string) $columnas[$c]['Type']), "{$c} es TEXT");
    }
});

prueba_bd('Alianzas: se enlaza la ficha de un club activo con el mismo nombre', function (): void {
    [$club] = prueba_club_activo();
    [$otro] = prueba_club_activo();
    $nombre = mb_strtoupper((string) $otro['nombre']);
    $r = motoclub_alianzas_enlazadas([$nombre, (string) $club['nombre'], 'Club inexistente XYZ'], (int) $club['id']);
    afirmar_igual(url(rawurlencode((string) $otro['slug'])), $r[0]['url'], 'sin distinguir mayúsculas');
    afirmar_igual('', $r[1]['url'], 'no se enlaza a sí mismo');
    afirmar_igual('', $r[2]['url']);
    db()->prepare("UPDATE motoclubs SET estatus = 'suspendido' WHERE id = ?")->execute([$otro['id']]);
    afirmar_igual('', motoclub_alianzas_enlazadas([$nombre], (int) $club['id'])[0]['url'], 'suspendido sin enlace');
});

prueba_bd('La liga se reserva al solicitar, no se repite y se libera al rechazar', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $a = crear_usuario_prueba('prospecto');
    $b = crear_usuario_prueba('prospecto');
    $nombre = 'Ruta Libre ' . bin2hex(random_bytes(2));
    $ra = motoclub_solicitar($a, prueba_club_datos(['nombre' => $nombre]));
    $clubA = motoclub_obtener($ra['id']);
    afirmar_igual(motoclub_slug_base($nombre), $clubA['slug']);
    afirmar_igual($ra['id'], (int) motoclub_por_slug(strtolower($clubA['slug']))['id'], 'sin distinguir mayúsculas');

    // Otro nombre con la misma base («Ruta-Libre» → Ruta_Libre_…) recibe sufijo.
    $rb = motoclub_solicitar($b, prueba_club_datos(['nombre' => str_replace(' ', '-', $nombre)]));
    afirmar_igual($clubA['slug'] . '_2', motoclub_obtener($rb['id'])['slug']);

    afirmar_igual(null, motoclub_rechazar($ra['id'], $super, 'Datos incompletos'));
    afirmar_igual(null, motoclub_obtener($ra['id'])['slug'], 'la rechazada pierde la liga');
    afirmar_igual(null, motoclub_por_slug($clubA['slug']));
});

prueba_bd('Cambiar la liga: valida, no choca con otra y queda en la auditoría', function (): void {
    [$club, $presidente] = prueba_club_activo();
    [$otro] = prueba_club_activo();
    simular_sesion($presidente);
    afirmar(motoclub_cambiar_slug((int) $club['id'], $presidente, 'admin') !== null, 'reservada');
    afirmar(motoclub_cambiar_slug((int) $club['id'], $presidente, 'a b') !== null, 'formato');
    afirmar(motoclub_cambiar_slug((int) $club['id'], $presidente, strtoupper((string) $otro['slug'])) !== null, 'ocupada por otro club');
    $nueva = 'Mi_Club_' . bin2hex(random_bytes(2));
    afirmar_igual(null, motoclub_cambiar_slug((int) $club['id'], $presidente, $nueva));
    afirmar_igual($nueva, motoclub_obtener((int) $club['id'])['slug']);
    afirmar_igual(1, (int) db()->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'motoclub_liga_cambiada' AND entidad_id = " . (int) $club['id'])->fetchColumn());
    afirmar(str_ends_with(motoclub_ficha_url(motoclub_obtener((int) $club['id'])), '/' . $nueva), 'URL de la ficha');
});

prueba_bd('Guardar la ficha: solo club.editar con club activo; el nombre no cambia', function (): void {
    [$club, $presidente] = prueba_club_activo();
    afirmar_igual(null, motoclub_ficha_puede_editar($club));
    afirmar(motoclub_ficha_puede_editar(['estatus' => 'suspendido'] + $club) !== null, 'suspendido');
    afirmar(motoclub_ficha_puede_editar(null) !== null, 'sin club');

    [$general] = motoclub_validar(['nombre' => 'Intento de cambio', 'ciudad' => 'Navojoa', 'estado' => 'Sonora', 'lema' => 'Nuevo lema'], false);
    [$ficha] = motoclub_ficha_validar(prueba_ficha_entrada());
    afirmar_igual(null, motoclub_ficha_guardar($club, $presidente, $general, $ficha));
    $despues = motoclub_obtener((int) $club['id']);
    afirmar_igual($club['nombre'], $despues['nombre'], 'el nombre no se toca');
    afirmar_igual('Navojoa', $despues['ciudad']);
    afirmar_igual('custom,touring', $despues['estilos_moto']);
    afirmar_igual(1, (int) db()->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'motoclub_ficha_editada' AND entidad_id = " . (int) $club['id'])->fetchColumn());

    $miembro = crear_usuario_prueba('miembro');
    simular_sesion($miembro);
    afirmar(motoclub_ficha_puede_editar($club) !== null, 'un miembro no edita la ficha');
});

prueba_bd('Capítulos y fotos: alcance al propio club (IDOR)', function (): void {
    [$club, $presidente] = prueba_club_activo();
    [$otro, $otroPresidente] = prueba_club_activo();
    simular_sesion($presidente);
    afirmar(motoclub_capitulo_agregar($club, $presidente, ['capitulo_nombre' => 'X', 'capitulo_ciudad' => 'Y', 'capitulo_estado' => 'Sonora']) !== null, 'nombre muy corto');
    afirmar(motoclub_capitulo_agregar($club, $presidente, ['capitulo_nombre' => 'Capítulo Sur', 'capitulo_ciudad' => 'Navojoa', 'capitulo_estado' => 'Marte']) !== null, 'estado fuera de lista');
    afirmar_igual(null, motoclub_capitulo_agregar($otro, $otroPresidente, ['capitulo_nombre' => 'Capítulo Norte', 'capitulo_ciudad' => 'Nogales', 'capitulo_estado' => 'Sonora']));
    $capOtro = (int) motoclub_capitulos((int) $otro['id'])[0]['id'];
    afirmar(motoclub_capitulo_eliminar($club, $presidente, $capOtro) !== null, 'no borra el capítulo de otro club');
    afirmar_igual(1, count(motoclub_capitulos((int) $otro['id'])));
    afirmar_igual(null, motoclub_capitulo_eliminar($otro, $otroPresidente, $capOtro));
    afirmar_igual([], motoclub_capitulos((int) $otro['id']));

    // Foto del otro club (la subida real exige is_uploaded_file; aquí solo el registro).
    $archivo = bin2hex(random_bytes(16)) . '.png';
    db()->prepare('INSERT INTO motoclub_fotos (motoclub_id, archivo, titulo) VALUES (?, ?, ?)')->execute([$otro['id'], $archivo, 'Rodada']);
    $fotoId = (int) db()->lastInsertId();
    afirmar(motoclub_foto_eliminar($club, $presidente, $fotoId) !== null, 'no borra la foto de otro club');
    afirmar_igual(0, (int) db()->query("SELECT eliminado FROM motoclub_fotos WHERE id = {$fotoId}")->fetchColumn());
    afirmar_igual(null, motoclub_foto_eliminar($otro, $otroPresidente, $fotoId));
    afirmar_igual(1, (int) db()->query("SELECT eliminado FROM motoclub_fotos WHERE id = {$fotoId}")->fetchColumn());

    $r = motoclub_fotos_subir($club, $presidente, [], '');
    afirmar_igual(0, $r['subidas']);
    afirmar($r['errores'] !== [], 'sin archivos');
});

prueba_bd('Vista pública: mesa directiva sin correos, reunión según visibilidad, directorio solo activos', function (): void {
    [$club, $presidente] = prueba_club_activo();
    simular_sesion($presidente);
    [$datos] = integrante_validar(['nombre' => 'Pedro Secreto', 'apodo' => '', 'cargo' => 'Tesorero']);
    integrante_crear($club, $presidente, $datos);
    [$datos] = integrante_validar(['nombre' => 'Sin Cargo', 'apodo' => '', 'cargo' => '']);
    integrante_crear($club, $presidente, $datos);
    $mesa = motoclub_mesa_directiva((int) $club['id']);
    afirmar_igual('Presidente', $mesa[0]['cargo'], 'el presidente primero');
    afirmar_igual(['Presidente', 'Tesorero'], array_column($mesa, 'cargo'), 'solo con cargo');
    afirmar_igual(['nombre', 'cargo'], array_keys($mesa[0]), 'sin correo ni otros datos');

    afirmar(motoclub_reunion_visible(['reunion_visibilidad' => 'publica'], null));
    afirmar(!motoclub_reunion_visible(['reunion_visibilidad' => 'registrados'], null));
    afirmar(motoclub_reunion_visible(['reunion_visibilidad' => 'registrados'], $presidente));
    afirmar(!motoclub_reunion_visible(['reunion_visibilidad' => 'oculta'], $presidente));

    $super = crear_usuario_prueba('superadmin');
    $enRevision = motoclub_solicitar(crear_usuario_prueba('prospecto'), prueba_club_datos());
    $slugs = array_column(motoclub_directorio([], 1, 500)['filas'], 'slug');
    afirmar(in_array($club['slug'], $slugs, true), 'activo en el directorio');
    afirmar(!in_array(motoclub_obtener($enRevision['id'])['slug'], $slugs, true), 'en revisión no aparece');
    simular_sesion($super);
    motoclub_cambiar_estatus((int) $club['id'], $super, 'suspendido', 'Prueba de suspensión');
    afirmar(!in_array($club['slug'], array_column(motoclub_directorio([], 1, 500)['filas'], 'slug'), true), 'suspendido no aparece');
    afirmar_igual(0, motoclub_directorio(['q' => '%%%'], 1, 500)['total'], 'el comodín % se busca literal');
});

prueba('Mapa: los 32 estados con contorno, niveles y leyenda', function (): void {
    $mapa = require RAIZ . '/includes/datos/mexico_estados.php';
    afirmar_igual([], array_values(array_diff(MOTOCLUB_ESTADOS, array_keys($mapa['estados']))), 'todos los estados tienen contorno');
    afirmar_igual(32, count($mapa['estados']));
    foreach ($mapa['estados'] as $estado => $d) {
        afirmar(preg_match('/^M[0-9. LMZ-]+$/', $d) === 1, "path de {$estado} solo con comandos y números");
    }
    afirmar_igual(0, motoclub_mapa_nivel(0, 5));
    afirmar_igual(1, motoclub_mapa_nivel(1, 8));
    afirmar_igual(4, motoclub_mapa_nivel(8, 8));
    afirmar_igual([4 => '1'], motoclub_mapa_leyenda(1));
    afirmar_igual([1 => '1', 2 => '2', 3 => '3', 4 => '4'], motoclub_mapa_leyenda(4));
    afirmar_igual([1 => '1–2', 2 => '3–5', 3 => '6–7', 4 => '8–10'], motoclub_mapa_leyenda(10));

    $svg = motoclub_mapa_svg(['Jalisco' => 2, 'Sonora' => 1], 'Jalisco', static fn (string $e): string => 'directorio.php?estado=' . rawurlencode($e) . '&x="');
    afirmar_igual(32, substr_count($svg, '<a href='), 'un enlace por estado');
    afirmar(str_contains($svg, 'aria-label="Jalisco: 2 motoclubs" aria-current="true"'), 'estado elegido');
    afirmar(str_contains($svg, 'mapa-nivel-4 seleccionado'), 'nivel máximo y resaltado');
    afirmar(str_contains($svg, 'Sonora: 1 motoclub"'), 'singular');
    afirmar(!str_contains($svg, '&x="'), 'URL escapada');
});

prueba_bd('Directorio: filtros de estilo (incluye «todas») y prospectos; conteo por estado ignora el estado elegido', function (): void {
    [$a, $pa] = prueba_club_activo();
    [$b, $pb] = prueba_club_activo();
    [$fa] = motoclub_ficha_validar(prueba_ficha_entrada(['estilos_moto' => ['touring'], 'acepta_prospectos' => '1']));
    [$fb] = motoclub_ficha_validar(prueba_ficha_entrada(['estilos_moto' => ['todas'], 'acepta_prospectos' => null]));
    [$ga] = motoclub_validar(['nombre' => $a['nombre'], 'ciudad' => 'Hermosillo', 'estado' => 'Sonora'], false);
    [$gb] = motoclub_validar(['nombre' => $b['nombre'], 'ciudad' => 'Mérida', 'estado' => 'Yucatán'], false);
    motoclub_ficha_guardar($a, $pa, $ga, $fa);
    motoclub_ficha_guardar($b, $pb, $gb, $fb);
    $ids = static fn (array $f): array => array_map('intval', array_column(motoclub_directorio($f, 1, 500)['filas'], 'id'));

    afirmar(in_array((int) $a['id'], $ids(['estilo' => 'touring']), true) && in_array((int) $b['id'], $ids(['estilo' => 'touring']), true), 'touring y «todas»');
    afirmar(!in_array((int) $a['id'], $ids(['estilo' => 'deportiva']), true), 'otro estilo no');
    afirmar(in_array((int) $b['id'], $ids(['estilo' => 'deportiva']), true), '«todas» admite cualquiera');
    afirmar(!in_array((int) $b['id'], $ids(['prospectos' => '1']), true), 'cupo cerrado fuera');
    afirmar(!in_array((int) $b['id'], $ids(['estilo' => 'nave']), true) || in_array((int) $b['id'], $ids([]), true), 'estilo inválido se ignora');

    $conteo = motoclub_directorio_por_estado(['estado' => 'Sonora']);
    afirmar(($conteo['Sonora'] ?? 0) >= 1 && ($conteo['Yucatán'] ?? 0) >= 1, 'el mapa muestra todo el país aunque haya estado elegido');
    afirmar_igual(array_sum(motoclub_directorio_por_estado([])), motoclub_directorio([], 1, 500)['total'], 'suma por estado = total');
});

prueba('País: lista ISO con México primero; ubicación de lista en México y libre fuera', function (): void {
    $paises = motoclub_paises();
    afirmar_igual('MX', array_key_first($paises));
    afirmar(count($paises) > 200, 'países del mapa');
    afirmar_igual('España', motoclub_pais_nombre('ES'));
    afirmar_igual(['ES', 'Cataluña', null], motoclub_ubicacion_validar('ES', 'Jalisco', ' Cataluña '));
    afirmar_igual(['MX', 'Jalisco', null], motoclub_ubicacion_validar(null, 'Jalisco', 'Texas'), 'sin país = México');
    afirmar(motoclub_ubicacion_validar('MX', 'Cataluña', '')[2] !== null, 'en México el estado es de la lista');
    afirmar(motoclub_ubicacion_validar('XX', 'Jalisco', '')[2] !== null, 'país fuera de la lista');
    afirmar(motoclub_ubicacion_validar('US', '', 'T')[2] !== null, 'mínimo 2 caracteres');
    afirmar_igual('Nuevo México', motoclub_ubicacion_validar('US', '', "Nuevo\n  México")[1], 'espacios normalizados');
    afirmar_igual('Houston, Texas, Estados Unidos', motoclub_sede(['ciudad' => 'Houston', 'estado' => 'Texas', 'pais' => 'US']));
    afirmar_igual('León, Guanajuato', motoclub_sede(['ciudad' => 'León', 'estado' => 'Guanajuato', 'pais' => 'MX']));
    [$d] = motoclub_validar(['nombre' => 'Club Ibérico', 'ciudad' => 'Madrid', 'pais' => 'ES', 'estado_otro' => 'Madrid'], false);
    afirmar_igual('ES', $d['pais']);

    $mundo = require RAIZ . '/includes/datos/mundo_paises.php';
    afirmar(!isset($mundo['paises']['AQ']), 'sin la Antártida');
    $svg = motoclub_mapa_mundo_svg(['MX' => 3, 'AD' => 1], 'MX', static fn (string $iso): string => 'directorio.php?pais=' . $iso);
    afirmar(str_contains($svg, 'aria-label="México: 3 motoclubs" aria-current="true"'));
    afirmar(str_contains($svg, '<circle') && str_contains($svg, 'Andorra: 1 motoclub'), 'país diminuto con clubes lleva punto');
    afirmar_igual(1, substr_count($svg, '<circle'), 'sin puntos para países diminutos sin clubes');
});

prueba_bd('Directorio por país: capítulo y sede en el extranjero; el mapa de estados solo cuenta México', function (): void {
    [$club, $presidente] = prueba_club_activo();
    [$general] = motoclub_validar(['nombre' => $club['nombre'], 'ciudad' => 'Barcelona', 'pais' => 'ES', 'estado_otro' => 'Cataluña'], false);
    [$ficha] = motoclub_ficha_validar(prueba_ficha_entrada());
    afirmar_igual(null, motoclub_ficha_guardar($club, $presidente, $general, $ficha));
    afirmar_igual('ES', motoclub_obtener((int) $club['id'])['pais']);
    afirmar_igual(null, motoclub_capitulo_agregar($club, $presidente, ['capitulo_nombre' => 'Capítulo Texas', 'capitulo_ciudad' => 'Houston', 'capitulo_pais' => 'US', 'capitulo_estado_otro' => 'Texas']));
    afirmar_igual('US', motoclub_capitulos((int) $club['id'])[0]['pais']);

    afirmar(motoclub_directorio_por_pais([])['ES'] >= 1, 'España en el mapa mundial');
    afirmar(!isset(motoclub_directorio_por_estado([])['Cataluña']), 'el mapa de México no cuenta estados extranjeros');
    $ids = array_map('intval', array_column(motoclub_directorio(['pais' => 'ES'], 1, 500)['filas'], 'id'));
    afirmar(in_array((int) $club['id'], $ids, true), 'filtro por país');
    $ids = array_map('intval', array_column(motoclub_directorio(['estado' => 'Sonora'], 1, 500)['filas'], 'id'));
    afirmar(!in_array((int) $club['id'], $ids, true), 'filtro de estado = México');
    afirmar_igual(array_sum(motoclub_directorio_por_pais([])), motoclub_directorio([], 1, 500)['total'], 'suma por país = total');
});
