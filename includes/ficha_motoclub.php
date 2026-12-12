<?php
declare(strict_types=1);

/*
 * Ficha pública del motoclub: liga propia (puntobiker.com/SLUG), identidad,
 * estilo de rodada, logística, mesa directiva, contacto y comunidad (capítulos,
 * galería de fotos, videos, eventos y alianzas).
 *
 * La captura el Administrador de Club (permiso club.editar) en app/ficha.php,
 * siempre sobre el club de SU sesión. La ficha solo se publica con el club activo.
 * Todo lo que se captura aquí es PÚBLICO salvo el punto de reunión, cuya
 * visibilidad decide el club (pública, solo usuarios con sesión u oculta).
 */

const MOTOCLUB_TIPOS = [
    'MC' => 'Motoclub (MC)',
    'RC' => 'Riding Club (RC)',
    'MG' => 'Motogrupo (MG)',
    'independiente' => 'Agrupación independiente',
];

const MOTOCLUB_ESTILOS = [
    'custom' => 'Custom / Cruiser',
    'touring' => 'Touring',
    'deportiva' => 'Deportivas',
    'doble_proposito' => 'Doble propósito / Adventure',
    'chopper' => 'Chopper / Bobber',
    'clasica' => 'Clásicas / Café racer',
    'scooter' => 'Scooter / Urbanas',
    'todas' => 'Todas las marcas y estilos',
];

const MOTOCLUB_ENFOQUES = [
    'social' => 'Social',
    'familiar' => 'Familiar',
    'altruista' => 'Altruista / causas sociales',
    'turismo' => 'Turismo y viajes',
    'hermandad' => 'Hermandad tradicional',
    'deportivo' => 'Deportivo / pista',
];

const MOTOCLUB_REUNION_VISIBILIDAD = [
    'publica' => 'Pública: la ve cualquier visitante',
    'registrados' => 'Semiprivada: solo usuarios con sesión en el portal',
    'oculta' => 'Oculta: no se muestra en la ficha',
];

/** Rutas de primer nivel que una liga no puede tomar (carpetas y páginas del portal). */
const MOTOCLUB_SLUG_RESERVADOS = [
    'admin', 'app', 'auth', 'assets', 'database', 'includes', 'storage', 'tests', 'webhooks', 'portal_motoclubs_ui_ejemplo',
    'config', 'index', 'login', 'logout', 'registro', 'recuperar', 'restablecer', 'verificar', '2fa', 'error', 'contacto', 'terminos',
    'privacidad', 'archivo', 'favicon', 'unirse', 'club', 'clubs', 'directorio', 'motoclubs', 'puntobiker', 'api', 'www', 'soporte',
    'emergencia', 'sos', 'ice', 'eventos', 'evento', 'retos', 'reto', 'insignias', 'parches',
];

const MOTOCLUB_SLUG_PATRON = '/^[A-Za-z0-9][A-Za-z0-9_-]{2,59}$/D';

const MOTOCLUB_FOTOS_MAX = 24;                  // por club
const MOTOCLUB_FOTOS_POR_ENVIO = 8;
const MOTOCLUB_FOTO_MAX_BYTES = 10 * 1024 * 1024;
const MOTOCLUB_FOTO_LADO = 1600;                // px del lado mayor tras recodificar
const MOTOCLUB_FOTO_MAX_ENTRADA = 8000;         // px por lado de la imagen original (fotos de celular)
const MOTOCLUB_CAPITULOS_MAX = 50;
const MOTOCLUB_VIDEOS_MAX = 12;

/** Sitios de video admitidos: host => nombre para mostrar. */
const MOTOCLUB_VIDEOS_SITIOS = [
    'youtube.com' => 'YouTube', 'www.youtube.com' => 'YouTube', 'm.youtube.com' => 'YouTube', 'youtu.be' => 'YouTube',
    'facebook.com' => 'Facebook', 'www.facebook.com' => 'Facebook', 'm.facebook.com' => 'Facebook', 'fb.watch' => 'Facebook',
    'instagram.com' => 'Instagram', 'www.instagram.com' => 'Instagram',
    'tiktok.com' => 'TikTok', 'www.tiktok.com' => 'TikTok', 'vm.tiktok.com' => 'TikTok',
    'vimeo.com' => 'Vimeo', 'www.vimeo.com' => 'Vimeo',
];

/**
 * Redes sociales de la ficha: columna => [nombre, ayuda del formulario]. El orden es el
 * de la ficha pública. Las tres primeras se validan con contacto_normalizar_red(); las
 * demás con motoclub_normalizar_red(). Cada una se dibuja con un icono genérico
 * (ICONO_ALIAS en layout.php: nunca logotipos de marca). Cualquier otra red cabe en
 * «otras_redes» (MOTOCLUB_REDES_OTRAS la reconoce por dominio).
 */
const MOTOCLUB_REDES = [
    'facebook' => ['Facebook', 'Dirección de la página o usuario.'],
    'instagram' => ['Instagram', 'Dirección o @usuario.'],
    'tiktok' => ['TikTok', 'Dirección o @usuario.'],
    'youtube' => ['YouTube', 'Dirección del canal o @canal.'],
    'x' => ['X (Twitter)', 'Dirección o @usuario.'],
    'threads' => ['Threads', 'Dirección o @usuario.'],
    'sitio_web' => ['Sitio web', 'Dirección completa con https://'],
];

/** Ejemplo de perfil válido por red (para el mensaje de error). */
const MOTOCLUB_REDES_EJEMPLOS = [
    'facebook' => 'facebook.com/miclub', 'instagram' => 'instagram.com/miclub', 'tiktok' => 'tiktok.com/@miclub',
    'youtube' => 'youtube.com/@miclub', 'x' => 'x.com/miclub', 'threads' => 'threads.com/@miclub',
];

const MOTOCLUB_OTRAS_REDES_MAX = 10;

/**
 * «Otras redes o ligas»: dominio => [nombre, icono genérico]. Se compara el dominio
 * exacto o un subdominio (open.spotify.com => spotify.com). Lo no reconocido se muestra
 * con su dominio y el icono «enlace».
 */
