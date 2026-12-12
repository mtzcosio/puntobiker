<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Pasarelas de pago: formato de llaves, modo, cifrado, activación,
// predeterminada, prueba de conexión (con red simulada) y permisos.

const PRUEBA_STRIPE_PK = 'pk_test_51AbCdEfGhIjKlMnOp';
const PRUEBA_STRIPE_SK = 'sk_test_51SecretoMuySecreto9876';
const PRUEBA_MP_PUBLICA = 'TEST-1a2b3c4d-5e6f-7a8b-9c0d-ef1234567890';
const PRUEBA_MP_TOKEN = 'TEST-1234567890123456-120826-abcdef0123456789-99887766';

/** Red simulada: devuelve la respuesta indicada y anota las llamadas. */
function pagos_red_falsa(int $codigo, array $json = [], array &$llamadas = []): callable
{
    return static function (string $url, array $cabeceras) use ($codigo, $json, &$llamadas): array {
        $llamadas[] = [$url, $cabeceras];
        return ['codigo' => $codigo, 'cuerpo' => (string) json_encode($json), 'error' => $codigo === 0 ? 'Could not resolve host' : ''];
    };
}

prueba('Las llaves secretas de pagos están en CONFIGURACION_SENSIBLES (se cifran)', function (): void {
    foreach (pagos_claves_sensibles() as $clave) {
        afirmar(in_array($clave, CONFIGURACION_SENSIBLES, true), "{$clave} no se cifraría");
    }
    afirmar(!in_array('pagos.stripe.llave_publica', CONFIGURACION_SENSIBLES, true), 'la pública no es secreta');
});

prueba('El modo se deduce de la llave cuando la llave lo indica', function (): void {
    afirmar_igual('prueba', pagos_modo_de_llave('stripe', 'sk_test_x'));
    afirmar_igual('produccion', pagos_modo_de_llave('stripe', 'pk_live_x'));
    afirmar_igual('produccion', pagos_modo_de_llave('stripe', 'rk_live_x'));
    afirmar_igual('prueba', pagos_modo_de_llave('mercadopago', 'TEST-123'));
    afirmar_igual(null, pagos_modo_de_llave('mercadopago', 'APP_USR-123'));
    afirmar_igual(null, pagos_modo_de_llave('conekta', 'key_abc'));
});

prueba_bd('Migración 004: todas inactivas en pruebas; solo superadmin configura pagos', function (): void {
    foreach (array_keys(PAGOS_PASARELAS) as $p) {
        $e = pagos_estado($p);
        afirmar(!$e['activa'], "{$p} inactiva");
        afirmar_igual('prueba', $e['modo']);
    }
    afirmar_igual([], pagos_disponibles());
    afirmar_igual(null, pagos_predeterminada());
    foreach (['superadmin' => true, 'admin' => false, 'soporte' => false, 'admin_club' => false] as $rol => $tiene) {
        $permisos = datos_permisos_de_rol((int) datos_rol_por_clave($rol)['id']);
        afirmar_igual($tiene, in_array('pagos.configurar', $permisos, true), $rol);
    }
});

prueba_bd('Formato inválido, llave de otro modo o activar sin llaves: se rechaza sin guardar nada', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $id = (int) $actor['id'];
    $r = pagos_guardar('stripe', ['modo' => 'prueba', 'llave_publica' => 'hola', 'llave_secreta' => ''], $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'formato'), 'formato');
    $r = pagos_guardar('stripe', ['modo' => 'prueba', 'llave_publica' => 'pk_live_51AbCdEfGhIjKlMnOp', 'llave_secreta' => ''], $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'PRODUCCIÓN'), 'pk_live en modo pruebas');
    $r = pagos_guardar('stripe', ['modo' => 'produccion', 'llave_publica' => 'pk_live_51AbCdEfGhIjKlMnOp', 'llave_secreta' => PRUEBA_STRIPE_SK], $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'PRUEBAS'), 'sk_test en modo producción');
    $r = pagos_guardar('conekta', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => 'key_PublicaConekta123'], $id);
    afirmar(!$r['ok'] && str_contains($r['error'], 'falta'), 'activar sin llave privada');
    afirmar(!pagos_guardar('paypal', ['modo' => 'prueba'], $id)['ok'], 'pasarela desconocida');
    afirmar(!pagos_guardar('stripe', ['modo' => 'gratis'], $id)['ok'], 'modo desconocido');
    afirmar_igual('', pagos_estado('stripe')['llave_publica'], 'nada guardado');
    afirmar_igual(null, configuracion_secreto('pagos.stripe.llave_secreta'));
});

