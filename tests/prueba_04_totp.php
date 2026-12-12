<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// TOTP (RFC 6238) y códigos de respaldo.

prueba('Vectores del RFC 6238 (SHA1, 8 dígitos)', function (): void {
    $clave = '12345678901234567890';
    $vectores = [59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471',
        1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'];
    foreach ($vectores as $t => $esperado) {
        afirmar_igual($esperado, totp_codigo_crudo($clave, $t, 8), "T={$t}");
    }
});

prueba('Base32 (RFC 4648) ida y vuelta', function (): void {
    afirmar_igual('MZXW6YTBOI', totp_base32_codificar('foobar'));
    afirmar_igual('foobar', totp_base32_decodificar('MZXW6YTBOI======'));
    afirmar_igual('foobar', totp_base32_decodificar('mzxw 6ytb oi'));
    afirmar_igual(null, totp_base32_decodificar('MZXW1!'), 'caracteres inválidos');
    $s = totp_generar_secreto();
    afirmar_igual(32, strlen($s), '160 bits = 32 caracteres');
    afirmar_igual(20, strlen((string) totp_base32_decodificar($s)));
});

prueba('Ventana de ±1 paso; ±2 se rechaza', function (): void {
    $s = totp_generar_secreto();
    $t = 1700000000;
    foreach ([-30, 0, 30] as $d) {
        afirmar(totp_verificar($s, totp_codigo($s, $t + $d), $t) !== null, "desfase {$d}");
    }
    foreach ([-60, 60, 90] as $d) {
        afirmar(totp_verificar($s, totp_codigo($s, $t + $d), $t) === null, "desfase {$d}");
    }
    afirmar(totp_verificar($s, '12345', $t) === null, 'formato');
    afirmar(totp_verificar($s, 'abcdef', $t) === null, 'no numérico');
});

prueba('Un código ya usado (mismo paso) no se acepta otra vez', function (): void {
    $s = totp_generar_secreto();
    $t = 1700000000;
    $paso = totp_verificar($s, totp_codigo($s, $t), $t);
    afirmar($paso !== null);
    afirmar(totp_verificar($s, totp_codigo($s, $t), $t, 1, $paso) === null, 'repetición');
});

prueba('URI otpauth para el QR', function (): void {
    $uri = totp_uri('JBSWY3DPEHPK3PXP', 'ana@ejemplo.test', 'Puntobiker');
    afirmar(str_starts_with($uri, 'otpauth://totp/Puntobiker%3Aana%40ejemplo.test?secret=JBSWY3DPEHPK3PXP'));
});

prueba('Genera 10 códigos de respaldo únicos', function (): void {
    $c = totp_respaldo_generar();
    afirmar_igual(10, count($c));
    afirmar_igual(10, count(array_unique($c)));
    foreach ($c as $codigo) {
        afirmar((bool) preg_match('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', $codigo), $codigo);
    }
    afirmar_igual(totp_respaldo_hash('abcde-fghjk'), totp_respaldo_hash('ABCDEFGHJK'), 'normalización');
});

prueba_bd('Los códigos de respaldo son de un solo uso y solo se guarda su hash', function (): void {
    $u = crear_usuario_prueba('miembro');
    $c = totp_respaldo_generar();
    totp_respaldo_guardar((int) $u['id'], $c);
    $guardados = db()->query('SELECT codigo_hash FROM codigos_respaldo_2fa WHERE usuario_id = ' . (int) $u['id'])->fetchAll(PDO::FETCH_COLUMN);
    afirmar(!in_array($c[0], $guardados, true) && in_array(totp_respaldo_hash($c[0]), $guardados, true), 'solo hash');
    afirmar(totp_respaldo_consumir((int) $u['id'], strtolower($c[0])), 'primer uso');
    afirmar(!totp_respaldo_consumir((int) $u['id'], $c[0]), 'segundo uso');
    afirmar(!totp_respaldo_consumir((int) $u['id'], 'AAAAA-BBBBB'), 'inventado');
    afirmar_igual(9, totp_respaldo_restantes((int) $u['id']));
});

prueba_bd('2FA de usuario: secreto cifrado, código válido una sola vez', function (): void {
    $secreto = totp_generar_secreto();
    $u = crear_usuario_prueba('admin', ['totp_activado_en' => date('Y-m-d H:i:s')]);
    db()->prepare('UPDATE usuarios SET totp_secreto_cifrado = ? WHERE id = ?')->execute([cifrado_cifrar($secreto), $u['id']]);
    $u = datos_usuario_por_id((int) $u['id']);
    afirmar(!str_contains((string) $u['totp_secreto_cifrado'], $secreto), 'no está en claro');
    $codigo = totp_codigo($secreto);
    afirmar_igual('totp', totp_verificar_usuario($u, $codigo));
    $u = datos_usuario_por_id((int) $u['id']);
    afirmar_igual(null, totp_verificar_usuario($u, $codigo), 'reutilizado');
});