const MOTOCLUB_REDES_OTRAS = [
    't.me' => ['Telegram', 'avion'], 'telegram.me' => ['Telegram', 'avion'], 'telegram.org' => ['Telegram', 'avion'],
    'whatsapp.com' => ['Canal de WhatsApp', 'whatsapp'], 'chat.whatsapp.com' => ['Grupo de WhatsApp', 'whatsapp'],
    'twitch.tv' => ['Twitch', 'video'], 'kick.com' => ['Kick', 'video'], 'vimeo.com' => ['Vimeo', 'video'],
    'youtube.com' => ['YouTube', 'video'], 'youtu.be' => ['YouTube', 'video'],
    'spotify.com' => ['Spotify', 'nota'], 'soundcloud.com' => ['SoundCloud', 'nota'], 'tiktok.com' => ['TikTok', 'nota'],
    'strava.com' => ['Strava', 'ruta'], 'wikiloc.com' => ['Wikiloc', 'ruta'], 'relive.cc' => ['Relive', 'ruta'],
    'discord.gg' => ['Discord', 'conversacion'], 'discord.com' => ['Discord', 'conversacion'], 'threads.net' => ['Threads', 'conversacion'],
    'threads.com' => ['Threads', 'conversacion'], 'x.com' => ['X (Twitter)', 'chat'], 'twitter.com' => ['X (Twitter)', 'chat'],
    'bsky.app' => ['Bluesky', 'chat'], 'instagram.com' => ['Instagram', 'camara'], 'pinterest.com' => ['Pinterest', 'camara'],
    'pinterest.com.mx' => ['Pinterest', 'camara'], 'flickr.com' => ['Flickr', 'camara'], 'facebook.com' => ['Facebook', 'pulgar'],
    'fb.com' => ['Facebook', 'pulgar'], 'linkedin.com' => ['LinkedIn', 'usuarios'], 'linktr.ee' => ['Linktree', 'enlace'],
];

/** Columnas de la ficha (las que guarda motoclub_ficha_guardar()). */
const MOTOCLUB_FICHA_CAMPOS = [
    'tipo', 'colores', 'significado_escudo', 'historia', 'fundadores', 'estilos_moto', 'enfoques', 'acepta_prospectos',
    'requisitos_ingreso', 'punto_reunion', 'reunion_horario', 'reunion_mapa', 'reunion_visibilidad', 'frecuencia_rodadas',
    'mostrar_mesa', 'facebook', 'instagram', 'tiktok', 'youtube', 'x', 'threads', 'sitio_web', 'otras_redes', 'correo_publico', 'whatsapp',
    'eventos', 'alianzas', 'videos',
];

// ---------------------------------------------------------------- liga (slug)

/** Liga sugerida a partir del nombre: sin acentos, espacios y signos → «_». (La migración 013 usa la misma regla.) */
function motoclub_slug_base(string $nombre): string
{
    $texto = strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
    $texto = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $texto), '_');
    return substr($texto !== '' ? $texto : 'Motoclub', 0, 50);
}

function motoclub_slug_reservado(string $slug): bool
{
    return in_array(strtolower($slug), MOTOCLUB_SLUG_RESERVADOS, true);
}

/** Formato válido y no reservado; devuelve la liga o null. */
function motoclub_slug_valido(string $slug): ?string
{
    $slug = trim($slug);
    return preg_match(MOTOCLUB_SLUG_PATRON, $slug) === 1 && !motoclub_slug_reservado($slug) ? $slug : null;
}

/** ¿Otra fila ya usa la liga? La intercalación compara sin distinguir mayúsculas. */
function motoclub_slug_ocupado(string $slug, int $exceptoId = 0): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM motoclubs WHERE slug = ? AND id <> ?');
    $st->execute([$slug, $exceptoId]);
    return (int) $st->fetchColumn() > 0;
}

/** Primera liga libre para un nombre: BASE, BASE_2, BASE_3… */
function motoclub_slug_libre(string $nombre, int $exceptoId = 0): string
{
    $base = motoclub_slug_base($nombre);
    if (strlen($base) < 3 || motoclub_slug_reservado($base)) {
        $base = substr($base . '_MC', 0, 50);
    }
    $slug = $base;
    for ($n = 2; motoclub_slug_ocupado($slug, $exceptoId); $n++) {
        $slug = $base . '_' . $n;
    }
    return $slug;
}

/** Club por su liga (cualquier estatus salvo eliminado), o null. */
function motoclub_por_slug(string $slug): ?array
{
    if (preg_match(MOTOCLUB_SLUG_PATRON, $slug) !== 1) {
        return null;
    }
    $st = db()->prepare(MOTOCLUB_SELECT . ' WHERE m.slug = ? AND m.eliminado = 0');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

/** URL absoluta de la ficha pública ('' si el club no tiene liga). */
function motoclub_ficha_url(array $club): string
{
    return ($club['slug'] ?? null) ? url_absoluta(rawurlencode((string) $club['slug'])) : '';
}

/**
 * Cambia la liga de un club (administración del portal o su Administrador de Club).
 * Ojo: la liga anterior y los QR impresos dejan de funcionar.
 */
function motoclub_cambiar_slug(int $id, array $actor, string $slug): ?string
{
    $antes = motoclub_obtener($id);
    if ($antes === null || $antes['estatus'] === 'rechazado') {
        return 'El motoclub no existe o su solicitud fue rechazada.';
    }
    $limpio = motoclub_slug_valido($slug);
    if ($limpio === null) {
        return 'La liga debe tener de 3 a 60 caracteres: letras sin acento, números, guion o guion bajo (empieza con letra o número). Algunas palabras están reservadas por el portal.';
    }
    if ($limpio === $antes['slug']) {
        return null;
    }
    if (motoclub_slug_ocupado($limpio, $id)) {
        return 'Esa liga ya la usa otro motoclub.';
    }
    try {
        db()->prepare('UPDATE motoclubs SET slug = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
            ->execute([$limpio, $actor['id'], $id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return 'Esa liga ya la usa otro motoclub.';
        }
        throw $e;
    }
    auditoria_registrar('motoclub_liga_cambiada', 'motoclubs', $id, ['slug' => $antes['slug']], ['slug' => $limpio]);
    return null;
}

// ---------------------------------------------------------------- validación

/** Separa un texto en renglones no vacíos. null si excede los límites. */
function motoclub_renglones(string $texto, int $maxRenglones, int $maxLargo): ?array
{
    $renglones = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $texto))), static fn (string $r): bool => $r !== ''));
    if (count($renglones) > $maxRenglones) {
        return null;
    }
    foreach ($renglones as $r) {
        if (mb_strlen($r) > $maxLargo) {
            return null;
        }
    }
    return $renglones;
}

/**
 * Normaliza una red de MOTOCLUB_REDES: acepta URL, @usuario o usuario y devuelve la URL
 * canónica reconstruida (https, dominio oficial, sin consulta) o null si no es válida.
 */