prueba_bd('Guardar Stripe: secreto cifrado en BD, enmascarado en la UI y fuera de la auditoría', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $r = pagos_guardar('stripe', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => PRUEBA_STRIPE_PK, 'llave_secreta' => PRUEBA_STRIPE_SK], (int) $actor['id']);
    afirmar($r['ok'], $r['error'] ?? '');
    $fila = db()->query("SELECT valor, cifrado FROM configuracion WHERE clave = 'pagos.stripe.llave_secreta'")->fetch();
    afirmar_igual(1, (int) $fila['cifrado']);
    afirmar(!str_contains((string) $fila['valor'], 'SecretoMuySecreto'), 'no está en claro en la BD');
    afirmar_igual('••••9876', pagos_estado('stripe')['secretos']['llave_secreta']);
    afirmar_igual(PRUEBA_STRIPE_SK, pagos_credenciales('stripe')['llave_secreta']);
    afirmar_igual('reemplazada', $r['despues']['llave_secreta']);
    afirmar(!str_contains((string) json_encode($r), 'SecretoMuySecreto'), 'el detalle para auditoría no lleva el secreto');
    afirmar_igual(['stripe'], pagos_disponibles());
    afirmar_igual('stripe', pagos_predeterminada(), 'la única disponible es la predeterminada');

    // Guardar de nuevo sin escribir la secreta la conserva.
    afirmar(pagos_guardar('stripe', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => PRUEBA_STRIPE_PK, 'llave_secreta' => ''], (int) $actor['id'])['ok']);
    afirmar_igual(PRUEBA_STRIPE_SK, pagos_credenciales('stripe')['llave_secreta'], 'conservada');
});

prueba_bd('Probar conexión: éxito, credenciales rechazadas, sin red y modo distinto', function (): void {
    $llamadas = [];
    $r = pagos_probar('stripe', pagos_red_falsa(200, ['id' => 'acct_1', 'country' => 'MX', 'settings' => ['dashboard' => ['display_name' => 'Motoclub Demo']]], $llamadas));
    afirmar($r['ok'], $r['mensaje']);
    afirmar_igual('Motoclub Demo', $r['cuenta']);
    afirmar_igual('https://api.stripe.com/v1/account', $llamadas[0][0]);
    afirmar(in_array('Authorization: Bearer ' . PRUEBA_STRIPE_SK, $llamadas[0][1], true), 'usa la llave secreta descifrada');
    afirmar(!str_contains($r['mensaje'], PRUEBA_STRIPE_SK), 'el mensaje no expone la llave');

    $r = pagos_probar('stripe', pagos_red_falsa(200, ['id' => 'acct_1', 'country' => 'US']));
    afirmar($r['ok'] && str_contains($r['mensaje'], 'no es de México'), 'aviso de país');

    $r = pagos_probar('stripe', pagos_red_falsa(401));
    afirmar(!$r['ok'] && str_contains($r['mensaje'], 'rechazó'), '401');
    $r = pagos_probar('stripe', pagos_red_falsa(0));
    afirmar(!$r['ok'] && str_contains($r['mensaje'], 'No se pudo conectar'), 'sin red');
    $r = pagos_probar('stripe', pagos_red_falsa(500));
    afirmar(!$r['ok'] && str_contains($r['mensaje'], 'HTTP 500'), '500');

    // Llave restringida sin permiso de cuenta: reintenta con el saldo.
    $llamadas = [];
    $respuestas = [403, 200];
    $red = static function (string $url, array $cab) use (&$llamadas, &$respuestas): array {
        $llamadas[] = $url;
        return ['codigo' => array_shift($respuestas), 'cuerpo' => '{"livemode":true}', 'error' => ''];
    };
    $r = pagos_probar('stripe', $red);
    afirmar_igual('https://api.stripe.com/v1/balance', $llamadas[1] ?? '');
    afirmar(!$r['ok'] && str_contains($r['mensaje'], 'producción'), 'livemode distinto al modo');

    afirmar(!pagos_probar('conekta', pagos_red_falsa(200))['ok'], 'sin llave guardada no llama a la red');
});

