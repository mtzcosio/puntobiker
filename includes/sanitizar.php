<?php
declare(strict_types=1);

/*
 * Sanitizador HTML propio con lista blanca de etiquetas y atributos.
 * Se usa para HTML enriquecido (plantillas de correo, textos legales).
 * Elimina: etiquetas fuera de la lista (y su contenido si son peligrosas),
 * atributos on*, style, URLs javascript:/data:/vbscript:, comentarios.
 */

/** etiqueta => atributos permitidos */
const SANITIZAR_ETIQUETAS = [
    'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [],
    'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'small' => [],
    'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [],
    'ul' => [], 'ol' => [], 'li' => [],
    'blockquote' => [], 'code' => [], 'pre' => [],
    'a' => ['href', 'title'],
    'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
];

/** Etiquetas que se eliminan junto con todo su contenido. */
const SANITIZAR_ELIMINAR_CON_CONTENIDO = [
    'script', 'style', 'iframe', 'object', 'embed', 'applet', 'noscript', 'template',
    'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'frame', 'frameset',
    'meta', 'link', 'base', 'head', 'title', 'xml',
];

/**
 * ¿URL segura para href? http(s), mailto, tel, rutas relativas, anclas
 * y variables de plantilla {{var}}.
 */
function sanitizar_url_segura(string $url): bool
{
    // Quitar caracteres invisibles y de control con los que se ofusca "java\tscript:".
    // (DOMDocument ya entrega el atributo con las entidades decodificadas.)
    $limpia = preg_replace('/[\x00-\x20\x7F\\\\]|\p{Cf}/u', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
    if ($limpia === '') {
        return false;
    }
    if (preg_match('/^\{\{\s*[a-z_]+\s*\}\}$/i', $limpia)) {
        return true;
    }
    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $limpia, $m)) {
        return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
    }
    // Sin esquema: relativa o ancla. Se rechaza "//dominio" (protocolo relativo).
    return !str_starts_with($limpia, '//');
}

function sanitizar_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $anterior = libxml_use_internal_errors(true);
    $doc->loadHTML(
        '<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="__raiz">' . $html . '</div></body></html>',
        LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_COMPACT
    );
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);

    $raiz = $doc->getElementById('__raiz');
    if (!$raiz instanceof DOMElement) {
        return '';
    }
    sanitizar_nodo($raiz);

    $salida = '';
    foreach (iterator_to_array($raiz->childNodes) as $hijo) {
        $salida .= $doc->saveHTML($hijo);
    }
    return trim($salida);
}

/** Recorre y limpia los hijos de $nodo. */
function sanitizar_nodo(DOMNode $nodo): void
{
    foreach (iterator_to_array($nodo->childNodes) as $hijo) {
        if ($hijo instanceof DOMText) {
            continue;
        }
        if (!$hijo instanceof DOMElement) {
            // Comentarios, CDATA, instrucciones de procesamiento, etc.
            $nodo->removeChild($hijo);
            continue;
        }
        $etiqueta = strtolower($hijo->nodeName);
        if (in_array($etiqueta, SANITIZAR_ELIMINAR_CON_CONTENIDO, true)) {
            $nodo->removeChild($hijo);
            continue;
        }
        if (!array_key_exists($etiqueta, SANITIZAR_ETIQUETAS)) {
            // Se conserva el contenido, se quita la etiqueta.
            sanitizar_nodo($hijo);
            while ($hijo->firstChild) {
                $nodo->insertBefore($hijo->firstChild, $hijo);
            }
            $nodo->removeChild($hijo);
            continue;
        }
        $permitidos = SANITIZAR_ETIQUETAS[$etiqueta];
        foreach (iterator_to_array($hijo->attributes) as $atributo) {
            $nombre = strtolower($atributo->nodeName);
            $valor = $atributo->nodeValue ?? '';
            $ok = in_array($nombre, $permitidos, true);
            if ($ok && $nombre === 'href') {
                $ok = sanitizar_url_segura($valor);
            }
            if ($ok && in_array($nombre, ['colspan', 'rowspan'], true)) {
                $ok = (bool) preg_match('/^\d{1,2}$/', $valor);
            }
            if (!$ok) {
                $hijo->removeAttribute($atributo->nodeName);
            }
        }
        if ($etiqueta === 'a' && $hijo->hasAttribute('href')) {
            $hijo->setAttribute('rel', 'noopener noreferrer');
        }
        sanitizar_nodo($hijo);
    }
}

/** Texto plano a partir de HTML (versión alternativa del correo). */
function sanitizar_a_texto(string $html): string
{
    $html = preg_replace('#<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html) ?? $html;
    $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html) ?? $html;
    $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", $texto) ?? $texto);
}