function motoclub_normalizar_red(string $red, string $valor): ?string
{
    $valor = trim($valor);
    if (isset(CONTACTO_REDES[$red])) {
        return contacto_normalizar_red($red, $valor);
    }
    if ($valor === '' || mb_strlen($valor) > 255 || preg_match('/[\s"<>\\\\`]/', $valor)) {
        return null;
    }
    if ($red === 'sitio_web') {
        return motoclub_normalizar_https($valor);
    }
    $reglas = [
        // red => [dominios, URL base, patrón de usuario, la URL lleva @]
        'youtube' => [['youtube.com', 'www.youtube.com', 'm.youtube.com'], 'https://www.youtube.com/', '/^[A-Za-z0-9._-]{3,30}$/', true],
        'x' => [['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com', 'mobile.twitter.com', 'mobile.x.com'], 'https://x.com/', '/^[A-Za-z0-9_]{1,15}$/', false],
        'threads' => [['threads.net', 'www.threads.net', 'threads.com', 'www.threads.com'], 'https://www.threads.com/', '/^[A-Za-z0-9._]{1,30}$/', true],
    ];
    if (!isset($reglas[$red])) {
        return null;
    }
    [$dominios, $base, $patron, $conArroba] = $reglas[$red];
    $armar = static fn (string $u): ?string => preg_match($patron, $u) ? $base . ($conArroba ? '@' : '') . $u : null;

    if (!str_contains($valor, '/') && !str_contains($valor, ':')) {
        return $armar(ltrim($valor, '@'));
    }
    if (!preg_match('#^https?://#i', $valor)) {
        $valor = 'https://' . $valor;
    }
    $p = parse_url($valor);
    if ($p === false || isset($p['user']) || isset($p['pass']) || isset($p['port']) || !in_array(strtolower((string) ($p['host'] ?? '')), $dominios, true)) {
        return null;
    }
    $seg = array_values(array_filter(explode('/', (string) ($p['path'] ?? '')), static fn (string $x): bool => $x !== ''));
    if ($red === 'youtube' && count($seg) === 2 && in_array($seg[0], ['channel', 'c', 'user'], true)) {
        $ok = $seg[0] === 'channel' ? preg_match('/^UC[A-Za-z0-9_-]{22}$/', $seg[1]) : preg_match('/^[A-Za-z0-9._-]{1,100}$/', $seg[1]);
        return $ok ? $base . $seg[0] . '/' . $seg[1] : null;
    }
    if (count($seg) < 1 || count($seg) > 2) {
        return null;
    }
    $usuario = $seg[0];
    if ($conArroba) {
        if (!str_starts_with($usuario, '@')) {
            return null;
        }
        $usuario = substr($usuario, 1);
    }
    return $armar($usuario);
}

/**
 * Liga https genérica (sitio web, otras redes): sin esquema se asume https; se rechaza
 * http, usuario, contraseña, puerto, espacios y comillas; sin fragmento. Máx. 255.
 */
function motoclub_normalizar_https(string $valor): ?string
{
    $valor = trim($valor);
    if ($valor === '' || mb_strlen($valor) > 255 || preg_match('/[\s"<>\\\\`]/', $valor)) {
        return null;
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $valor)) {
        $valor = 'https://' . $valor;
    }
    $p = parse_url($valor);
    $host = strtolower((string) ($p['host'] ?? ''));
    if ($p === false || strtolower((string) ($p['scheme'] ?? '')) !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port'])
        || !preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $host)) {
        return null;
    }
    $url = 'https://' . $host . (($p['path'] ?? '') !== '/' ? (string) ($p['path'] ?? '') : '') . (isset($p['query']) ? '?' . $p['query'] : '');
    return strlen($url) <= 255 ? $url : null;
}

/**
 * Reconoce la red de una liga por su dominio (MOTOCLUB_REDES_OTRAS).
 *
 * @return array{0:string,1:string}  [nombre, icono]; desconocida => [dominio, 'enlace']
 */
function motoclub_red_por_dominio(string $url): array
{
    $host = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) ?? '';
    for ($h = $host; $h !== ''; $h = (string) substr($h, (int) strpos($h . '.', '.') + 1)) {
        if (isset(MOTOCLUB_REDES_OTRAS[$h])) {
            return MOTOCLUB_REDES_OTRAS[$h];
        }
    }
    return [$host, 'enlace'];
}

/** Enlace de video: https, sitio de la lista; se reconstruye sin usuario ni puerto. */
function motoclub_normalizar_video(string $valor): ?string
{
    $partes = parse_url(trim($valor));
    if ($partes === false || strtolower((string) ($partes['scheme'] ?? '')) !== 'https' || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])) {
        return null;
    }
    $host = strtolower((string) ($partes['host'] ?? ''));
    $ruta = (string) ($partes['path'] ?? '/');
    if (!isset(MOTOCLUB_VIDEOS_SITIOS[$host]) || preg_match('/[\s"<>\\\\]/', $ruta . ($partes['query'] ?? ''))) {
        return null;
    }
    $url = 'https://' . $host . $ruta . (isset($partes['query']) ? '?' . $partes['query'] : '');
    return strlen($url) <= 300 ? $url : null;
}

function motoclub_video_sitio(string $url): string
{
    return MOTOCLUB_VIDEOS_SITIOS[strtolower((string) parse_url($url, PHP_URL_HOST))] ?? 'Video';
}

/** Claves de una lista (estilos o enfoques) → «a,b,c». null si trae algo fuera del catálogo. */
function motoclub_validar_claves(mixed $valor, array $catalogo): ?string
{
    if ($valor === null || $valor === '') {
        return '';
    }
    if (!is_array($valor) || count($valor) > count($catalogo)) {
        return null;
    }
    $claves = [];
    foreach ($valor as $v) {
        if (!is_string($v) || !isset($catalogo[$v])) {
            return null;
        }
        $claves[$v] = true;
    }
    // Orden del catálogo, sin repetidos.
    return implode(',', array_keys(array_intersect_key($catalogo, $claves)));
}

/** @return list<string> etiquetas de las claves guardadas */
function motoclub_etiquetas_claves(string $guardado, array $catalogo): array
{
    $etiquetas = [];
    foreach ($guardado === '' ? [] : explode(',', $guardado) as $clave) {
        if (isset($catalogo[$clave])) {
            $etiquetas[] = $catalogo[$clave];
        }
    }
    return $etiquetas;
}

/**
 * Valida los campos de la ficha.
 *
 * @param array<string,mixed> $entrada  normalmente $_POST
 * @return array{0:?array<string,mixed>,1:?string} [datos limpios, error]
 */
