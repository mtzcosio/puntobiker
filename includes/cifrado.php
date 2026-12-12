<?php
declare(strict_types=1);

/*
 * Cifrado simétrico con sodium_crypto_secretbox (XSalsa20-Poly1305).
 * Clave maestra: APP_CLAVE (32 bytes en base64) en database/.env.
 * Formato guardado: "v1:" . base64(nonce || texto_cifrado).
 */

const CIFRADO_PREFIJO = 'v1:';
const CIFRADO_BYTES_CLAVE = 32;  // SODIUM_CRYPTO_SECRETBOX_KEYBYTES
const CIFRADO_BYTES_NONCE = 24;  // SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
const CIFRADO_BYTES_MAC = 16;    // SODIUM_CRYPTO_SECRETBOX_MACBYTES

function cifrado_sodium_cargado(): bool
{
    return function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open');
}

/** Convierte APP_CLAVE (base64) a binario, o null si no es válida. */
function cifrado_clave_desde_base64(?string $b64): ?string
{
    if ($b64 === null || $b64 === '') {
        return null;
    }
    $bin = base64_decode($b64, true);
    return is_string($bin) && strlen($bin) === CIFRADO_BYTES_CLAVE ? $bin : null;
}

/** Clave activa en binario (o null). Con $reemplazar se fija otra (pruebas). */
function cifrado_clave(?string $nueva = null, bool $reemplazar = false): ?string
{
    static $clave = false;
    if ($reemplazar) {
        $clave = $nueva;
    } elseif ($clave === false) {
        $clave = cifrado_clave_desde_base64(entorno('APP_CLAVE'));
    }
    return $clave;
}

/** Fija la clave en memoria (pruebas). null = vuelve a leer APP_CLAVE. */
function cifrado_usar_clave(?string $claveBinaria): void
{
    cifrado_clave($claveBinaria ?? cifrado_clave_desde_base64(entorno('APP_CLAVE')), true);
}

function cifrado_disponible(): bool
{
    return cifrado_sodium_cargado() && cifrado_clave() !== null;
}

function cifrado_generar_clave(): string
{
    return base64_encode(random_bytes(CIFRADO_BYTES_CLAVE));
}

/** @throws RuntimeException si no hay clave: el sistema no guarda secretos sin cifrar. */
function cifrado_cifrar(string $texto): string
{
    $clave = cifrado_clave();
    if ($clave === null || !cifrado_sodium_cargado()) {
        throw new RuntimeException('Falta APP_CLAVE o la extensión sodium: no se pueden guardar secretos.');
    }
    $nonce = random_bytes(CIFRADO_BYTES_NONCE);
    return CIFRADO_PREFIJO . base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, $clave));
}

/** Devuelve el texto o null si no se puede descifrar (clave distinta, datos alterados). */
function cifrado_descifrar(string $paquete): ?string
{
    $clave = cifrado_clave();
    if ($clave === null || !cifrado_sodium_cargado() || !str_starts_with($paquete, CIFRADO_PREFIJO)) {
        return null;
    }
    $bin = base64_decode(substr($paquete, strlen(CIFRADO_PREFIJO)), true);
    if (!is_string($bin) || strlen($bin) <= CIFRADO_BYTES_NONCE + CIFRADO_BYTES_MAC) {
        return null;
    }
    $texto = sodium_crypto_secretbox_open(substr($bin, CIFRADO_BYTES_NONCE), substr($bin, 0, CIFRADO_BYTES_NONCE), $clave);
    return $texto === false ? null : $texto;
}

/**
 * Por qué no se puede descifrar, para la bitácora (sin secretos): falta sodium, falta la clave,
 * o la clave es otra (se da su huella corta para compararla con la de diagnostico.php).
 */
function cifrado_problema(): string
{
    if (!cifrado_sodium_cargado()) {
        return 'la extensión sodium no está cargada en este PHP';
    }
    $clave = cifrado_clave();
    if ($clave === null) {
        return 'APP_CLAVE falta o no es válida en database/.env';
    }
    return 'APP_CLAVE distinta a la que cifró el dato (huella de la clave actual: ' . substr(hash('sha256', 'puntobiker-huella:' . $clave), 0, 12) . ')';
}

/** Para la UI: "••••1234". Nunca muestra el secreto completo. */
function cifrado_enmascarar(string $secreto): string
{
    if ($secreto === '') {
        return '';
    }
    return '••••' . (mb_strlen($secreto) > 8 ? mb_substr($secreto, -4) : '');
}
