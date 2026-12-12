<?php
declare(strict_types=1);

/*
 * Política, hash y verificación de contraseñas.
 */

const CONTRASENA_MIN_BYTES = 8;
const CONTRASENA_MAX_BYTES = 72; // límite de bcrypt

/**
 * Hash ficticio para igualar tiempos cuando la cuenta no existe.
 * (bcrypt de un valor aleatorio descartado.)
 */
const CONTRASENA_HASH_FICTICIO = '$2y$10$YJWLUHjF93J.KdZABzyV3.MovwwwY0PXrKd4HEwSO5SIQ6xzMgSI2';

/** @return array<string,true> */
function contrasena_lista_comunes(): array
{
    static $lista = null;
    if ($lista === null) {
        $lista = [];
        $lineas = file(RAIZ . '/includes/datos/contrasenas_comunes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lineas as $l) {
            $lista[mb_strtolower(trim($l))] = true;
        }
    }
    return $lista;
}

/** Devuelve el mensaje de error o null si cumple la política. */
function contrasena_validar_politica(string $contrasena, string $correo = '', string $nombre = ''): ?string
{
    $bytes = strlen($contrasena);
    if ($bytes < CONTRASENA_MIN_BYTES) {
        return 'La contraseña debe tener al menos ' . CONTRASENA_MIN_BYTES . ' caracteres.';
    }
    if ($bytes > CONTRASENA_MAX_BYTES) {
        return 'La contraseña no puede pasar de ' . CONTRASENA_MAX_BYTES . ' bytes (unos 72 caracteres sin acentos).';
    }
    if (!mb_check_encoding($contrasena, 'UTF-8') || str_contains($contrasena, "\0")) {
        return 'La contraseña contiene caracteres no válidos.';
    }
    $minusculas = mb_strtolower($contrasena);
    if (isset(contrasena_lista_comunes()[$minusculas])) {
        return 'Esa contraseña es demasiado común. Elige otra.';
    }
    $correo = mb_strtolower(trim($correo));
    if ($correo !== '') {
        $usuarioCorreo = explode('@', $correo)[0];
        if (str_contains($minusculas, $correo) || (mb_strlen($usuarioCorreo) >= 3 && str_contains($minusculas, $usuarioCorreo))) {
            return 'La contraseña no puede contener tu correo.';
        }
    }
    foreach (preg_split('/\s+/', mb_strtolower(trim($nombre))) ?: [] as $parte) {
        if (mb_strlen($parte) >= 3 && str_contains($minusculas, $parte)) {
            return 'La contraseña no puede contener tu nombre.';
        }
    }
    return null;
}

function contrasena_hash(string $contrasena): string
{
    return password_hash($contrasena, PASSWORD_DEFAULT);
}

/**
 * Verifica contra el hash (o el ficticio si no hay cuenta, para igualar tiempos).
 * Si el hash necesita actualizarse, devuelve el nuevo en $nuevoHash.
 */
function contrasena_verificar(string $contrasena, ?string $hash, ?string &$nuevoHash = null): bool
{
    $nuevoHash = null;
    if ($hash === null || $hash === '') {
        password_verify($contrasena, CONTRASENA_HASH_FICTICIO);
        return false;
    }
    if (strlen($contrasena) > CONTRASENA_MAX_BYTES || !password_verify($contrasena, $hash)) {
        return false;
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $nuevoHash = password_hash($contrasena, PASSWORD_DEFAULT);
    }
    return true;
}
