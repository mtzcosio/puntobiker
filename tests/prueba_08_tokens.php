<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Tokens de un solo uso que expiran.

prueba_bd('Se guarda solo el hash sha256 del token', function (): void {
    $u = crear_usuario_prueba('miembro');
    $token = tokens_crear((int) $u['id'], 'recuperacion_password');
    afirmar(tokens_formato_valido($token));
    $guardado = db()->query('SELECT token_hash FROM tokens_usuario WHERE usuario_id = ' . (int) $u['id'])->fetchColumn();
    afirmar_igual(hash('sha256', $token), $guardado);
    afirmar((int) db()->query("SELECT COUNT(*) FROM tokens_usuario WHERE token_hash = " . db()->quote($token))->fetchColumn() === 0, 'nunca en claro');
});

prueba_bd('Un solo uso', function (): void {
    $u = crear_usuario_prueba('miembro');
    $token = tokens_crear((int) $u['id'], 'verificacion_email');
    afirmar(tokens_validar($token, 'verificacion_email') !== null, 'válido');
    afirmar_igual((int) $u['id'], tokens_consumir($token, 'verificacion_email'));
    afirmar_igual(null, tokens_consumir($token, 'verificacion_email'), 'segundo uso');
    afirmar_igual(null, tokens_validar($token, 'verificacion_email'));
});

prueba_bd('Expira (1 h recuperación, 48 h verificación)', function (): void {
    $u = crear_usuario_prueba('miembro');
    $token = tokens_crear((int) $u['id'], 'recuperacion_password');
    $segundos = (int) db()->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), expira_en) FROM tokens_usuario WHERE token_hash = ' . db()->quote(tokens_hash($token)))->fetchColumn();
    afirmar($segundos > 3590 && $segundos <= 3600, "recuperación dura 1 h ({$segundos})");
    db()->prepare('UPDATE tokens_usuario SET expira_en = NOW() - INTERVAL 1 SECOND WHERE token_hash = ?')->execute([tokens_hash($token)]);
    afirmar_igual(null, tokens_consumir($token, 'recuperacion_password'), 'vencido');
    afirmar_igual(48 * 3600, TOKENS_DURACION['verificacion_email']);
});

prueba_bd('Un token nuevo invalida el anterior; el tipo debe coincidir', function (): void {
    $u = crear_usuario_prueba('miembro');
    $t1 = tokens_crear((int) $u['id'], 'recuperacion_password');
    $t2 = tokens_crear((int) $u['id'], 'recuperacion_password');
    afirmar_igual(null, tokens_validar($t1, 'recuperacion_password'), 'el anterior ya no sirve');
    afirmar_igual(null, tokens_validar($t2, 'verificacion_email'), 'tipo distinto');
    afirmar(tokens_validar($t2, 'recuperacion_password') !== null);
});

prueba_bd('Formatos inválidos se rechazan sin consultar', function (): void {
    foreach (['', 'abc', str_repeat('g', 64), str_repeat('a', 63), "' OR 1=1 -- "] as $malo) {
        afirmar_igual(null, tokens_validar($malo, 'recuperacion_password'), var_export($malo, true));
    }
    afirmar_excepcion(InvalidArgumentException::class, fn () => tokens_crear(1, 'otro_tipo'));
});