function motoclub_ficha_validar(array $entrada): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $entrada[$c])) : '';
    $d = [];
    $d['tipo'] = validar_enum($entrada['tipo'] ?? null, array_keys(MOTOCLUB_TIPOS));
    $d['colores'] = validar_linea($texto('colores'), 0, 200);
    $d['significado_escudo'] = validar_texto($texto('significado_escudo'), 0, 1000);
    $d['historia'] = validar_texto($texto('historia'), 0, 3000);
    $d['fundadores'] = validar_texto($texto('fundadores'), 0, 300);
    $d['estilos_moto'] = motoclub_validar_claves($entrada['estilos_moto'] ?? null, MOTOCLUB_ESTILOS);
    $d['enfoques'] = motoclub_validar_claves($entrada['enfoques'] ?? null, MOTOCLUB_ENFOQUES);
    $d['acepta_prospectos'] = validar_casilla($entrada['acepta_prospectos'] ?? null) ? 1 : 0;
    $d['requisitos_ingreso'] = validar_texto($texto('requisitos_ingreso'), 0, 1000);
    $d['punto_reunion'] = validar_texto($texto('punto_reunion'), 0, 300);
    $d['reunion_horario'] = validar_linea($texto('reunion_horario'), 0, 200);
    $d['reunion_mapa'] = $texto('reunion_mapa') === '' ? '' : contacto_normalizar_mapa($texto('reunion_mapa'));
    $d['reunion_visibilidad'] = validar_enum($entrada['reunion_visibilidad'] ?? null, array_keys(MOTOCLUB_REUNION_VISIBILIDAD));
    $d['frecuencia_rodadas'] = validar_texto($texto('frecuencia_rodadas'), 0, 300);
    $d['mostrar_mesa'] = validar_casilla($entrada['mostrar_mesa'] ?? null) ? 1 : 0;
    $redMala = null;
    foreach (array_keys(MOTOCLUB_REDES) as $red) {
        $d[$red] = $texto($red) === '' ? '' : motoclub_normalizar_red($red, $texto($red));
        $redMala ??= $d[$red] === null ? $red : null;
    }
    $otras = motoclub_renglones($texto('otras_redes'), MOTOCLUB_OTRAS_REDES_MAX, 300);
    $otraMala = null;
    foreach ($otras ?? [] as $i => $liga) {
        $limpia = motoclub_normalizar_https($liga);
        if ($limpia === null) {
            $otraMala = $liga;
            break;
        }
        $otras[$i] = $limpia;
    }
    $d['otras_redes'] = $otras === null || $otraMala !== null ? null : implode("\n", array_unique($otras));
    $d['correo_publico'] = $texto('correo_publico') === '' ? '' : validar_email($texto('correo_publico'));
    $d['whatsapp'] = $texto('whatsapp') === '' ? '' : contacto_normalizar_whatsapp($texto('whatsapp'));

    $eventos = motoclub_renglones($texto('eventos'), 20, 200);
    $d['eventos'] = $eventos === null || mb_strlen(implode("\n", $eventos)) > 2000 ? null : implode("\n", $eventos);
    $alianzas = motoclub_renglones($texto('alianzas'), 20, 120);
    $d['alianzas'] = $alianzas === null || mb_strlen(implode("\n", $alianzas)) > 1000 ? null : implode("\n", $alianzas);
    $videos = motoclub_renglones($texto('videos'), MOTOCLUB_VIDEOS_MAX, 300);
    $videoMalo = null;
    if ($videos !== null) {
        foreach ($videos as $i => $v) {
            $limpio = motoclub_normalizar_video($v);
            if ($limpio === null) {
                $videoMalo = $v;
                break;
            }
            $videos[$i] = $limpio;
        }
    }
    $d['videos'] = $videos === null || $videoMalo !== null ? null : implode("\n", array_unique($videos));

    $error = match (true) {
        $d['tipo'] === null => 'Elige el tipo de agrupación.',
        $d['colores'] === null => 'Los colores admiten hasta 200 caracteres en una sola línea.',
        $d['significado_escudo'] === null => 'El significado del escudo admite hasta 1000 caracteres.',
        $d['historia'] === null => 'La historia admite hasta 3000 caracteres.',
        $d['fundadores'] === null => 'Los fundadores admiten hasta 300 caracteres.',
        $d['estilos_moto'] === null => 'Elige los estilos de moto de la lista.',
        $d['enfoques'] === null => 'Elige el enfoque del club de la lista.',
        $d['requisitos_ingreso'] === null => 'Los requisitos de ingreso admiten hasta 1000 caracteres.',
        $d['punto_reunion'] === null => 'El punto de reunión admite hasta 300 caracteres.',
        $d['reunion_horario'] === null => 'El horario de reunión admite hasta 200 caracteres en una sola línea.',
        $d['reunion_mapa'] === null => 'El mapa debe ser un enlace https de Google Maps u OpenStreetMap.',
        $d['reunion_visibilidad'] === null => 'Elige quién puede ver el punto de reunión.',
        $d['frecuencia_rodadas'] === null => 'La frecuencia de rodadas admite hasta 300 caracteres.',
        $redMala === 'sitio_web' => 'Sitio web: escribe una dirección https válida (por ejemplo https://miclub.com).',
        $redMala !== null => MOTOCLUB_REDES[$redMala][0] . ': escribe solo el @usuario o la dirección del perfil (por ejemplo '
            . (MOTOCLUB_REDES_EJEMPLOS[$redMala] ?? '') . '). Las ligas cortas para compartir que da la app (como vm.tiktok.com/…, fb.me/… o tiktok.com/t/…) no sirven porque no traen el usuario.',
        $otras === null => 'Otras redes: hasta ' . MOTOCLUB_OTRAS_REDES_MAX . ' ligas, una por renglón.',
        $otraMala !== null => 'Liga no válida: «' . mb_substr($otraMala, 0, 80) . '». Usa la dirección completa con https://',
        $d['correo_publico'] === null => 'El correo de contacto no es válido.',
        $d['whatsapp'] === null => 'El WhatsApp debe tener 10 dígitos (o la lada de país y el número).',
        $d['eventos'] === null => 'Eventos: hasta 20 renglones de 200 caracteres.',
        $d['alianzas'] === null => 'Alianzas: hasta 20 renglones de 120 caracteres.',
        $videos === null => 'Videos: hasta ' . MOTOCLUB_VIDEOS_MAX . ' enlaces, uno por renglón.',
        $videoMalo !== null => 'Video no admitido: «' . mb_substr($videoMalo, 0, 80) . '». Usa enlaces https de YouTube, Facebook, Instagram, TikTok o Vimeo.',
        default => null,
    };
    return $error === null ? [$d, null] : [null, $error];
}

// ---------------------------------------------------------------- guardar

/**
 * ¿Puede el actor editar la ficha de su club? null = sí; si no, el motivo.
 */
function motoclub_ficha_puede_editar(?array $club): ?string
{
    return match (true) {
        !Auth::tienePermiso('club.editar') => 'Tu rol no permite editar la ficha del club.',
        $club === null => 'No perteneces a ningún motoclub.',
        $club['estatus'] !== 'activo' => 'Tu motoclub no está activo: la ficha no se puede editar.',
        default => null,
    };
}

