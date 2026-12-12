<?php
declare(strict_types=1);

/*
 * Validación del lado servidor: tipo, largo, formato y lista blanca.
 * Todas devuelven el valor normalizado o null si no es válido.
 */

function validar_texto(string $valor, int $min, int $max): ?string
{
    $valor = trim($valor);
    if (!mb_check_encoding($valor, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $valor)) {
        return null;
    }
    $largo = mb_strlen($valor);
    return ($largo < $min || $largo > $max) ? null : $valor;
}

/** Texto de una sola línea (sin saltos). */
function validar_linea(string $valor, int $min, int $max): ?string
{
    $valor = validar_texto($valor, $min, $max);
    return ($valor === null || preg_match('/[\r\n]/', $valor)) ? null : $valor;
}

function validar_nombre(string $valor): ?string
{
    $valor = validar_linea(preg_replace('/\s+/u', ' ', $valor) ?? '', 2, 120);
    return ($valor !== null && preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]*$/u", $valor)) ? $valor : null;
}

function validar_email(string $valor): ?string
{
    $valor = mb_strtolower(trim($valor));
    if (strlen($valor) > 190 || preg_match('/[\r\n\s,;<>]/', $valor)) {
        return null;
    }
    return filter_var($valor, FILTER_VALIDATE_EMAIL) ? $valor : null;
}

function validar_entero(mixed $valor, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
{
    $num = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $num === false ? null : (int) $num;
}

/** @param list<string> $permitidos */
function validar_enum(mixed $valor, array $permitidos): ?string
{
    return (is_string($valor) && in_array($valor, $permitidos, true)) ? $valor : null;
}

function validar_color(string $valor): ?string
{
    $valor = strtolower(trim($valor));
    return preg_match('/^#[0-9a-f]{6}$/', $valor) ? $valor : null;
}

function validar_host(string $valor): ?string
{
    $valor = strtolower(trim($valor));
    if ($valor === '' || strlen($valor) > 253) {
        return null;
    }
    return (filter_var($valor, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || filter_var($valor, FILTER_VALIDATE_IP)) ? $valor : null;
}

function validar_fecha(string $valor): ?string
{
    $f = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return ($f && $f->format('Y-m-d') === $valor) ? $valor : null;
}

/** Casilla: true solo si viene "1". */
function validar_casilla(mixed $valor): bool
{
    return $valor === '1' || $valor === 'on';
}

/** Palabra que se escribe para confirmar una eliminación definitiva. */
const VALIDAR_PALABRA_ELIMINAR = 'ELIMINAR';

/** ¿Escribió la palabra de confirmación (sin importar mayúsculas ni espacios a los lados)? */
function validar_confirmacion_eliminar(mixed $valor): bool
{
    return is_string($valor) && mb_strtoupper(trim($valor)) === VALIDAR_PALABRA_ELIMINAR;
}
