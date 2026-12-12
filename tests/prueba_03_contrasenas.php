<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Hash, rehash y política de contraseñas.

prueba('password_hash + password_verify', function (): void {
    $h = contrasena_hash('Tornillo-Cromado-77');
    afirmar(contrasena_verificar('Tornillo-Cromado-77', $h), 'correcta');
    afirmar(!contrasena_verificar('tornillo-cromado-77', $h), 'mayúsculas importan');
});

prueba('Rehash transparente si el hash es viejo', function (): void {
    $viejo = password_hash('Tornillo-Cromado-77', PASSWORD_BCRYPT, ['cost' => 4]);
    $nuevo = null;
    afirmar(contrasena_verificar('Tornillo-Cromado-77', $viejo, $nuevo));
    afirmar(is_string($nuevo) && $nuevo !== $viejo, 'debe devolver un hash nuevo');
    afirmar(!password_needs_rehash($nuevo, PASSWORD_DEFAULT));
    $otro = null;
    contrasena_verificar('Tornillo-Cromado-77', $nuevo, $otro);
    afirmar_igual(null, $otro, 'un hash actual no se rehace');
});

prueba('Cuenta inexistente: se verifica contra el hash ficticio y falla', function (): void {
    afirmar(password_get_info(CONTRASENA_HASH_FICTICIO)['algoName'] === 'bcrypt', 'hash ficticio válido');
    $t = microtime(true);
    afirmar(!contrasena_verificar('loquesea', null));
    afirmar(microtime(true) - $t > 0.01, 'debe gastar tiempo como un bcrypt real');
});

prueba('Longitud: mínimo 8 y máximo 72 bytes', function (): void {
    afirmar(contrasena_validar_politica('Ab1-xyz') !== null, '7 caracteres');
    afirmar(contrasena_validar_politica(str_repeat('Kx9-', 18) . 'a') !== null, '73 bytes');
    afirmar_igual(null, contrasena_validar_politica(str_repeat('Kx9-', 18)), '72 bytes');
    afirmar(contrasena_validar_politica(str_repeat('ñ', 37)) !== null, '37 ñ = 74 bytes');
});

prueba('Rechaza contraseñas comunes', function (): void {
    foreach (['password', '12345678', 'qwerty123', 'iloveyou', 'PASSWORD', 'contraseña'] as $c) {
        afirmar(contrasena_validar_politica($c) !== null, $c);
    }
    afirmar(count(contrasena_lista_comunes()) >= 1000, 'la lista tiene al menos 1000');
});

prueba('Rechaza las que contienen el correo o el nombre', function (): void {
    afirmar(contrasena_validar_politica('rodolfo.biker2026', 'rodolfo.biker@correo.mx') !== null, 'correo');
    afirmar(contrasena_validar_politica('Hernandez#2026x', 'x@correo.mx', 'Laura Hernández Hernandez') !== null, 'apellido');
    afirmar_igual(null, contrasena_validar_politica('Cadena-de-Rodada-91', 'laura@correo.mx', 'Laura Pérez'));
});
