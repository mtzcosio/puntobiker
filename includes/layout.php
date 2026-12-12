<?php
declare(strict_types=1);

/*
 * Layout: cabeceras de seguridad, inicio/fin de página, menú según permisos,
 * iconos, avisos, paginación y páginas de error.
 */

/** CDN permitidos en la CSP (solo front). */
const LAYOUT_CDN_SCRIPTS = ['https://cdnjs.cloudflare.com'];

/** Generador de QR (2FA y ficha del club): se dibuja en el navegador; pásalo a pagina_fin(). */
const QR_CDN = [
    'src' => 'https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js',
    'integrity' => 'sha384-mZT2gIty7ZDdOGkxfP6joZcYdMW1Jvj9dRlfpTmaJAKKXTqzygtB22k7FLe+KZC1',
];

/** Hojas de estilo de CDN permitidas en la CSP. */
const LAYOUT_CDN_ESTILOS = ['https://cdnjs.cloudflare.com'];

/** Teselas del mapa libre (OpenStreetMap): únicas imágenes externas admitidas. */
const LAYOUT_MAPA_TESELAS = 'https://tile.openstreetmap.org';

/** Leaflet 1.9.4 (mapa de la ruta de los retos): script para pagina_fin(), estilos para pagina_inicio(['estilos' => ...]). */
const LEAFLET_CDN = [
    'src' => 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js',
    'integrity' => 'sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH',
];
const LEAFLET_CSS = [
    'href' => 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css',
    'integrity' => 'sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H',
];


/** Nonce de la CSP para esta petición. */
function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= base64_encode(random_bytes(18));
}