prueba_bd('Mercado Pago y Conekta: guardar y probar con la API simulada', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $id = (int) $actor['id'];
    afirmar(pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => PRUEBA_MP_PUBLICA, 'llave_secreta' => PRUEBA_MP_TOKEN], $id)['ok']);
    $llamadas = [];
    $r = pagos_probar('mercadopago', pagos_red_falsa(200, ['id' => 123, 'nickname' => 'TESTCLUB', 'site_id' => 'MLM'], $llamadas));
    afirmar($r['ok'], $r['mensaje']);
    afirmar_igual('TESTCLUB (ID 123)', $r['cuenta']);
    afirmar_igual('https://api.mercadopago.com/users/me', $llamadas[0][0]);
    $r = pagos_probar('mercadopago', pagos_red_falsa(200, ['id' => 1, 'site_id' => 'MLA']));
    afirmar(str_contains($r['mensaje'], 'no es de Mercado Pago México'), 'aviso MLA');

    afirmar(pagos_guardar('conekta', ['modo' => 'produccion', 'activa' => true, 'llave_publica' => 'key_PublicaConekta123', 'llave_secreta' => 'key_PrivadaConekta456'], $id)['ok']);
    $llamadas = [];
    afirmar(pagos_probar('conekta', pagos_red_falsa(200, ['data' => []], $llamadas))['ok']);
    afirmar(in_array('Accept: application/vnd.conekta-v2.1.0+json', $llamadas[0][1], true), 'versión de la API de Conekta');
});

prueba_bd('Predeterminada: solo una disponible; cambiar llaves borra la verificación; borrar secreto', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    $id = (int) $actor['id'];
    afirmar(pagos_guardar_predeterminada('mercadopago', $id));
    afirmar_igual('mercadopago', pagos_predeterminada());
    afirmar(!pagos_guardar_predeterminada('paypal', $id), 'desconocida');

    configuracion_guardar('pagos.mercadopago.verificada_en', date('Y-m-d H:i:s'), $id);
    afirmar(pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => false, 'llave_publica' => PRUEBA_MP_PUBLICA, 'llave_secreta' => ''], $id)['ok']);
    afirmar(pagos_estado('mercadopago')['verificada_en'] !== '', 'solo desactivar no borra la verificación');
    afirmar(!pagos_guardar_predeterminada('mercadopago', $id), 'inactiva no puede ser predeterminada');
    afirmar(pagos_predeterminada() !== 'mercadopago', 'la predeterminada inactiva se ignora');

    afirmar(pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => false, 'llave_publica' => PRUEBA_MP_PUBLICA, 'llave_secreta' => 'TEST-9999999999999999-120826-ffffffffffffffff-11223344'], $id)['ok']);
    afirmar_igual('', pagos_estado('mercadopago')['verificada_en'], 'llave nueva = sin verificar');

    $r = pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => false, 'llave_publica' => PRUEBA_MP_PUBLICA, 'borrar' => ['llave_secreta']], $id);
    afirmar($r['ok'] && $r['despues']['llave_secreta'] === 'borrada');
    afirmar_igual(null, configuracion_secreto('pagos.mercadopago.llave_secreta'));
    afirmar(!pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => PRUEBA_MP_PUBLICA], $id)['ok'], 'sin token no se activa');
});

prueba_bd('Un administrador sin pagos.configurar no puede usar el endpoint', function (): void {
    simular_sesion(crear_usuario_prueba('admin', ['totp_activado_en' => date('Y-m-d H:i:s')]));
    afirmar(Auth::tienePermiso('configuracion.ver'), 've la configuración');
    afirmar_excepcion(AccesoDenegado::class, static fn () => Auth::requirePermiso('pagos.configurar'));
    $codigo = (string) file_get_contents(RAIZ . '/auth/pagos.php');
    afirmar(str_contains($codigo, "Auth::requirePermiso('pagos.configurar')"), 'el endpoint exige el permiso');
    afirmar(strpos($codigo, 'post_exigir') < strpos($codigo, 'requirePermiso'), 'CSRF antes que la acción');
});
