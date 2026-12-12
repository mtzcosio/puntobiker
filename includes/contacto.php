<?php
declare(strict_types=1);

/*
 * Información de contacto y atención a clientes (Admin → Configuración → Contacto).
 * Se guarda en la tabla configuracion con claves contacto.*. Todo es público:
 * se muestra en contacto.php y en el pie de las páginas públicas.
 *
 * Las URL de redes y mapa se RECONSTRUYEN desde una lista blanca de dominios
 * (nunca se guarda la URL tal cual la escribió el usuario): no hay forma de
 * colar javascript:, dominios parecidos ni redirecciones.
 */

const CONTACTO_CLAVES = [
    'contacto.correo', 'contacto.telefono', 'contacto.whatsapp', 'contacto.whatsapp_mensaje',
    'contacto.horario', 'contacto.domicilio', 'contacto.mapa_url',
    'contacto.instagram', 'contacto.facebook', 'contacto.tiktok',
];

/** Red => [nombre, dominios permitidos, URL base, patrón de usuario]. */
const CONTACTO_REDES = [
    'instagram' => ['Instagram', ['instagram.com', 'www.instagram.com'], 'https://www.instagram.com/', '/^[A-Za-z0-9._]{1,30}$/'],
    'facebook' => ['Facebook', ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'fb.com'], 'https://www.facebook.com/', '/^[A-Za-z0-9.\-]{5,80}$/'],
    'tiktok' => ['TikTok', ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com'], 'https://www.tiktok.com/@', '/^[A-Za-z0-9._]{2,24}$/'],
];

/** Dominios aceptados para el enlace del mapa. */
const CONTACTO_MAPAS = ['google.com', 'www.google.com', 'maps.google.com', 'goo.gl', 'maps.app.goo.gl', 'g.co', 'www.openstreetmap.org', 'openstreetmap.org'];

/**
 * Teléfono para mostrar: dígitos, espacios, +, guiones, puntos y paréntesis;
 * de 10 a 15 dígitos (opcional "ext. 123"). Devuelve el texto limpio o null.
 */
function contacto_normalizar_telefono(string $valor): ?string
{
    $valor = trim(preg_replace('/\s+/', ' ', $valor) ?? '');
    if (!preg_match('/^(\+?[0-9()\-. ]{7,25}?)(?: ?(?:ext\.?|extensión) ?(\d{1,5}))?$/iu', $valor, $m)) {
        return null;
    }
    $digitos = preg_replace('/\D/', '', $m[1]) ?? '';
    if (strlen($digitos) < 10 || strlen($digitos) > 15) {
        return null;
    }
    return trim($m[1]) . (isset($m[2]) && $m[2] !== '' ? ' ext. ' . $m[2] : '');
}

/** Enlace tel: (10 dígitos se asumen de México: +52). */
function contacto_enlace_telefono(string $telefono): string
{
    $principal = preg_split('/ ext\. /', $telefono)[0];
    $digitos = preg_replace('/\D/', '', $principal) ?? '';
    if ($digitos === '') {
        return '';
    }
    return 'tel:+' . (strlen($digitos) === 10 && !str_starts_with(trim($principal), '+') ? '52' . $digitos : $digitos);
}

/**
 * WhatsApp en formato internacional solo con dígitos (como lo pide wa.me).
 * 10 dígitos => México (52). "521" + 10 dígitos (formato antiguo) => "52" + 10.
 */
function contacto_normalizar_whatsapp(string $valor): ?string
{
    $digitos = preg_replace('/\D/', '', $valor) ?? '';
    if (preg_match('/[^0-9+()\-. ]/', trim($valor))) {
        return null;
    }
    if (strlen($digitos) === 10) {
        return '52' . $digitos;
    }
    if (strlen($digitos) === 13 && str_starts_with($digitos, '521')) {
        return '52' . substr($digitos, 3);
    }
    return (strlen($digitos) >= 11 && strlen($digitos) <= 15 && $digitos[0] !== '0') ? $digitos : null;
}

/** +52 55 1234 5678 para mostrar. */
function contacto_formato_whatsapp(string $digitos): string
{
    if (strlen($digitos) === 12 && str_starts_with($digitos, '52')) {
        return '+52 ' . substr($digitos, 2, 2) . ' ' . substr($digitos, 4, 4) . ' ' . substr($digitos, 8);
    }
    return '+' . $digitos;
}

function contacto_enlace_whatsapp(string $digitos, string $mensaje = ''): string
{
    return 'https://wa.me/' . $digitos . ($mensaje !== '' ? '?text=' . rawurlencode($mensaje) : '');
}

