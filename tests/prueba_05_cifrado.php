<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Cifrado con sodium_crypto_secretbox.

prueba('La extensión sodium está disponible', function (): void {
    afirmar(cifrado_sodium_cargado(), 'Activa extension=sodium en php.ini');
});

prueba('Cifra y descifra', function (): void {
    $c = cifrado_cifrar('secreto ñandú 🏍');
    afirmar(str_starts_with($c, 'v1:'));
    afirmar(!str_contains($c, 'secreto'));
    afirmar_igual('secreto ñandú 🏍', cifrado_descifrar($c));
});

prueba('Nonce aleatorio: mismo texto, distinto cifrado', function (): void {
    afirmar(cifrado_cifrar('igual') !== cifrado_cifrar('igual'));
});

prueba('Datos alterados o clave distinta → null', function (): void {
    $c = cifrado_cifrar('dato');
    $bin = base64_decode(substr($c, 3));
    $bin[strlen($bin) - 1] = chr(ord($bin[strlen($bin) - 1]) ^ 1);
    afirmar_igual(null, cifrado_descifrar('v1:' . base64_encode($bin)), 'alterado');
    afirmar_igual(null, cifrado_descifrar('basura'), 'sin prefijo');
    $original = cifrado_clave();
    cifrado_usar_clave(random_bytes(32));
    afirmar_igual(null, cifrado_descifrar($c), 'otra clave');
    cifrado_usar_clave($original);
});

prueba('Sin APP_CLAVE no se cifra nada (excepción)', function (): void {
    $original = cifrado_clave();
    cifrado_clave(null, true);
    afirmar(!cifrado_disponible());
    afirmar_excepcion(RuntimeException::class, fn () => cifrado_cifrar('x'));
    cifrado_usar_clave($original);
});

prueba('APP_CLAVE inválida se ignora', function (): void {
    afirmar_igual(null, cifrado_clave_desde_base64('corta'));
    afirmar_igual(null, cifrado_clave_desde_base64(base64_encode(random_bytes(16))));
    afirmar_igual(32, strlen((string) cifrado_clave_desde_base64(cifrado_generar_clave())));
});

prueba('Enmascarado para la UI', function (): void {
    afirmar_igual('••••1234', cifrado_enmascarar('contrasena-1234'));
    afirmar_igual('••••', cifrado_enmascarar('corta'));
});

prueba_bd('configuración sensible se guarda cifrada y la UI solo ve la máscara', function (): void {
    configuracion_guardar('smtp.contrasena', 'MiClaveSMTP-9876');
    $fila = db()->query("SELECT valor, cifrado FROM configuracion WHERE clave = 'smtp.contrasena'")->fetch();
    afirmar_igual(1, (int) $fila['cifrado']);
    afirmar(!str_contains($fila['valor'], 'MiClaveSMTP'), 'no en claro');
    afirmar_igual('••••9876', configuracion_activa(true)['smtp.contrasena']);
    afirmar_igual('MiClaveSMTP-9876', configuracion_secreto('smtp.contrasena'));
});
