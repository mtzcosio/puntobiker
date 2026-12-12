<?php
declare(strict_types=1);

/*
 * Envío de correos con plantillas {{var}}. Usa el cliente SMTP propio.
 * Sin SMTP configurado, el correo NO se envía y se deja constancia en el log
 * (solo destinatario y asunto: nunca el cuerpo, que puede llevar tokens).
 */

/** Quita saltos de línea y caracteres de control (inyección de encabezados). */
function correo_limpiar_cabecera(string $valor): string
{
    return trim(preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $valor) ?? '');
}

function correo_smtp_configurado(): bool
{
    return configuracion_valor('smtp.host') !== '' && configuracion_valor('smtp.remitente') !== '';
}

/**
 * Reemplaza {{var}}. En HTML los valores se escapan.
 * También acepta la forma %7B%7Bvar%7D%7D: al sanitizar una plantilla, DOM
 * codifica las llaves dentro de href="{{enlace}}" y el enlace quedaba vacío.
 */
function correo_renderizar(string $plantilla, array $variables, bool $html): string
{
    return preg_replace_callback('/(?:\{\{|%7B%7B)\s*([a-z_]+)\s*(?:\}\}|%7D%7D)/i', static function (array $m) use ($variables, $html): string {
        $valor = (string) ($variables[strtolower($m[1])] ?? '');
        return $html ? e($valor) : $valor;
    }, $plantilla) ?? $plantilla;
}

/**
 * Cuerpo HTML final de una plantilla: primero sustituye las variables (escapadas)
 * y después sanitiza, para que el enlace real también pase la validación de href.
 */
function correo_cuerpo_html(string $plantillaHtml, array $variables): string
{
    return sanitizar_html(correo_renderizar($plantillaHtml, $variables, true));
}

/**
 * Envía un correo con el diseño del portal. $html es el CUERPO (se envuelve con correo_maquetar());
 * $etiqueta es el texto de la insignia. Devuelve true si se entregó al servidor SMTP.
 */
function correo_enviar(string $para, string $asunto, string $html, string $etiqueta = 'Aviso'): bool
{
    $para = correo_limpiar_cabecera($para);
    $asunto = correo_limpiar_cabecera($asunto);
    if (validar_email($para) === null) {
        error_log('[correo] Destinatario inválido.');
        return false;
    }
    if (!correo_smtp_configurado()) {
        error_log('[correo] SMTP sin configurar. No enviado: "' . $asunto . '" a ' . $para);
        return false;
    }
    $remitente = validar_email(configuracion_valor('smtp.remitente'));
    if ($remitente === null) {
        error_log('[correo] Remitente SMTP inválido.');
        return false;
    }
    $cfg = [
        'host' => configuracion_valor('smtp.host'),
        'puerto' => (int) configuracion_valor('smtp.puerto', '587'),
        'seguridad' => configuracion_valor('smtp.seguridad', 'tls'),
        'usuario' => configuracion_valor('smtp.usuario'),
        'contrasena' => (string) configuracion_secreto('smtp.contrasena'),
    ];
    if ($cfg['usuario'] !== '' && $cfg['contrasena'] === '') {
        error_log('[correo] No se puede leer la contraseña SMTP guardada: ' . cifrado_problema() . '. No enviado: "' . $asunto . '"');
        return false;
    }
    try {
        smtp_enviar($cfg, $remitente, correo_limpiar_cabecera(configuracion_valor('smtp.remitente_nombre', 'Puntobiker')), $para, $asunto, correo_maquetar($html, $asunto, $etiqueta), correo_texto_plano($html));
        return true;
    } catch (Throwable $e) {
        error_log('[correo] Falló el envío a ' . $para . ': ' . $e->getMessage());
        return false;
    }
}

/** Envía una plantilla de `plantillas_correo`. */
function correo_enviar_plantilla(string $clave, string $para, array $variables): bool
{
    $plantilla = datos_plantilla($clave);
    if ($plantilla === null) {
        error_log('[correo] No existe la plantilla ' . $clave);
        return false;
    }
    $variables['portal'] ??= configuracion_valor('portal.nombre', 'Puntobiker');
    $asunto = correo_renderizar((string) $plantilla['asunto'], $variables, false);
    $cuerpo = correo_cuerpo_html((string) $plantilla['cuerpo_html'], $variables);
    return correo_enviar($para, $asunto, $cuerpo, (string) $plantilla['nombre']);
}

// ---------------------------------------------------------------------------
// Administración de plantillas
// ---------------------------------------------------------------------------

