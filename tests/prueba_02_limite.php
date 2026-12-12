<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Límite de intentos: 5 fallos en 15 min por IP y por correo, en BD.

$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

prueba_bd('4 fallos no bloquean; el 5.º sí', function (): void {
    $clave = limite_clave('id', 'limite1@ejemplo.test');
    for ($i = 0; $i < 4; $i++) {
        limite_registrar_fallo('login', $clave);
    }
    afirmar(!limite_excedido('login', $clave), 'con 4');
    limite_registrar_fallo('login', $clave);
    afirmar(limite_excedido('login', $clave), 'con 5');
});

prueba_bd('El bloqueo es por ámbito y por clave', function (): void {
    $clave = limite_clave('id', 'limite1@ejemplo.test');
    afirmar(!limite_excedido('2fa', $clave), 'otro ámbito');
    afirmar(!limite_excedido('login', limite_clave('id', 'otro@ejemplo.test')), 'otra clave');
});

prueba_bd('Los fallos caducan después de 15 minutos', function (): void {
    $clave = limite_clave('id', 'limite1@ejemplo.test');
    db()->prepare('UPDATE intentos_acceso SET fecha = NOW() - INTERVAL 16 MINUTE WHERE clave_hash = ?')->execute([$clave]);
    afirmar(!limite_excedido('login', $clave));
});

prueba_bd('Bloqueo por IP aunque se cambie de correo', function (): void {
    for ($i = 0; $i < 5; $i++) {
        limite_fallo('recuperar', 'correo' . $i . '@ejemplo.test');
    }
    afirmar(limite_bloqueado('recuperar', 'nuevo@ejemplo.test'), 'la IP quedó bloqueada');
    $ev = (int) db()->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'bloqueo_intentos'")->fetchColumn();
    afirmar($ev >= 1, 'el bloqueo se audita');
});

prueba_bd('El acceso correcto limpia la cuenta pero no la IP', function (): void {
    $_SERVER['REMOTE_ADDR'] = '203.0.113.8';
    for ($i = 0; $i < 5; $i++) {
        limite_fallo('login', 'limpia@ejemplo.test');
    }
    limite_exito('login', 'limpia@ejemplo.test');
    afirmar(!limite_excedido('login', limite_clave('id', 'limpia@ejemplo.test')), 'cuenta limpia');
    afirmar(limite_excedido('login', limite_clave('ip', ip_hash())), 'IP sigue bloqueada');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
});

prueba_bd('La IP se guarda como hash con sal (nunca en claro)', function (): void {
    $h = ip_hash('203.0.113.7');
    afirmar((bool) preg_match('/^[a-f0-9]{64}$/', $h));
    afirmar($h !== hash('sha256', '203.0.113.7'), 'lleva sal');
    afirmar(strlen(configuracion_sal_ip()) >= 32, 'sal creada sola');
});