/**
 * Normaliza una red social: acepta URL, @usuario o usuario. Devuelve la URL
 * reconstruida (https, dominio canónico) o null si no es válida.
 */
function contacto_normalizar_red(string $red, string $valor): ?string
{
    if (!isset(CONTACTO_REDES[$red])) {
        return null;
    }
    [, $dominios, $base, $patronUsuario] = CONTACTO_REDES[$red];
    $valor = trim($valor);

    // @usuario o usuario
    $usuario = ltrim($valor, '@');
    if (!str_contains($valor, '/') && !str_contains($valor, ':')) {
        return preg_match($patronUsuario, $usuario) ? $base . $usuario . ($red === 'instagram' ? '/' : '') : null;
    }

    // URL: se analiza y se reconstruye.
    if (!preg_match('#^https?://#i', $valor)) {
        $valor = 'https://' . $valor;
    }
    $partes = parse_url($valor);
    $host = strtolower((string) ($partes['host'] ?? ''));
    if ($partes === false || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])
        || !in_array(strtolower((string) ($partes['scheme'] ?? '')), ['http', 'https'], true) || !in_array($host, $dominios, true)) {
        return null;
    }
    $ruta = trim((string) ($partes['path'] ?? ''), '/');
    if ($red === 'facebook' && $ruta === 'profile.php') {
        parse_str((string) ($partes['query'] ?? ''), $q);
        $id = (string) ($q['id'] ?? '');
        return ctype_digit($id) && strlen($id) <= 25 ? 'https://www.facebook.com/profile.php?id=' . $id : null;
    }
    $segmentos = $ruta === '' ? [] : explode('/', $ruta);
    if ($segmentos === [] || count($segmentos) > 3) {
        return null;
    }
    if ($red === 'tiktok') {
        $usuario = $segmentos[0];
        return str_starts_with($usuario, '@') && preg_match($patronUsuario, substr($usuario, 1)) ? $base . substr($usuario, 1) : null;
    }
    if ($red === 'facebook' && count($segmentos) >= 2 && in_array($segmentos[0], ['groups', 'pages'], true)) {
        foreach ($segmentos as $s) {
            if (!preg_match('/^[A-Za-z0-9.\-_]{1,80}$/', $s)) {
                return null;
            }
        }
        return $base . implode('/', $segmentos);
    }
    $usuario = $segmentos[0];
    return preg_match($patronUsuario, $usuario) && count($segmentos) === 1 ? $base . $usuario . ($red === 'instagram' ? '/' : '') : null;
}

/** Enlace de mapa: https y dominio de la lista. Se reconstruye sin usuario ni puerto. */
function contacto_normalizar_mapa(string $valor): ?string
{
    $partes = parse_url(trim($valor));
    if ($partes === false || strtolower((string) ($partes['scheme'] ?? '')) !== 'https' || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])) {
        return null;
    }
    $host = strtolower((string) ($partes['host'] ?? ''));
    $ruta = (string) ($partes['path'] ?? '/');
    if (!in_array($host, CONTACTO_MAPAS, true) || ($host === 'google.com' || $host === 'www.google.com') && !str_starts_with($ruta, '/maps')) {
        return null;
    }
    if (preg_match('/[\s"<>\\\\]/', $ruta . ($partes['query'] ?? ''))) {
        return null;
    }
    $url = 'https://' . $host . $ruta . (isset($partes['query']) ? '?' . $partes['query'] : '');
    return strlen($url) <= 500 ? $url : null;
}

/**
 * Valida lo capturado en el formulario. Campos vacíos se permiten (no se muestran).
 *
 * @param array<string,string> $entrada  claves sin prefijo: correo, telefono, whatsapp...
 * @return array{ok:bool,valores?:array<string,string>,error?:string}
 */