/** Clave de plantilla: minúsculas, números y guion bajo; empieza con letra. */
const CORREO_PLANTILLA_CLAVE = '/^[a-z][a-z0-9_]{2,59}$/';
/** Nombre de variable {{var}} (mismo alfabeto que reconoce correo_renderizar). */
const CORREO_VARIABLE = '/^[a-z][a-z_]{0,39}$/';
const CORREO_MAX_VARIABLES = 20;
const CORREO_MAX_CUERPO = 20000;

/** Valores de ejemplo para visualizar y probar plantillas. */
const CORREO_EJEMPLOS = [
    'nombre' => 'Juan Pérez',
    'fecha' => '', // se llena con la fecha actual
    'agente' => 'Chrome en Windows',
    'solicitante' => 'María López',
    'correo' => 'maria@ejemplo.com',
    'club' => 'Águilas del Desierto MC',
    'sede' => 'Hermosillo, Sonora',
    'motivo' => 'Falta el logo del club y la ciudad de la sede.',
];

/** Lista de variables declaradas ("nombre, enlace") → ['nombre','enlace']. Ignora las inválidas. */
function correo_variables_lista(string $variables): array
{
    $lista = [];
    foreach (explode(',', $variables) as $v) {
        $v = strtolower(trim($v));
        if ($v !== '' && preg_match(CORREO_VARIABLE, $v)) {
            $lista[$v] = true;
        }
    }
    return array_keys($lista);
}

/**
 * Valida la lista escrita por el administrador. Devuelve la lista normalizada
 * ("nombre, enlace") o null si algún nombre no es válido o son demasiadas.
 */
function correo_variables_normalizar(string $variables): ?string
{
    $lista = [];
    foreach (explode(',', $variables) as $v) {
        $v = strtolower(trim($v));
        if ($v === '') {
            continue;
        }
        if (!preg_match(CORREO_VARIABLE, $v)) {
            return null;
        }
        $lista[$v] = true;
    }
    $lista['portal'] = true; // siempre disponible: la llena correo_enviar_plantilla()
    if (count($lista) > CORREO_MAX_VARIABLES) {
        return null;
    }
    $texto = implode(', ', array_keys($lista));
    return strlen($texto) <= 255 ? $texto : null;
}

/** Variables {{var}} (o su forma codificada) que aparecen en los textos. */
function correo_variables_usadas(string ...$textos): array
{
    $usadas = [];
    foreach ($textos as $texto) {
        if (preg_match_all('/(?:\{\{|%7B%7B)\s*([a-z_]+)\s*(?:\}\}|%7D%7D)/i', $texto, $m)) {
            foreach ($m[1] as $v) {
                $usadas[strtolower($v)] = true;
            }
        }
    }
    return array_keys($usadas);
}

/** Datos de ejemplo para cada variable declarada de la plantilla. */
function correo_datos_ejemplo(array $plantilla): array
{
    $datos = ['portal' => configuracion_valor('portal.nombre', 'Puntobiker')];
    foreach (correo_variables_lista((string) ($plantilla['variables'] ?? '')) as $v) {
        $datos[$v] ??= match (true) {
            $v === 'fecha' => date('d/m/Y H:i'),
            isset(CORREO_EJEMPLOS[$v]) => CORREO_EJEMPLOS[$v],
            $v === 'enlace' || str_starts_with($v, 'enlace_') || str_starts_with($v, 'url') => url_absoluta('index.php'),
            default => '[' . $v . ']',
        };
    }
    return $datos;
}

/** ¿Existe la clave? Incluye eliminadas: la clave es única en la tabla. */
function correo_plantilla_clave_ocupada(string $clave): bool
{
    $st = db()->prepare('SELECT 1 FROM plantillas_correo WHERE clave = ?');
    $st->execute([$clave]);
    return (bool) $st->fetchColumn();
}

// ---------------------------------------------------------------------------
// Diseño de los correos (mismo estilo que el portal)
// ---------------------------------------------------------------------------
// El HTML de las plantillas se sanitiza (sin atributos style). El diseño lo pone
// el código: una maqueta con tablas y estilos en línea (lo que soportan Gmail y
// Outlook) y estilos por etiqueta aplicados al cuerpo ya sanitizado.

/** Paleta del correo (tema oscuro del portal). El primario viene de la configuración. */
const CORREO_COLORES = [
    'fondo' => '#141518',
    'panel' => '#1c1e22',
    'barra' => '#111215',
    'tarjeta' => '#16181b',
    'borde' => '#2a2d33',
    'texto' => '#ffffff',
    'suave' => '#c4c9d2',
    'tenue' => '#8b929e',
];
const CORREO_FUENTE_TITULOS = "'Montserrat','Segoe UI',Arial,Helvetica,sans-serif";
const CORREO_FUENTE_TEXTO = "'Nunito','Segoe UI',Arial,Helvetica,sans-serif";