/**
 * Guarda la ficha y los datos generales del club (sin el nombre: ese lo
 * cambia solo la administración del portal).
 *
 * @param array<string,mixed> $general  de motoclub_validar(..., false)
 * @param array<string,mixed> $ficha    de motoclub_ficha_validar()
 */
function motoclub_ficha_guardar(array $club, array $actor, array $general, array $ficha, ?array $logo = null, bool $quitarLogo = false): ?string
{
    $id = (int) $club['id'];
    $antes = motoclub_obtener($id);
    if ($antes === null) {
        return 'El motoclub no existe.';
    }
    $nombreLogo = (string) $antes['logo'];
    $logoNuevo = '';
    if ($logo !== null && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $subida = archivo_guardar_subida($logo, ARCHIVOS_IMAGENES, ARCHIVOS_MAX_BYTES, ['lado_maximo' => MOTOCLUB_LOGO_LADO]);
        if (!$subida['ok']) {
            return 'Escudo: ' . $subida['error'];
        }
        $logoNuevo = $nombreLogo = $subida['nombre'];
    } elseif ($quitarLogo) {
        $nombreLogo = '';
    }
    $columnas = ['siglas', 'lema', 'descripcion', 'ciudad', 'estado', 'pais', 'anio_fundacion'];
    $sets = [];
    $valores = [];
    foreach ($columnas as $c) {
        $sets[] = "`{$c}` = ?";
        $valores[] = $general[$c];
    }
    foreach (MOTOCLUB_FICHA_CAMPOS as $c) {
        $sets[] = "`{$c}` = ?";
        $valores[] = $ficha[$c];
    }
    $sets[] = 'logo = ?';
    $valores[] = $nombreLogo;
    array_push($valores, $actor['id'], $id);
    try {
        db()->prepare('UPDATE motoclubs SET ' . implode(', ', $sets) . ', usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
            ->execute($valores);
    } catch (Throwable $e) {
        if ($logoNuevo !== '') {
            archivo_borrar($logoNuevo);
        }
        throw $e;
    }
    if ($antes['logo'] !== '' && $antes['logo'] !== $nombreLogo) {
        archivo_borrar((string) $antes['logo']);
    }
    $despues = motoclub_obtener($id);
    $campos = array_flip(array_merge($columnas, MOTOCLUB_FICHA_CAMPOS, ['logo']));
    $a = array_intersect_key($antes, $campos);
    $b = array_intersect_key($despues ?? [], $campos);
    $cambios = array_keys(array_filter($b, static fn ($v, $k): bool => (string) $v !== (string) ($a[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
    if ($cambios !== []) {
        auditoria_registrar('motoclub_ficha_editada', 'motoclubs', $id,
            array_intersect_key($a, array_flip($cambios)), array_intersect_key($b, array_flip($cambios)));
    }
    return null;
}

// ---------------------------------------------------------------- capítulos

/** @return list<array> */
function motoclub_capitulos(int $motoclubId): array
{
    $st = db()->prepare('SELECT * FROM motoclub_capitulos WHERE motoclub_id = ? AND eliminado = 0 ORDER BY pais <> ?, pais, estado, ciudad, nombre');
    $st->execute([$motoclubId, MOTOCLUB_PAIS_LOCAL]);
    return $st->fetchAll();
}

function motoclub_capitulo_agregar(array $club, array $actor, array $entrada): ?string
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim($entrada[$c]) : '';
    $nombre = validar_linea(motoclub_nombre_limpio($texto('capitulo_nombre')), 2, 120);
    $ciudad = validar_linea($texto('capitulo_ciudad'), 2, 80);
    [$pais, $estado, $errorUbicacion] = motoclub_ubicacion_validar($entrada['capitulo_pais'] ?? null, $entrada['capitulo_estado'] ?? null, $entrada['capitulo_estado_otro'] ?? null);
    if ($nombre === null || $ciudad === null) {
        return 'Escribe el nombre del capítulo (2 a 120 caracteres) y su ciudad.';
    }
    if ($errorUbicacion !== null) {
        return 'Capítulo: ' . $errorUbicacion;
    }
    if (count(motoclub_capitulos((int) $club['id'])) >= MOTOCLUB_CAPITULOS_MAX) {
        return 'El club ya tiene el máximo de ' . MOTOCLUB_CAPITULOS_MAX . ' capítulos.';
    }
    db()->prepare('INSERT INTO motoclub_capitulos (motoclub_id, nombre, ciudad, estado, pais, usuario_creacion) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$club['id'], $nombre, $ciudad, $estado, $pais, $actor['id']]);
    $id = (int) db()->lastInsertId();
    auditoria_registrar('capitulo_agregado', 'motoclub_capitulos', $id, null, ['motoclub_id' => (int) $club['id'], 'nombre' => $nombre, 'ciudad' => $ciudad, 'estado' => $estado, 'pais' => $pais]);
    return null;
}

/** IDOR: solo borra capítulos del club indicado. */
function motoclub_capitulo_eliminar(array $club, array $actor, int $capituloId): ?string
{
    $st = db()->prepare('SELECT * FROM motoclub_capitulos WHERE id = ? AND motoclub_id = ? AND eliminado = 0');
    $st->execute([$capituloId, $club['id']]);
    $antes = $st->fetch();
    if (!$antes) {
        return 'El capítulo no existe en tu club.';
    }
    db()->prepare('UPDATE motoclub_capitulos SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ?')
        ->execute([$actor['id'], $capituloId, $club['id']]);
    auditoria_registrar('capitulo_eliminado', 'motoclub_capitulos', $capituloId, ['nombre' => $antes['nombre'], 'ciudad' => $antes['ciudad'], 'estado' => $antes['estado']], null);
    return null;
}

// ---------------------------------------------------------------- galería

/** @return list<array> */
function motoclub_fotos(int $motoclubId): array
{
    $st = db()->prepare('SELECT * FROM motoclub_fotos WHERE motoclub_id = ? AND eliminado = 0 ORDER BY id DESC');
    $st->execute([$motoclubId]);
    return array_values(array_filter($st->fetchAll(), static fn (array $f): bool => archivo_ruta((string) $f['archivo']) !== null));
}

/**
 * Sube fotos a la galería (recodificadas sin EXIF ni ubicación, lado mayor 1600 px).
 *
 * @param list<array> $archivos  de repositorio_normalizar_files()
 * @return array{subidas:int,errores:list<string>}
 */
function motoclub_fotos_subir(array $club, array $actor, array $archivos, string $titulo = ''): array
{
    $resultado = ['subidas' => 0, 'errores' => []];
    $titulo = validar_linea($titulo, 0, 150);
    if ($titulo === null) {
        $resultado['errores'][] = 'El pie de foto admite hasta 150 caracteres en una sola línea.';
        return $resultado;
    }
    if ($archivos === []) {
        $resultado['errores'][] = 'Elige al menos una foto.';
        return $resultado;
    }
    if (count($archivos) > MOTOCLUB_FOTOS_POR_ENVIO) {
        $resultado['errores'][] = 'Sube hasta ' . MOTOCLUB_FOTOS_POR_ENVIO . ' fotos por envío.';
        return $resultado;
    }
    $libres = MOTOCLUB_FOTOS_MAX - count(motoclub_fotos((int) $club['id']));
    foreach ($archivos as $archivo) {
        $original = is_string($archivo['name'] ?? null) ? mb_substr($archivo['name'], 0, 80) : 'foto';
        if ($libres <= 0) {
            $resultado['errores'][] = $original . ': la galería ya tiene el máximo de ' . MOTOCLUB_FOTOS_MAX . ' fotos.';
            continue;
        }
        $subida = archivo_guardar_subida($archivo, ARCHIVOS_IMAGENES, MOTOCLUB_FOTO_MAX_BYTES, [
            'max_entrada' => MOTOCLUB_FOTO_MAX_ENTRADA,
            'lado_maximo' => MOTOCLUB_FOTO_LADO,
        ]);
        if (!$subida['ok']) {
            $resultado['errores'][] = $original . ': ' . $subida['error'];
            continue;
        }
        try {
            db()->prepare('INSERT INTO motoclub_fotos (motoclub_id, archivo, titulo, ancho, alto, usuario_creacion) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$club['id'], $subida['nombre'], $titulo, $subida['ancho'], $subida['alto'], $actor['id']]);
        } catch (Throwable $e) {
            archivo_borrar($subida['nombre']);
            throw $e;
        }
        $id = (int) db()->lastInsertId();
        auditoria_registrar('foto_club_subida', 'motoclub_fotos', $id, null, ['motoclub_id' => (int) $club['id'], 'archivo' => $subida['nombre'], 'titulo' => $titulo]);
        $resultado['subidas']++;
        $libres--;
    }
    return $resultado;
}

/** IDOR: solo borra fotos del club indicado. El archivo se borra del disco. */
function motoclub_foto_eliminar(array $club, array $actor, int $fotoId): ?string
{
    $st = db()->prepare('SELECT * FROM motoclub_fotos WHERE id = ? AND motoclub_id = ? AND eliminado = 0');
    $st->execute([$fotoId, $club['id']]);
    $foto = $st->fetch();
    if (!$foto) {
        return 'La foto no existe en tu club.';
    }
    db()->prepare('UPDATE motoclub_fotos SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ?')
        ->execute([$actor['id'], $fotoId, $club['id']]);
    archivo_borrar((string) $foto['archivo']);
    auditoria_registrar('foto_club_eliminada', 'motoclub_fotos', $fotoId, ['archivo' => $foto['archivo'], 'titulo' => $foto['titulo']], null);
    return null;
}

// ---------------------------------------------------------------- vista pública

/**
 * Redes capturadas en la ficha, en el orden de MOTOCLUB_REDES.
 *
 * Primero las de MOTOCLUB_REDES (en su orden) y después «otras_redes».
 *
 * @return list<array{red:string,icono:string,nombre:string,url:string,etiqueta:string}>
 */
function motoclub_redes_ficha(array $club): array
{
    $redes = [];
    foreach (MOTOCLUB_REDES as $red => [$nombre]) {
        $url = (string) ($club[$red] ?? '');
        if ($url !== '') {
            $redes[] = ['red' => $red, 'icono' => ICONO_ALIAS[$red] ?? 'enlace', 'nombre' => $nombre, 'url' => $url, 'etiqueta' => motoclub_red_etiqueta($red, $url)];
        }
    }
    foreach (motoclub_renglones((string) ($club['otras_redes'] ?? ''), 50, 300) ?? [] as $url) {
        if (motoclub_normalizar_https($url) === $url) {
            [$nombre, $icono] = motoclub_red_por_dominio($url);
            $redes[] = ['red' => 'otra', 'icono' => $icono, 'nombre' => $nombre, 'url' => $url, 'etiqueta' => motoclub_red_etiqueta('sitio_web', $url)];
        }
    }
    return $redes;
}

/** Texto corto de una red: @usuario, el dominio del sitio web o el nombre de la red. */
function motoclub_red_etiqueta(string $red, string $url): string
{
    $p = parse_url($url);
    if ($red === 'sitio_web') {
        $host = preg_replace('/^www\./', '', (string) ($p['host'] ?? '')) ?? '';
        $ruta = rtrim((string) ($p['path'] ?? ''), '/');
        return mb_strimwidth($host . $ruta, 0, 40, '…');
    }
    $ruta = trim((string) ($p['path'] ?? ''), '/');
    if ($ruta === '' || str_contains($ruta, '/') || $ruta === 'profile.php') {
        return MOTOCLUB_REDES[$red][0] ?? $red;
    }
    return '@' . ltrim($ruta, '@');
}

/**
 * Alianzas con liga: si el renglón es el nombre de un motoclub activo del portal
 * (sin distinguir mayúsculas ni acentos, por la intercalación), se enlaza a su ficha.
 *
 * @param list<string> $alianzas
 * @return list<array{texto:string,url:string}>  url vacía = sin ficha en el portal
 */
function motoclub_alianzas_enlazadas(array $alianzas, int $excluirId): array
{
    $consulta = db()->prepare("SELECT slug FROM motoclubs WHERE nombre = ? AND id <> ? AND estatus = 'activo' AND eliminado = 0 AND slug IS NOT NULL LIMIT 1");
    $salida = [];
    foreach ($alianzas as $texto) {
        $consulta->execute([$texto, $excluirId]);
        $slug = $consulta->fetchColumn();
        $salida[] = ['texto' => $texto, 'url' => is_string($slug) && $slug !== '' ? url(rawurlencode($slug)) : ''];
    }
    return $salida;
}

/**
 * Mesa directiva para la ficha: integrantes activos con cargo. Muestra el
 * apodo (o el nombre si no tiene). Nunca correos ni datos de contacto.
 *
 * @return list<array{nombre:string,cargo:string}>
 */
function motoclub_mesa_directiva(int $motoclubId): array
{
    $st = db()->prepare("SELECT nombre, apodo, cargo FROM integrantes
        WHERE motoclub_id = ? AND eliminado = 0 AND estatus = 'activo' AND cargo <> ''
        ORDER BY FIELD(cargo, 'Presidente', 'Vicepresidente', 'Secretario', 'Tesorero') = 0,
                 FIELD(cargo, 'Presidente', 'Vicepresidente', 'Secretario', 'Tesorero'), cargo, nombre
        LIMIT 30");
    $st->execute([$motoclubId]);
    return array_map(static fn (array $f): array => [
        'nombre' => $f['apodo'] !== '' ? (string) $f['apodo'] : (string) $f['nombre'],
        'cargo' => (string) $f['cargo'],
    ], $st->fetchAll());
}

/** ¿Este visitante puede ver el punto de reunión? */
function motoclub_reunion_visible(array $club, ?array $visitante): bool
{
    return match ($club['reunion_visibilidad']) {
        'publica' => true,
        'registrados' => $visitante !== null,
        default => false,
    };
}

/**
 * Condición SQL del directorio público: clubes activos con liga y los filtros.
 *
 * @param array{q?:string,estado?:string,tipo?:string,estilo?:string,prospectos?:string} $filtros
 * @return array{0:string,1:list<mixed>} [WHERE ..., parámetros]
 */
function motoclub_directorio_condicion(array $filtros, bool $conEstado = true, bool $conPais = true): array
{
    $where = ['m.eliminado = 0', "m.estatus = 'activo'", 'm.slug IS NOT NULL'];
    $params = [];
    if (($filtros['q'] ?? '') !== '') {
        $where[] = '(m.nombre LIKE ? OR m.siglas LIKE ? OR m.ciudad LIKE ?)';
        $like = '%' . addcslashes((string) $filtros['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    if ($conPais && isset(motoclub_paises()[$filtros['pais'] ?? ''])) {
        $where[] = 'm.pais = ?';
        $params[] = $filtros['pais'];
    }
    if ($conEstado && in_array($filtros['estado'] ?? '', MOTOCLUB_ESTADOS, true)) {
        // Los estados de la lista son de México.
        $where[] = "m.pais = '" . MOTOCLUB_PAIS_LOCAL . "' AND m.estado = ?";
        $params[] = $filtros['estado'];
    }
    if (isset(MOTOCLUB_TIPOS[$filtros['tipo'] ?? ''])) {
        $where[] = 'm.tipo = ?';
        $params[] = $filtros['tipo'];
    }
    if (isset(MOTOCLUB_ESTILOS[$filtros['estilo'] ?? ''])) {
        // «Todas las marcas y estilos» también admite el estilo buscado.
        $where[] = "(FIND_IN_SET(?, m.estilos_moto) > 0 OR FIND_IN_SET('todas', m.estilos_moto) > 0)";
        $params[] = $filtros['estilo'];
    }
    if (($filtros['prospectos'] ?? '') === '1') {
        $where[] = 'm.acepta_prospectos = 1';
    }
    return [' WHERE ' . implode(' AND ', $where), $params];
}

/**
 * Directorio público: clubes activos con liga.
 *
 * @param array{q?:string,estado?:string,tipo?:string,estilo?:string,prospectos?:string} $filtros
 * @return array{filas:list<array>,total:int}
 */
function motoclub_directorio(array $filtros, int $pagina = 1, int $porPagina = 24): array
{
    [$condicion, $params] = motoclub_directorio_condicion($filtros);
    $total = db()->prepare('SELECT COUNT(*) FROM motoclubs m' . $condicion);
    $total->execute($params);
    $desde = max(0, ($pagina - 1) * $porPagina);
    $st = db()->prepare("SELECT m.id, m.nombre, m.siglas, m.slug, m.tipo, m.lema, m.ciudad, m.estado, m.pais, m.logo, m.acepta_prospectos,
            (SELECT COUNT(*) FROM integrantes i WHERE i.motoclub_id = m.id AND i.eliminado = 0 AND i.estatus = 'activo') AS integrantes
        FROM motoclubs m{$condicion} ORDER BY m.nombre LIMIT {$porPagina} OFFSET {$desde}");
    $st->execute($params);
    return ['filas' => $st->fetchAll(), 'total' => (int) $total->fetchColumn()];
}

/**
 * Clubes de México por estado (sede principal) con los mismos filtros, salvo
 * país y estado: el mapa muestra todo México y el estado elegido se resalta.
 *
 * @return array<string,int> estado => clubes (solo estados con al menos uno)
 */
function motoclub_directorio_por_estado(array $filtros): array
{
    [$condicion, $params] = motoclub_directorio_condicion($filtros, false, false);
    $st = db()->prepare('SELECT m.estado, COUNT(*) c FROM motoclubs m' . $condicion . " AND m.pais = '" . MOTOCLUB_PAIS_LOCAL . "' GROUP BY m.estado");
    $st->execute($params);
    $conteo = [];
    foreach ($st->fetchAll() as $f) {
        $conteo[(string) $f['estado']] = (int) $f['c'];
    }
    return $conteo;
}

/**
 * Nivel de color (0 = sin clubes, 1–4 = de menos a más) de cada valor.
 * Escala secuencial de un solo tono, por cuartos del máximo.
 */
function motoclub_mapa_nivel(int $valor, int $maximo): int
{
    return $valor <= 0 || $maximo <= 0 ? 0 : max(1, min(4, (int) ceil($valor / $maximo * 4)));
}

/**
 * Rangos de la leyenda: nivel => «1», «2–3»… (solo niveles que pueden aparecer).
 *
 * @return array<int,string>
 */
function motoclub_mapa_leyenda(int $maximo): array
{
    $rangos = [];
    for ($v = 1; $v <= $maximo; $v++) {
        $rangos[motoclub_mapa_nivel($v, $maximo)][] = $v;
    }
    return array_map(static fn (array $vs): string => count($vs) === 1 ? (string) $vs[0] : $vs[0] . '–' . end($vs), $rangos);
}

/**
 * Mapa de México por estados (SVG en línea, sin servicios externos): cada
 * estado es un enlace que filtra el directorio y su color indica cuántos
 * clubes tiene. La lista de estados bajo el mapa da la misma información en texto.
 *
 * @param array<string,int> $conteo  de motoclub_directorio_por_estado()
 * @param callable(string):string $enlace  estado => URL
 */
function motoclub_mapa_svg(array $conteo, string $seleccionado, callable $enlace, string $titulo = 'Mapa de motoclubs por estado', array $sustantivo = ['motoclub', 'motoclubs']): string
{
    static $mapa = null;
    $mapa ??= require RAIZ . '/includes/datos/mexico_estados.php';
    $maximo = $conteo === [] ? 0 : max($conteo);
    $html = '<svg class="mapa-mexico" viewBox="0 0 ' . (int) $mapa['ancho'] . ' ' . (int) $mapa['alto'] . '" role="group" aria-label="' . e($titulo) . '" data-mapa>';
    foreach ($mapa['estados'] as $estado => $d) {
        $n = $conteo[$estado] ?? 0;
        $texto = $estado . ': ' . ($n === 0 ? 'sin ' . $sustantivo[1] : $n . ' ' . $sustantivo[$n === 1 ? 0 : 1]);
        $clase = 'mapa-estado mapa-nivel-' . motoclub_mapa_nivel($n, $maximo) . ($estado === $seleccionado ? ' seleccionado' : '');
        $html .= '<a href="' . e($enlace($estado)) . '" aria-label="' . e($texto) . '"' . ($estado === $seleccionado ? ' aria-current="true"' : '') . '>'
            . '<path class="' . $clase . '" d="' . e($d) . '" data-tip="' . e($texto) . '"></path></a>';
    }
    return $html . '</svg>';
}

/**
 * Clubes por país (sede principal) con los mismos filtros, salvo país y estado.
 *
 * @return array<string,int> código ISO => clubes (solo países con al menos uno)
 */
function motoclub_directorio_por_pais(array $filtros): array
{
    [$condicion, $params] = motoclub_directorio_condicion($filtros, false, false);
    $st = db()->prepare('SELECT m.pais, COUNT(*) c FROM motoclubs m' . $condicion . ' GROUP BY m.pais');
    $st->execute($params);
    $conteo = [];
    foreach ($st->fetchAll() as $f) {
        $conteo[(string) $f['pais']] = (int) $f['c'];
    }
    return $conteo;
}

/**
 * Mapa del mundo por país (SVG en línea, sin servicios externos). Igual que el
 * de México: cada país es un enlace, el color indica cuántos clubes tiene y los
 * países muy pequeños llevan además un punto para poder elegirlos.
 *
 * @param array<string,int> $conteo  de motoclub_directorio_por_pais()
 * @param callable(string):string $enlace  código ISO => URL
 */
function motoclub_mapa_mundo_svg(array $conteo, string $seleccionado, callable $enlace, string $titulo = 'Mapa de motoclubs por país'): string
{
    static $mapa = null;
    $mapa ??= require RAIZ . '/includes/datos/mundo_paises.php';
    $maximo = $conteo === [] ? 0 : max($conteo);
    $html = '<svg class="mapa-mexico mapa-mundo" viewBox="0 0 ' . (int) $mapa['ancho'] . ' ' . (int) $mapa['alto'] . '" role="group" aria-label="' . e($titulo) . '" data-mapa>';
    $puntos = '';
    foreach ($mapa['paises'] as $iso => $p) {
        $n = $conteo[$iso] ?? 0;
        $texto = $p['nombre'] . ': ' . ($n === 0 ? 'sin motoclubs' : $n . ' motoclub' . ($n === 1 ? '' : 's'));
        $clase = 'mapa-estado mapa-nivel-' . motoclub_mapa_nivel($n, $maximo) . ($iso === $seleccionado ? ' seleccionado' : '');
        $abre = '<a href="' . e($enlace($iso)) . '" aria-label="' . e($texto) . '"' . ($iso === $seleccionado ? ' aria-current="true"' : '') . '>';
        if ($p['d'] !== '') {
            $html .= $abre . '<path class="' . $clase . '" d="' . e($p['d']) . '" data-tip="' . e($texto) . '"></path></a>';
        }
        // Países diminutos: solo se dibuja el punto si tienen clubes (si no, saturarían el mapa).
        if ($p['chico'] && $n > 0) {
            $puntos .= $abre . '<circle class="' . $clase . ' mapa-punto" cx="' . $p['centro'][0] . '" cy="' . $p['centro'][1] . '" r="4" data-tip="' . e($texto) . '"></circle></a>';
        }
    }
    return $html . $puntos . '</svg>';
}

/** Leyenda del mapa (sin clubes + niveles con sus rangos). */
function motoclub_mapa_leyenda_html(array $conteo, array $sustantivo = ['motoclub', 'motoclubs']): string
{
    $maximo = $conteo === [] ? 0 : max($conteo);
    $html = '<ul class="mapa-leyenda" aria-label="Leyenda: ' . e($sustantivo[1]) . ' por estado"><li><span class="mapa-muestra mapa-nivel-0"></span>Sin ' . e($sustantivo[1]) . '</li>';
    foreach (motoclub_mapa_leyenda($maximo) as $nivel => $rango) {
        $html .= '<li><span class="mapa-muestra mapa-nivel-' . $nivel . '"></span>' . e($rango) . ' ' . e($sustantivo[$rango === '1' ? 0 : 1]) . '</li>';
    }
    return $html . '</ul>';
}

/** Casillas de un catálogo (estilos o enfoques). */
function motoclub_casillas_html(string $nombre, array $catalogo, string $guardado): string
{
    $marcadas = $guardado === '' ? [] : explode(',', $guardado);
    $html = '';
    foreach ($catalogo as $clave => $etiqueta) {
        $html .= '<label class="casilla"><input type="checkbox" name="' . e($nombre) . '[]" value="' . e($clave) . '"'
            . (in_array($clave, $marcadas, true) ? ' checked' : '') . '> ' . e($etiqueta) . '</label>';
    }
    return '<div class="casillas-rejilla">' . $html . '</div>';
}

/** Lienzo del QR de la ficha y sus acciones (lo dibuja app.js; requiere QR_CDN en pagina_fin()). */
function motoclub_qr_html(array $club, int $lado = 220): string
{
    $url = motoclub_ficha_url($club);
    if ($url === '') {
        return '';
    }
    $id = 'qr_club_' . (int) $club['id'];
    $archivo = 'QR_' . $club['slug'] . '.png';
    return '<div class="club-qr">'
        . '<div class="qr"><canvas id="' . e($id) . '" data-qr="' . e($url) . '" width="' . $lado . '" height="' . $lado . '" role="img" aria-label="Código QR de la ficha de ' . e($club['nombre']) . '"></canvas></div>'
        . '<div class="club-qr-acciones">'
        . '<a class="boton boton-secundario" href="#" data-qr-descargar="' . e($id) . '" download="' . e($archivo) . '">' . icono('descargar') . ' Descargar QR</a>'
        . '<button type="button" class="boton boton-secundario" data-copiar="' . e($url) . '">Copiar liga</button>'
        . '</div></div>';
}

/**
 * Cifras públicas de la portada: integrantes activos de clubes activos y parches otorgados
 * (solo conteos, sin nombres).
 *
 * @return array{integrantes:int,parches:int}
 */
function motoclub_cifras_portada(): array
{
    $integrantes = (int) db()->query("SELECT COUNT(*) FROM integrantes i JOIN motoclubs m ON m.id = i.motoclub_id AND m.eliminado = 0 AND m.estatus = 'activo'
        WHERE i.eliminado = 0 AND i.estatus = 'activo'")->fetchColumn();
    $parches = (int) db()->query("SELECT COUNT(*) FROM insignias_otorgadas o JOIN motoclubs m ON m.id = o.motoclub_id AND m.eliminado = 0 AND m.estatus = 'activo'
        WHERE o.eliminado = 0")->fetchColumn();
    return ['integrantes' => $integrantes, 'parches' => $parches];
}