function contacto_validar(array $entrada): array
{
    $v = static fn (string $c): string => trim((string) ($entrada[$c] ?? ''));
    $valores = [];
    $reglas = [
        'correo' => [static fn (string $x) => validar_email($x), 'Correo electrónico inválido.'],
        'telefono' => ['contacto_normalizar_telefono', 'Teléfono inválido: usa 10 dígitos (o lada internacional con +) y, si quieres, «ext. 123».'],
        'whatsapp' => ['contacto_normalizar_whatsapp', 'WhatsApp inválido: escribe 10 dígitos o el número con lada internacional.'],
        'whatsapp_mensaje' => [static fn (string $x) => validar_linea($x, 0, 200), 'El mensaje de WhatsApp admite hasta 200 caracteres en una línea.'],
        'horario' => [static fn (string $x) => validar_texto($x, 0, 400), 'El horario admite hasta 400 caracteres.'],
        'domicilio' => [static fn (string $x) => validar_texto($x, 0, 400), 'El domicilio admite hasta 400 caracteres.'],
        'mapa_url' => ['contacto_normalizar_mapa', 'El enlace del mapa debe ser de Google Maps u OpenStreetMap y empezar con https://.'],
    ];
    foreach (CONTACTO_REDES as $red => [$nombre]) {
        $reglas[$red] = [static fn (string $x) => contacto_normalizar_red($red, $x), "{$nombre}: escribe el enlace de tu perfil o tu @usuario."];
    }
    foreach ($reglas as $campo => [$validar, $error]) {
        $valor = str_replace(["\r\n", "\r"], "\n", $v($campo));
        if ($valor === '') {
            $valores['contacto.' . $campo] = '';
            continue;
        }
        $limpio = $validar($valor);
        if ($limpio === null) {
            return ['ok' => false, 'error' => $error];
        }
        $valores['contacto.' . $campo] = $limpio;
    }
    return ['ok' => true, 'valores' => $valores];
}

/** Datos guardados (sin el prefijo contacto.). Resiste una BD caída (páginas de error). */
function contacto_datos(): array
{
    $datos = [];
    foreach (CONTACTO_CLAVES as $clave) {
        $datos[substr($clave, 9)] = configuracion_valor_seguro($clave);
    }
    return $datos;
}

/** ¿Hay algo que mostrar? */
function contacto_hay_datos(?array $datos = null): bool
{
    $datos ??= contacto_datos();
    unset($datos['whatsapp_mensaje']);
    return array_filter($datos, static fn (string $x): bool => $x !== '') !== [];
}

/** Enlaces de redes configuradas: [red => [nombre, url]]. */
function contacto_redes(?array $datos = null): array
{
    $datos ??= contacto_datos();
    $redes = [];
    foreach (CONTACTO_REDES as $red => [$nombre]) {
        // Se vuelve a validar al mostrar: un valor alterado en la BD no llega al HTML.
        $url = ($datos[$red] ?? '') !== '' ? contacto_normalizar_red($red, $datos[$red]) : null;
        if ($url !== null) {
            $redes[$red] = [$nombre, $url];
        }
    }
    return $redes;
}

/** Pie de las páginas públicas: correo, teléfono, WhatsApp, redes y documentos legales publicados. */
function contacto_pie_html(): string
{
    $d = contacto_datos();
    $hayContacto = contacto_hay_datos($d);
    $legales = function_exists('legal_enlaces') ? legal_enlaces() : [];
    if (!$hayContacto && $legales === []) {
        return '';
    }
    $html = '<footer class="pie-publico">';
    if ($hayContacto) {
        $html .= contacto_pie_items($d);
    }
    if ($legales !== []) {
        $html .= '<nav class="pie-legal" aria-label="Documentos legales">';
        foreach ($legales as [$nombre, $url]) {
            $html .= '<a href="' . e($url) . '">' . e($nombre) . '</a>';
        }
        $html .= '</nav>';
    }
    return $html . '</footer>';
}

/** Enlaces de contacto del pie. */
function contacto_pie_items(array $d): string
{
    $items = [];
    if ($d['correo'] !== '' && validar_email($d['correo']) !== null) {
        $items[] = '<a href="mailto:' . e($d['correo']) . '">' . icono('correo') . '<span>' . e($d['correo']) . '</span></a>';
    }
    if ($d['telefono'] !== '' && contacto_enlace_telefono($d['telefono']) !== '') {
        $items[] = '<a href="' . e(contacto_enlace_telefono($d['telefono'])) . '">' . icono('telefono') . '<span>' . e($d['telefono']) . '</span></a>';
    }
    if ($d['whatsapp'] !== '' && ctype_digit($d['whatsapp'])) {
        $items[] = '<a href="' . e(contacto_enlace_whatsapp($d['whatsapp'], $d['whatsapp_mensaje'])) . '" target="_blank" rel="noopener noreferrer">' . icono('whatsapp') . '<span>WhatsApp</span></a>';
    }
    foreach (contacto_redes($d) as $red => [$nombre, $url]) {
        $items[] = '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" aria-label="' . e($nombre) . '">' . icono($red) . '<span>' . e($nombre) . '</span></a>';
    }
    return '<nav aria-label="Contacto">' . implode('', $items)
        . '<a href="' . e(url('contacto.php')) . '">' . icono('info') . '<span>Contacto</span></a></nav>';
}