/** Cabeceras de seguridad. $privada = página con sesión (no se guarda en caché). */
function cabeceras_enviar(bool $privada = true): void
{
    if (headers_sent()) {
        return;
    }
    $nonce = csp_nonce();
    $csp = [
        "default-src 'self'",
        "script-src 'self' 'nonce-{$nonce}' " . implode(' ', LAYOUT_CDN_SCRIPTS),
        "style-src 'self' 'nonce-{$nonce}' " . implode(' ', LAYOUT_CDN_ESTILOS),
        "img-src 'self' data: " . LAYOUT_MAPA_TESELAS,
        "font-src 'self'",
        "connect-src 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
        "base-uri 'self'",
        "object-src 'none'",
    ];
    if (es_https()) {
        $csp[] = 'upgrade-insecure-requests';
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header('Content-Security-Policy: ' . implode('; ', $csp));
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Content-Type: text/html; charset=UTF-8');
    if ($privada) {
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
    }
}

/**
 * Redes sociales => icono genérico (no se dibujan logotipos de marca). La red siempre
 * se nombra en texto o en aria-label junto al icono.
 */
const ICONO_ALIAS = [
    'instagram' => 'camara', 'facebook' => 'pulgar', 'tiktok' => 'nota', 'youtube' => 'video',
    'x' => 'chat', 'threads' => 'conversacion', 'sitio_web' => 'globo',
];

/** Icono SVG en línea (sin dependencias externas). */
function icono(string $nombre, string $clase = 'icono'): string
{
    return '<svg class="' . e($clase) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . icono_trazo($nombre) . '</svg>';
}

/** Trazos SVG (viewBox 0 0 24 24) de un icono; el de «info» si no existe. */
function icono_trazo(string $nombre): string
{
    static $trazos = [
        'inicio' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'bandera' => '<path d="M5 21V3.5"/><path d="M5 4h12.5l-2.5 4.5 2.5 4.5H5"/>',
        'usuarios' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 010 7"/><path d="M18 14.8c2 .7 3.2 2.5 3.5 5.2"/>',
        'usuario' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4.2 4.1-6.5 8-6.5s7 2.3 8 6.5"/>',
        'escudo' => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'lista' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
        'pantalla' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        'engrane' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1L7 17M17 7l2.1-2.1"/>',
        'salir' => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>',
        'sol' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'luna' => '<path d="M20 14.5A8 8 0 019.5 4 8 8 0 1020 14.5z"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'alerta' => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.5"/>',
        'exito' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        'error' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
        'llave' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>',
        'correo' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'moto' => '<circle cx="5" cy="17" r="3.2"/><circle cx="19" cy="17" r="3.2"/><path d="M6.5 10.5h4l1.2-1.6h3.6l-.8 3.1H7.6z" fill="currentColor"/><rect x="9.2" y="12.6" width="4.6" height="3.4" rx=".6"/><path d="M5 17l4.2-1.6M9 17.6h5.2M15.6 7.4l3.4 9.6M14.2 7.2h3"/>',
        'descargar' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'telefono' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
        'whatsapp' => '<path d="M3.5 20.5l1.3-4.6A8.5 8.5 0 1112 20.5a8.4 8.4 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.6-2-1-1 .9a4.5 4.5 0 01-2.3-2.3l.9-1-1-2z"/>',
        'compartir' => '<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.2 10.8l7.6-4.1M8.2 13.2l7.6 4.1"/>',
        'calendario' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'basura' => '<path d="M4 7h16M9.5 7V4.5h5V7"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v5.5M14 11v5.5"/>',
        // Genéricos para redes sociales (sin logotipos de marca): ver ICONO_ALIAS.
        'camara' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8.5 7l1.5-2.5h4L15.5 7"/><circle cx="12" cy="13.5" r="3.5"/>',
        'video' => '<rect x="3" y="4.5" width="18" height="12.5" rx="2"/><path d="M10.5 8.2v5.1l4.3-2.55z"/><path d="M8 20.5h8"/>',
        'nota' => '<path d="M9 18V5.5l10-2.5v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="16" r="2.5"/>',
        'chat' => '<path d="M4 4.5h16v11.5H9.5L4 20.5z"/><path d="M8 8.5h8M8 12h5"/>',
        'conversacion' => '<path d="M3 3.5h12.5V12H8l-5 4z"/><path d="M15.5 8H21v9.5h-1.5V21l-4-3.5H9.5V15"/>',
        'pulgar' => '<path d="M3.5 11h3.5v9H3.5z"/><path d="M7 11l3.8-7c1.7 0 2.7 1.3 2.2 3l-.9 3h5.9a2 2 0 012 2.3l-1.1 6A2.2 2.2 0 0116.7 20H7"/>',
        'enlace' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7L11.8 6.5"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1.2-1.2"/>',
        'avion' => '<path d="M21 3L3 10.5l7 2.5 2.5 7.5z"/><path d="M10 13L21 3"/>',
        'ruta' => '<circle cx="6" cy="18.5" r="2"/><circle cx="18" cy="5.5" r="2"/><path d="M8 18.5h8a3.5 3.5 0 000-7H8a3.5 3.5 0 010-7h8"/>',
        'globo' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.8 5.6 3.8 9s-1.2 6.4-3.8 9c-2.6-2.6-3.8-5.6-3.8-9S9.4 5.6 12 3z"/>',
        'ubicacion' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'reloj' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'subir' => '<path d="M12 16V5M7 10l5-5 5 5M5 20h14"/>',
        'carpeta' => '<path d="M3 6.5A1.5 1.5 0 014.5 5H9l2 2.5h8.5A1.5 1.5 0 0121 9v9.5a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 18.5z"/>',
        'documento' => '<path d="M14 3H6.5A1.5 1.5 0 005 4.5v15A1.5 1.5 0 006.5 21h11a1.5 1.5 0 001.5-1.5V8z"/><path d="M14 3v5h5M8.5 13h7M8.5 16.5h7"/>',
        'flecha' => '<path d="M9 6l6 6-6 6"/>',
        'corazon' => '<path d="M12 20s-7.5-4.6-9-9.3C1.9 7.3 4.2 4.5 7.2 4.5c2 0 3.6 1.1 4.8 2.9 1.2-1.8 2.8-2.9 4.8-2.9 3 0 5.3 2.8 4.2 6.2C19.5 15.4 12 20 12 20z"/><path d="M6.5 11.5h3l1.5-2.5 2 5 1.5-2.5h3"/>',
        'qr' => '<rect x="3.5" y="3.5" width="6.5" height="6.5"/><rect x="14" y="3.5" width="6.5" height="6.5"/><rect x="3.5" y="14" width="6.5" height="6.5"/><path d="M14 14h2.5v2.5H14zM18 18h2.5v2.5H18zM14 18.5v2M18.5 14h2"/>',
        'mas' => '<path d="M12 5v14M5 12h14"/>',
        'editar' => '<path d="M4 20h4L19 9a2.8 2.8 0 00-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'ojo' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'trofeo' => '<path d="M7.5 4h9v5a4.5 4.5 0 01-9 0z"/><path d="M7.5 6H4.5a3 3 0 003 4M16.5 6h3a3 3 0 01-3 4M12 13.5V17M8.5 20.5h7M9.5 17h5v3.5h-5z"/>',
        'medalla' => '<path d="M8 3l2.5 6M16 3l-2.5 6"/><circle cx="12" cy="15" r="5.5"/><path d="M12 12.3l.9 1.8 2 .3-1.45 1.4.35 2-1.8-.95-1.8.95.35-2-1.45-1.4 2-.3z"/>',
        'estrella' => '<path d="M12 3.5l2.6 5.3 5.9.9-4.25 4.1 1 5.8L12 16.9l-5.25 2.7 1-5.8L3.5 9.7l5.9-.9z"/>',
        'montana' => '<path d="M2.5 19.5l6.5-11 4 6.5 2.5-3.5 6 8z"/><path d="M7.2 11.6l1.8 1.4 1.6-1.6"/>',
        'llama' => '<path d="M12 21a6.5 6.5 0 006.5-6.5c0-4-3-6.5-4-10-2 1.5-3 3.5-3 5.5-1-.8-1.6-2-1.8-3C7.4 9 5.5 11.4 5.5 14.5A6.5 6.5 0 0012 21z"/><path d="M12 21a2.8 2.8 0 01-2.8-2.8c0-1.8 1.5-2.7 2.8-4.7 1.3 2 2.8 2.9 2.8 4.7A2.8 2.8 0 0112 21z"/>',
        'casco' => '<path d="M3.5 16.5a8.5 8.5 0 0117 0v2h-17z"/><path d="M11 9.5h9.2M3.5 14.5h6.5"/>',
    ];
    return $trazos[ICONO_ALIAS[$nombre] ?? $nombre] ?? $trazos['info'];
}

/** Caja de aviso. $tipo: exito | error | aviso | info */
function aviso(string $tipo, string $texto): string
{
    $tipo = in_array($tipo, ['exito', 'error', 'aviso', 'info'], true) ? $tipo : 'info';
    $iconos = ['exito' => 'exito', 'error' => 'error', 'aviso' => 'alerta', 'info' => 'info'];
    return '<div class="aviso aviso-' . $tipo . '" role="' . ($tipo === 'error' ? 'alert' : 'status') . '">'
        . icono($iconos[$tipo]) . '<span>' . e($texto) . '</span></div>';
}

/**
 * Bloque «Eliminar» de una página de detalle de la administración: explica qué pasa
 * y pide escribir ELIMINAR (además del confirm del navegador). El endpoint debe
 * comprobarlo con validar_confirmacion_eliminar($_POST['confirmar']).
 *
 * @param list<string> $consecuencias  qué se borra o cambia (texto plano)
 */
function bloque_eliminar(string $accionUrl, int $id, string $que, string $nombre, array $consecuencias, string $accion = 'eliminar'): string
{
    $campo = 'confirmar_eliminar_' . $id;
    $html = '<section class="bloque bloque-eliminar" aria-labelledby="t-eliminar">'
        . '<h2 id="t-eliminar">Eliminar ' . e($que) . '</h2>';
    if ($consecuencias !== []) {
        $html .= '<ul class="eliminar-consecuencias">';
        foreach ($consecuencias as $c) {
            $html .= '<li>' . e($c) . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= '<p class="texto-suave">No se puede deshacer desde el portal. Queda en la bitácora de auditoría.</p>'
        . '<form method="post" action="' . e($accionUrl) . '" class="formulario formulario-en-linea" data-confirmar="' . e('¿Eliminar «' . $nombre . '»? No se puede deshacer.') . '">'
        . csrf_campo()
        . '<input type="hidden" name="accion" value="' . e($accion) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<div class="campo"><label for="' . $campo . '">Escribe ' . VALIDAR_PALABRA_ELIMINAR . ' para confirmar</label>'
        . '<input id="' . $campo . '" type="text" name="confirmar" required autocomplete="off" spellcheck="false" maxlength="20" pattern="\\s*[Ee][Ll][Ii][Mm][Ii][Nn][Aa][Rr]\\s*"></div>'
        . '<button type="submit" class="boton boton-peligro">' . icono('basura') . ' Eliminar ' . e($que) . '</button>'
        . '</form></section>';
    return $html;
}

/**
 * Opciones del menú. Cada una: clave, etiqueta, ruta, icono, permiso.
 *
 * @return list<array{0:string,1:string,2:string,3:string,4:string}>
 */
function menu_opciones(string $zona): array
{
    if ($zona === 'admin') {
        return [
            ['resumen', 'Resumen', 'admin/index.php', 'inicio', 'panel.ver'],
            ['usuarios', 'Usuarios', 'admin/usuarios.php', 'usuarios', 'usuarios.ver'],
            ['motoclubs', 'Motoclubs', 'admin/motoclubs.php', 'bandera', 'motoclubs.gestionar'],
            ['retos', 'Eventos y retos', 'admin/retos.php', 'trofeo', 'retos.gestionar'],
            ['insignias', 'Parches e insignias', 'admin/insignias.php', 'medalla', 'retos.gestionar'],
            ['roles', 'Roles y permisos', 'admin/roles.php', 'escudo', 'roles.ver'],
            ['archivos', 'Archivos', 'admin/archivos.php', 'carpeta', 'archivos.ver'],
            ['auditoria', 'Auditoría', 'admin/auditoria.php', 'lista', 'auditoria.ver'],
            ['sesiones', 'Sesiones', 'admin/sesiones.php', 'pantalla', 'panel.ver'],
            ['configuracion', 'Configuración', 'admin/configuracion.php', 'engrane', 'configuracion.ver'],
            ['perfil', 'Mi perfil', 'admin/perfil.php', 'usuario', ''],
        ];
    }
    return [
        ['inicio', 'Inicio', 'app/index.php', 'inicio', ''],
        ['motoclub', 'Mi motoclub', 'app/motoclub.php', 'bandera', ''],
        ['mi_expediente', 'Mi expediente', 'app/mi_expediente.php', 'corazon', 'perfil.propio.editar'],
        ['mis_motos', 'Mis motos', 'app/mis_motos.php', 'moto', 'perfil.propio.editar'],
        ['ficha', 'Ficha del club', 'app/ficha.php', 'qr', 'club.editar'],
        ['integrantes', 'Integrantes', 'app/integrantes.php', 'usuarios', 'club.directorio.ver'],
        ['retos', 'Eventos y retos', 'app/retos.php', 'trofeo', 'retos.participar'],
        ['insignias', 'Parches', 'app/insignias.php', 'medalla', 'retos.participar'],
        ['perfil', 'Mi perfil', 'app/perfil.php', 'usuario', ''],
    ];
}

/** Opciones del menú que el usuario actual puede ver (por permiso y restricciones pendientes). */
function menu_visibles(string $zona): array
{
    $usuario = Auth::user();
    if ($usuario === null) {
        return [];
    }
    $restringido = Auth::restriccionPendiente($usuario) !== null;
    return array_values(array_filter(menu_opciones($zona), static fn (array $o): bool =>
        (!$restringido || $o[0] === 'perfil') && ($o[4] === '' || Auth::tienePermiso($o[4]))));
}

/** Número de sección «01», «02»… de la opción actual del menú (para la barra y el lateral). */
function menu_indice(string $zona, string $actual): string
{
    foreach (menu_visibles($zona) as $i => $opcion) {
        if ($opcion[0] === $actual) {
            return str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        }
    }
    return '00';
}

function menu_html(string $zona, string $actual): string
{
    $usuario = Auth::user();
    if ($usuario === null) {
        return '';
    }
    $restringido = Auth::restriccionPendiente($usuario) !== null;
    $html = '<nav class="menu" aria-label="Menú principal"><ul>';
    foreach (menu_visibles($zona) as [$clave, $etiqueta, $ruta, $ico]) {
        $activo = $clave === $actual;
        $html .= '<li><a href="' . e(url($ruta)) . '"' . ($activo ? ' class="activo" aria-current="page"' : '') . '>'
            . icono($ico) . '<span>' . e($etiqueta) . '</span></a></li>';
    }
    if ($zona === 'admin' && !$restringido) {
        $html .= '<li class="menu-separador"><a href="' . e(url('app/index.php')) . '">' . icono('moto') . '<span>Ir a la aplicación</span></a></li>';
    } elseif ($zona === 'app' && (int) $usuario['es_admin'] === 1) {
        $html .= '<li class="menu-separador"><a href="' . e(url('admin/index.php')) . '">' . icono('escudo') . '<span>Panel de administración</span></a></li>';
    }
    $html .= '</ul></nav>';
    return $html;
}

/** Color primario por defecto del diseño (naranja de la plantilla). */
const TEMA_PRIMARIO_DEFECTO = '#ff5500';

/** Luminancia relativa WCAG de un color #rrggbb. */
function tema_luminancia(string $hex): float
{
    $canales = array_map(static function (string $par): float {
        $c = hexdec($par) / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($hex, 1, 6), 2));
    return 0.2126 * $canales[0] + 0.7152 * $canales[1] + 0.0722 * $canales[2];
}

/** Texto legible sobre el color dado: blanco u oscuro, el de mayor contraste. */
function tema_texto_sobre(string $hex): string
{
    $l = tema_luminancia($hex);
    $contrasteBlanco = 1.05 / ($l + 0.05);
    $contrasteOscuro = ($l + 0.05) / (tema_luminancia('#111215') + 0.05);
    return $contrasteBlanco >= $contrasteOscuro ? '#ffffff' : '#111215';
}

/** Variables CSS del tema desde la configuración (colores validados). */
function tema_css(): string
{
    $primario = validar_color(configuracion_valor_seguro('tema.color_primario', TEMA_PRIMARIO_DEFECTO)) ?? TEMA_PRIMARIO_DEFECTO;
    $acento = validar_color(configuracion_valor_seguro('tema.color_acento', '#0f766e')) ?? '#0f766e';
    return ':root{--primario:' . $primario . ';--acento:' . $acento . ';--sobre-primario:' . tema_texto_sobre($primario) . ';}';
}

function portal_nombre(): string
{
    return configuracion_valor_seguro('portal.nombre', 'Puntobiker');
}

/** Bloque de marca (caja con el color primario): subtítulo, logo opcional y nombre del portal. */
function marca_html(string $subtitulo, string $ruta = 'index.php'): string
{
    $logo = configuracion_valor_seguro('portal.logo');
    $logoHtml = ($logo !== '' && archivo_ruta($logo) !== null)
        ? '<img class="marca-logo" src="' . e(archivo_url($logo)) . '" alt="">'
        : '';
    return '<a class="marca-caja" href="' . e(url($ruta)) . '">'
        . $logoHtml
        . '<span class="marca-sub">' . e($subtitulo) . '</span>'
        . '<span class="marca-nombre">' . e(portal_nombre()) . '</span></a>';
}

/** Favicon predeterminado: la moto del portal en blanco sobre el color primario del tema. */
function favicon_svg(): string
{
    $primario = validar_color(configuracion_valor_seguro('tema.color_primario', TEMA_PRIMARIO_DEFECTO)) ?? TEMA_PRIMARIO_DEFECTO;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
        . '<rect width="32" height="32" rx="7" fill="' . $primario . '"/>'
        . '<g transform="translate(4 3)" color="#fff" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'
        . '<circle cx="5" cy="17" r="3.2"/><circle cx="19" cy="17" r="3.2"/><path d="M6.5 10.5h4l1.2-1.6h3.6l-.8 3.1H7.6z" fill="currentColor"/><rect x="9.2" y="12.6" width="4.6" height="3.4" rx=".6"/><path d="M5 17l4.2-1.6M9 17.6h5.2M15.6 7.4l3.4 9.6M14.2 7.2h3"/>'
        . '</g></svg>';
}

/** Nombre del favicon subido si es válido y existe; '' para usar el predeterminado. */
function favicon_archivo(): string
{
    $nombre = configuracion_valor_seguro('portal.favicon');
    return ($nombre !== '' && archivo_ruta($nombre) !== null) ? $nombre : '';
}

/** Etiquetas <link> del favicon para el <head>. */
function favicon_html(): string
{
    $archivo = favicon_archivo();
    if ($archivo !== '') {
        $href = e(archivo_url($archivo));
        return '<link rel="icon" type="image/png" sizes="' . ARCHIVOS_FAVICON_LADO . 'x' . ARCHIVOS_FAVICON_LADO . '" href="' . $href . '">' . "\n"
            . '<link rel="apple-touch-icon" href="' . $href . '">';
    }
    return '<link rel="icon" type="image/svg+xml" href="' . e('data:image/svg+xml,' . rawurlencode(favicon_svg())) . '">';
}

/**
 * Abre la página.
 *
 * @param array{zona?:string,actual?:string,privada?:bool,indexar?:bool} $opciones  indexar = false pone noindex en una página pública
 */
function pagina_inicio(string $titulo, array $opciones = []): void
{
    $zona = in_array($opciones['zona'] ?? '', ['admin', 'app'], true) ? $opciones['zona'] : 'publica';
    layout_zona($zona);
    $actual = $opciones['actual'] ?? '';
    $privada = $opciones['privada'] ?? ($zona !== 'publica');
    cabeceras_enviar($privada);
    $nonce = csp_nonce();
    $portal = portal_nombre();
    $modo = in_array(configuracion_valor_seguro('tema.modo'), ['claro', 'oscuro'], true) ? configuracion_valor_seguro('tema.modo') : 'auto';
    ?>
<!DOCTYPE html>
<html lang="es" data-tema-defecto="<?= e($modo) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="<?= $zona === 'publica' && ($opciones['indexar'] ?? true) ? 'index,follow' : 'noindex,nofollow' ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($titulo) ?> · <?= e($portal) ?></title>
<?= favicon_html() ?>
<?php foreach ($opciones['estilos'] ?? [] as $hoja): ?>
<link rel="stylesheet" href="<?= e($hoja['href']) ?>" integrity="<?= e($hoja['integrity']) ?>" crossorigin="anonymous" referrerpolicy="no-referrer">
<?php endforeach; ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<style nonce="<?= e($nonce) ?>"><?= tema_css() ?></style>
<script nonce="<?= e($nonce) ?>">(function(){var t=localStorage.getItem('pb_tema')||document.documentElement.getAttribute('data-tema-defecto');if(t==='auto'||!t){t=window.matchMedia('(prefers-color-scheme: dark)').matches?'oscuro':'claro';}document.documentElement.setAttribute('data-tema',t);})();</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="zona-<?= e($zona) ?>">
<a class="saltar" href="#contenido">Saltar al contenido</a>
<?php if ($zona === 'publica'): ?>
<?php
    try {
        $visitante = Auth::user();
        $registroAbierto = configuracion_valor('portal.registro_abierto', '1') === '1';
    } catch (Throwable) {
        // Páginas de error con la BD caída: cabecera mínima.
        $visitante = null;
        $registroAbierto = false;
    }
    $pagina = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $enlaces = [['index.php', 'Inicio'], ['directorio.php', 'Motoclubs'], ['eventos.php', 'Eventos y retos'], ['contacto.php', 'Contacto']];
    ?>
<div class="portal">
<header class="topbar">
    <?= marca_html('Portal') ?>
    <nav class="nav-principal" aria-label="Secciones del portal">
        <?php foreach ($enlaces as [$ruta, $texto]): ?>
            <a class="nav-enlace<?= $pagina === $ruta ? ' activo' : '' ?>" href="<?= e(url($ruta)) ?>"<?= $pagina === $ruta ? ' aria-current="page"' : '' ?>><?= e($texto) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="topbar-acciones">
        <button type="button" class="boton-icono" data-alternar-tema aria-label="Cambiar tema"><?= icono('luna', 'icono solo-claro') ?><?= icono('sol', 'icono solo-oscuro') ?></button>
        <?php if ($visitante !== null): ?>
            <a class="boton" href="<?= e(url(Auth::rutaInicio($visitante))) ?>">Mi panel <?= icono('flecha') ?></a>
        <?php else: ?>
            <?php if ($registroAbierto && $pagina !== 'registro.php'): ?>
                <a class="boton boton-secundario" href="<?= e(url('registro.php')) ?>">Crear cuenta</a>
            <?php endif; ?>
            <?php if ($pagina !== 'login.php'): ?>
                <a class="boton" href="<?= e(url('login.php')) ?>">Entrar <?= icono('flecha') ?></a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</header>
<main id="contenido" class="contenido-publico">
<?php else: ?>
<?php $usuario = Auth::user(); ?>
<div class="estructura">
    <aside class="lateral" id="lateral">
        <?= marca_html($zona === 'admin' ? 'Administración' : 'Mi cuenta', $zona === 'admin' ? 'admin/index.php' : 'app/index.php') ?>
        <div class="lateral-encabezado">
            <span class="lateral-etiqueta"><?= $zona === 'admin' ? 'Panel de<br>administración' : 'Panel del<br>integrante' ?></span>
            <span class="indice-grande" aria-hidden="true"><?= e(menu_indice($zona, $actual)) ?></span>
        </div>
        <?= menu_html($zona, $actual) ?>
        <div class="lateral-pie">
            <?php if ($usuario): ?>
            <div class="lateral-usuario">
                <strong title="<?= e($usuario['nombre']) ?>"><?= e($usuario['nombre']) ?></strong>
                <small><?= e($usuario['rol_nombre']) ?></small>
            </div>
            <?php endif; ?>
            <form method="post" action="<?= e(url('auth/logout.php')) ?>">
                <?= csrf_campo() ?>
                <button type="submit" class="boton boton-secundario boton-bloque"><?= icono('salir') ?><span>Cerrar sesión</span></button>
            </form>
        </div>
    </aside>
    <div class="principal">
        <header class="barra">
            <button type="button" class="boton-icono menu-movil" data-alternar-menu aria-controls="lateral" aria-expanded="false" aria-label="Abrir menú"><?= icono('menu') ?></button>
            <div class="barra-titulo">
                <span class="paso" aria-hidden="true"><?= e(menu_indice($zona, $actual)) ?></span>
                <h1><?= e($titulo) ?></h1>
            </div>
            <button type="button" class="boton-icono" data-alternar-tema aria-label="Cambiar tema"><?= icono('luna', 'icono solo-claro') ?><?= icono('sol', 'icono solo-oscuro') ?></button>
        </header>
        <main id="contenido" class="contenido">
<?php endif; ?>
<?php foreach (flash_obtener() as $mensaje): ?>
<?= aviso($mensaje['tipo'], $mensaje['mensaje']) ?>
<?php endforeach; ?>
<?php
}

/** Cierra la página. $scripts: rutas de scripts externos permitidos por la CSP. */
function pagina_fin(array $scriptsExternos = []): void
{
    $nonce = csp_nonce();
    foreach ($scriptsExternos as $s) {
        $src = is_array($s) ? $s['src'] : $s;
        $sri = is_array($s) && isset($s['integrity']) ? ' integrity="' . e($s['integrity']) . '" crossorigin="anonymous"' : '';
        echo '<script nonce="' . e($nonce) . '" src="' . e($src) . '"' . $sri . ' referrerpolicy="no-referrer"></script>' . "\n";
    }
    if (layout_zona() === 'publica') {
        echo "</main>\n<footer class=\"pie-portal\">\n";
        try {
            // contacto_pie_html() trae su propio <footer>: aquí va anidado como sección del pie.
            echo str_replace(['<footer class="pie-publico">', '</footer>'], ['<div class="pie-publico">', '</div>'], contacto_pie_html());
        } catch (Throwable) {
            // Una página de error no debe fallar por el pie de contacto.
        }
        echo '<p class="pie-derechos">© ' . date('Y') . ' ' . e(portal_nombre()) . ' · Gestión integral para motoclubs</p>' . "\n</footer>\n</div>\n";
    } else {
        echo "</main>\n</div>\n</div>\n";
    }
    echo "</body>\n</html>\n";
}

/** Zona de la página en curso (la fija pagina_inicio). */
function layout_zona(?string $nueva = null): string
{
    static $zona = 'publica';
    if ($nueva !== null) {
        $zona = $nueva;
    }
    return $zona;
}

/** Lee configuración sin romper si la BD falla al pintar errores. */
function configuracion_valor_seguro(string $clave, string $porDefecto = ''): string
{
    try {
        return configuracion_valor($clave, $porDefecto);
    } catch (Throwable) {
        return $porDefecto;
    }
}

/** Paginación (enlaces GET conservando los filtros). */
function paginacion_html(int $pagina, int $total, int $porPagina, string $ruta, array $parametros): string
{
    $paginas = max(1, (int) ceil($total / $porPagina));
    if ($paginas <= 1) {
        return '<p class="texto-suave">' . $total . ' resultado(s)</p>';
    }
    $enlace = static function (int $p) use ($ruta, $parametros): string {
        return url($ruta) . '?' . http_build_query(array_merge($parametros, ['p' => $p]));
    };
    $html = '<nav class="paginacion" aria-label="Paginación"><span class="texto-suave">' . $total . ' resultado(s) · página ' . $pagina . ' de ' . $paginas . '</span><div>';
    if ($pagina > 1) {
        $html .= '<a class="boton boton-secundario boton-chico" href="' . e($enlace($pagina - 1)) . '">Anterior</a>';
    }
    if ($pagina < $paginas) {
        $html .= '<a class="boton boton-secundario boton-chico" href="' . e($enlace($pagina + 1)) . '">Siguiente</a>';
    }
    return $html . '</div></nav>';
}

/** Página de error propia (403, 404, 405, 500, 503). Termina la ejecución. */
function pagina_error(int $codigo, ?string $mensaje = null): never
{
    $textos = [
        403 => ['Acceso denegado', 'No tienes permiso para ver esta página.'],
        404 => ['Página no encontrada', 'La página que buscas no existe o se movió.'],
        405 => ['Método no permitido', 'Esta dirección no acepta ese tipo de petición.'],
        500 => ['Error del servidor', 'Ocurrió un error inesperado. Ya quedó registrado.'],
        503 => ['Servicio no disponible', 'Estamos teniendo un problema temporal. Intenta de nuevo en unos minutos.'],
    ];
    [$titulo, $texto] = $textos[$codigo] ?? $textos[500];
    if (!headers_sent()) {
        http_response_code($codigo);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    pagina_inicio($titulo, ['zona' => 'publica', 'privada' => true]);
    ?>
<section class="tarjeta tarjeta-centrada">
    <p class="codigo-error"><?= (int) $codigo ?></p>
    <h1><?= e($titulo) ?></h1>
    <p><?= e($mensaje ?? $texto) ?></p>
    <p><a class="boton" href="<?= e(url('index.php')) ?>">Ir al inicio</a></p>
</section>
<?php
    pagina_fin();
    exit;
}