/** Colores derivados del tema: primario, texto sobre el primario y primario legible sobre fondo oscuro. */
function correo_colores_tema(): array
{
    $primario = validar_color(configuracion_valor_seguro('tema.color_primario', TEMA_PRIMARIO_DEFECTO)) ?? TEMA_PRIMARIO_DEFECTO;
    // Enlaces: el primario aclarado 28 % hacia blanco (como --primario-texto del portal).
    $claro = '#' . implode('', array_map(
        static fn (string $par): string => str_pad(dechex((int) round(hexdec($par) * 0.72 + 255 * 0.28)), 2, '0', STR_PAD_LEFT),
        str_split(substr($primario, 1), 2)
    ));
    return ['primario' => $primario, 'sobre' => tema_texto_sobre($primario), 'enlace' => $claro];
}

/** Estilo en línea por etiqueta para el cuerpo del correo. */
function correo_estilos_etiquetas(array $tema): array
{
    $c = CORREO_COLORES;
    $titulos = 'font-family:' . CORREO_FUENTE_TITULOS . ';font-weight:800;text-transform:uppercase;color:' . $c['texto'] . ';';
    return [
        'p' => 'margin:0 0 16px;font-family:' . CORREO_FUENTE_TEXTO . ';font-size:15px;line-height:1.65;color:' . $c['suave'] . ';',
        'h1' => $titulos . 'margin:0 0 16px;font-size:22px;line-height:1.2;letter-spacing:1px;',
        'h2' => $titulos . 'margin:24px 0 12px;font-size:16px;line-height:1.25;letter-spacing:1px;',
        'h3' => $titulos . 'margin:20px 0 10px;font-size:13px;line-height:1.3;letter-spacing:1.5px;',
        'h4' => $titulos . 'margin:18px 0 8px;font-size:12px;line-height:1.3;letter-spacing:1.5px;color:' . $tema['enlace'] . ';',
        'strong' => 'color:' . $c['texto'] . ';font-weight:800;',
        'b' => 'color:' . $c['texto'] . ';font-weight:800;',
        'a' => 'color:' . $tema['enlace'] . ';text-decoration:underline;word-break:break-word;',
        'ul' => 'margin:0 0 16px;padding:0 0 0 20px;font-family:' . CORREO_FUENTE_TEXTO . ';font-size:15px;line-height:1.6;color:' . $c['suave'] . ';',
        'ol' => 'margin:0 0 16px;padding:0 0 0 22px;font-family:' . CORREO_FUENTE_TEXTO . ';font-size:15px;line-height:1.6;color:' . $c['suave'] . ';',
        'li' => 'margin:0 0 8px;',
        'blockquote' => 'margin:0 0 16px;padding:12px 16px;border-left:3px solid ' . $tema['primario'] . ';background:' . $c['tarjeta'] . ';color:' . $c['suave'] . ';',
        'code' => 'font-family:Consolas,monospace;font-size:13px;background:' . $c['tarjeta'] . ';color:' . $c['texto'] . ';padding:2px 6px;',
        'pre' => 'margin:0 0 16px;padding:12px;background:' . $c['tarjeta'] . ';border:1px solid ' . $c['borde'] . ';white-space:pre-wrap;color:' . $c['texto'] . ';',
        'hr' => 'border:0;border-top:1px solid ' . $c['borde'] . ';margin:24px 0;',
        'small' => 'font-size:12px;color:' . $c['tenue'] . ';',
        'table' => 'width:100%;border-collapse:collapse;margin:0 0 16px;background:' . $c['tarjeta'] . ';border:1px solid ' . $c['borde'] . ';',
        'th' => 'padding:10px 12px;text-align:left;background:' . $c['barra'] . ';font-family:' . CORREO_FUENTE_TITULOS . ';font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:' . $c['tenue'] . ';border-bottom:1px solid ' . $c['borde'] . ';',
        'td' => 'padding:10px 12px;font-family:' . CORREO_FUENTE_TEXTO . ';font-size:14px;color:' . $c['suave'] . ';border-bottom:1px solid ' . $c['borde'] . ';',
    ];
}

