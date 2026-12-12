<?php
declare(strict_types=1);

/*
 * Helpers de las páginas públicas de acceso (login, registro, etc.).
 */

/** Si ya hay sesión, manda al inicio que le corresponde. */
function publica_redirigir_si_hay_sesion(): void
{
    $usuario = Auth::user();
    if ($usuario !== null) {
        redirigir(Auth::rutaInicio($usuario));
    }
}

/** Campo de formulario con etiqueta. */
function campo(string $nombre, string $etiqueta, string $tipo = 'text', string $valor = '', array $atributos = []): string
{
    $id = 'campo_' . preg_replace('/[^a-z0-9_]/i', '_', (string) ($atributos['id'] ?? $nombre));
    $icono = isset($atributos['_icono']) ? icono((string) $atributos['_icono']) . ' ' : '';   // icono antes de la etiqueta
    unset($atributos['id'], $atributos['_icono']);
    $extra = '';
    foreach ($atributos as $clave => $v) {
        if ($clave === 'data-ayuda') {
            continue;
        }
        if ($v === true) {
            $extra .= ' ' . e($clave);
        } elseif ($v !== false && $v !== null) {
            $extra .= ' ' . e($clave) . '="' . e((string) $v) . '"';
        }
    }
    $ayuda = '';
    if (isset($atributos['data-ayuda'])) {
        $ayuda = '<small class="ayuda" id="' . $id . '_ayuda">' . e((string) $atributos['data-ayuda']) . '</small>';
    }
    return '<div class="campo"><label for="' . $id . '"' . ($icono !== '' ? ' class="etiqueta-icono"' : '') . '>' . $icono . e($etiqueta) . '</label>'
        . '<input id="' . $id . '" name="' . e($nombre) . '" type="' . e($tipo) . '" value="' . e($valor) . '"' . $extra
        . ($ayuda !== '' ? ' aria-describedby="' . $id . '_ayuda"' : '') . '>' . $ayuda . '</div>';
}

/** Recuerda valores de un formulario fallido (nunca contraseñas). */
function formulario_recordar(array $valores): void
{
    $_SESSION['_viejo'] = array_map(static fn ($v): string => is_string($v) ? mb_substr($v, 0, 500) : '', $valores);
}

function formulario_viejo(string $campo): string
{
    static $viejo = null;
    if ($viejo === null) {
        $viejo = $_SESSION['_viejo'] ?? [];
        unset($_SESSION['_viejo']);
    }
    return (string) ($viejo[$campo] ?? '');
}