/** Estilo del botón principal (enlace que va solo en su párrafo). */
function correo_estilo_boton(array $tema): string
{
    return 'display:inline-block;background:' . $tema['primario'] . ';color:' . $tema['sobre'] . ';'
        . 'font-family:' . CORREO_FUENTE_TITULOS . ';font-size:13px;font-weight:800;letter-spacing:1.5px;'
        . 'text-transform:uppercase;text-decoration:none;padding:15px 26px;border-radius:3px;mso-padding-alt:0;';
}

/**
 * Aplica los estilos del portal al cuerpo YA sanitizado. Solo agrega atributos style
 * definidos aquí (nunca del usuario). Un <a> que es el único contenido de su <p>
 * se convierte en botón.
 */
function correo_estilizar(string $cuerpoSanitizado, array $tema): string
{
    if (trim($cuerpoSanitizado) === '') {
        return '';
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $previo = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><div id="pb-correo">' . $cuerpoSanitizado . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    $raiz = $doc->getElementById('pb-correo');
    if ($raiz === null) {
        return $cuerpoSanitizado;
    }
    $estilos = correo_estilos_etiquetas($tema);
    foreach (iterator_to_array($raiz->getElementsByTagName('*')) as $nodo) {
        /** @var DOMElement $nodo */
        $etiqueta = strtolower($nodo->nodeName);
        if (isset($estilos[$etiqueta])) {
            $nodo->setAttribute('style', $estilos[$etiqueta]);
        }
    }
    // Botón: <p><a>texto</a></p> (sin otro texto en el párrafo).
    foreach (iterator_to_array($raiz->getElementsByTagName('a')) as $a) {
        /** @var DOMElement $a */
        $p = $a->parentNode;
        if (!$p instanceof DOMElement || strtolower($p->nodeName) !== 'p') {
            continue;
        }
        $otroTexto = '';
        foreach ($p->childNodes as $hijo) {
            if ($hijo !== $a) {
                $otroTexto .= $hijo->textContent;
            }
        }
        if (trim($otroTexto) === '') {
            $a->setAttribute('style', correo_estilo_boton($tema));
            $p->setAttribute('style', $estilos['p'] . 'margin:24px 0;');
        }
    }
    $html = '';
    foreach ($raiz->childNodes as $hijo) {
        $html .= $doc->saveHTML($hijo);
    }
    return $html;
}

/** Pie del correo: contacto y documentos legales vigentes (URLs absolutas). */
function correo_pie_html(): string
{
    $c = CORREO_COLORES;
    $enlace = 'color:' . $c['suave'] . ';text-decoration:none;';
    $partes = [];
    try {
        $d = contacto_datos();
        if ($d['correo'] !== '' && validar_email($d['correo']) !== null) {
            $partes[] = '<a href="mailto:' . e($d['correo']) . '" style="' . $enlace . '">' . e($d['correo']) . '</a>';
        }
        if ($d['telefono'] !== '' && contacto_enlace_telefono($d['telefono']) !== '') {
            $partes[] = '<a href="' . e(contacto_enlace_telefono($d['telefono'])) . '" style="' . $enlace . '">' . e($d['telefono']) . '</a>';
        }
        if ($d['whatsapp'] !== '' && ctype_digit($d['whatsapp'])) {
            $partes[] = '<a href="' . e(contacto_enlace_whatsapp($d['whatsapp'], '')) . '" style="' . $enlace . '">WhatsApp</a>';
        }
        $legales = [];
        foreach (array_keys(legal_vigentes()) as $tipo) {
            $legales[] = '<a href="' . e(url_absoluta(LEGAL_TIPOS[$tipo][1])) . '" style="' . $enlace . '">' . e(LEGAL_TIPOS[$tipo][0]) . '</a>';
        }
    } catch (Throwable) {
        $legales = [];
    }
    $separador = ' <span style="color:' . $c['borde'] . ';">&nbsp;·&nbsp;</span> ';
    $html = '';
    if ($partes) {
        $html .= '<p style="margin:0 0 8px;">' . implode($separador, $partes) . '</p>';
    }
    if ($legales) {
        $html .= '<p style="margin:0 0 8px;">' . implode($separador, $legales) . '</p>';
    }
    return $html;
}

/**
 * Documento HTML completo del correo con el diseño del portal.
 *
 * @param string $cuerpo   HTML ya sanitizado (con variables sustituidas)
 * @param string $etiqueta texto de la insignia (p. ej. el nombre de la plantilla)
 */
function correo_maquetar(string $cuerpo, string $asunto, string $etiqueta = 'Aviso'): string
{
    $c = CORREO_COLORES;
    $tema = correo_colores_tema();
    $portal = configuracion_valor_seguro('portal.nombre', 'Puntobiker');
    $dominio = (string) (parse_url(url_absoluta('index.php'), PHP_URL_HOST) ?: $portal);
    $inicio = url_absoluta('index.php');
    $titulos = 'font-family:' . CORREO_FUENTE_TITULOS . ';';
    $fecha = date('d/m/Y');

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="color-scheme" content="dark"><meta name="supported-color-schemes" content="dark">'
        . '<title>' . e($asunto) . '</title>' . correo_fuentes_css() . '</head>'
        . '<body style="margin:0;padding:0;background:' . $c['fondo'] . ';">'
        // Texto de vista previa en la bandeja (oculto)
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:' . $c['fondo'] . ';">' . e($asunto) . '</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="' . $c['fondo'] . '" style="background:' . $c['fondo'] . ';">'
        . '<tr><td align="center" style="padding:28px 12px 36px;">'
        . '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;">'

        // Barra superior: bloque de marca + dominio
        . '<tr><td style="padding:0 0 22px;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="' . $c['panel'] . '" style="background:' . $c['panel'] . ';border:1px solid ' . $c['borde'] . ';">'
        . '<tr>'
        . '<td bgcolor="' . $tema['primario'] . '" style="background:' . $tema['primario'] . ';padding:14px 22px;white-space:nowrap;">'
        . '<a href="' . e($inicio) . '" style="text-decoration:none;color:' . $tema['sobre'] . ';">'
        . '<span style="display:block;' . $titulos . 'font-size:9px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:' . $tema['sobre'] . ';">Portal</span>'
        . '<span style="display:block;' . $titulos . 'font-size:17px;font-weight:900;letter-spacing:1px;text-transform:uppercase;color:' . $tema['sobre'] . ';">' . e($portal) . '</span>'
        . '</a></td>'
        . '<td align="right" width="100%" style="padding:0 20px;' . $titulos . 'font-size:10px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['tenue'] . ';">' . e($dominio) . '</td>'
        . '</tr></table></td></tr>'

        // Panel: barra con insignia + cuerpo
        . '<tr><td>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="' . $c['panel'] . '" style="background:' . $c['panel'] . ';border:1px solid ' . $c['borde'] . ';">'
        . '<tr><td bgcolor="' . $c['barra'] . '" style="background:' . $c['barra'] . ';border-bottom:1px solid ' . $c['borde'] . ';">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>'
        . '<td bgcolor="' . $tema['primario'] . '" style="background:' . $tema['primario'] . ';padding:9px 16px;' . $titulos . 'font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:' . $tema['sobre'] . ';white-space:nowrap;">' . e($etiqueta) . '</td>'
        . '<td align="right" width="100%" style="padding:0 18px;' . $titulos . 'font-size:10px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:' . $c['tenue'] . ';">' . e($fecha) . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:34px 34px 18px;">'
        . '<h1 style="margin:0 0 22px;' . $titulos . 'font-size:26px;line-height:1.15;font-weight:900;letter-spacing:1px;text-transform:uppercase;color:' . $c['texto'] . ';">' . e($asunto) . '</h1>'
        . correo_estilizar($cuerpo, $tema)
        . '</td></tr>'
        . '</table></td></tr>'

        // Pie
        . '<tr><td align="center" style="padding:26px 10px 0;font-family:' . CORREO_FUENTE_TEXTO . ';font-size:12px;line-height:1.6;color:' . $c['tenue'] . ';">'
        . correo_pie_html()
        . '<p style="margin:10px 0 0;' . $titulos . 'font-size:10px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['tenue'] . ';">© ' . date('Y') . ' ' . e($portal) . ' · Gestión integral para motoclubs</p>'
        . '</td></tr>'

        . '</table></td></tr></table></body></html>';
}

/** Versión de texto plano: el cuerpo y una firma (sin el texto de la maqueta). */
function correo_texto_plano(string $cuerpoHtml): string
{
    return sanitizar_a_texto($cuerpoHtml) . "

— " . configuracion_valor_seguro('portal.nombre', 'Puntobiker') . "
" . url_absoluta('index.php');
}

/** @font-face de Montserrat y Nunito servidas por el portal (URLs absolutas). */
function correo_fuentes_css(): string
{
    $fuente = static fn (string $familia, string $pesos, string $archivo): string =>
        '@font-face{font-family:' . $familia . ';font-style:normal;font-weight:' . $pesos . ';src:url(' . url_absoluta('assets/fonts/' . $archivo) . ') format("woff2");}';
    return '<style>' . $fuente('Montserrat', '700 900', 'montserrat-latin.woff2') . $fuente('Nunito', '400 800', 'nunito-latin.woff2') . '</style>';
}
