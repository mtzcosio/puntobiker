<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Webhooks de pagos: firmas de Stripe, Mercado Pago y Conekta; confirmación
// con la API (red simulada); idempotencia; reintentos; modo; avisos falsos.

const PRUEBA_WHSEC = 'whsec_PruebaFirmaStripe1234567890';
const PRUEBA_MP_SECRETO = 'ClaveSecretaMercadoPago0123456789';

/**
 * Red simulada por URL: [url => [codigo, json]]. Anota las URLs llamadas.
 * Una URL no listada responde 404.
 */
function webhook_red_falsa(array $rutas, array &$llamadas = []): callable
{
    return static function (string $url, array $cabeceras) use ($rutas, &$llamadas): array {
        $llamadas[] = $url;
        [$codigo, $json] = $rutas[$url] ?? [404, ['error' => 'not found']];
        return ['codigo' => $codigo, 'cuerpo' => (string) json_encode($json), 'error' => ''];
    };
}

function webhook_firmar_stripe(string $cuerpo, string $secreto, ?int $t = null): string
{
    $t ??= time();
    return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $cuerpo, $secreto);
}

/** Par de llaves RSA para simular la firma de Conekta (null si OpenSSL no puede generarlas). */
function webhook_llaves_rsa(): ?array
{
    $opciones = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
    if (is_file($cnf)) {
        $opciones['config'] = $cnf;
    }
    $llave = @openssl_pkey_new($opciones);
    if ($llave === false) {
        return null;
    }
    openssl_pkey_export($llave, $privada, null, $opciones);
    return ['privada' => $privada, 'publica' => openssl_pkey_get_details($llave)['key']];
}

function webhook_contar(string $pasarela, string $eventoId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM pagos_eventos WHERE pasarela = ? AND evento_id = ?');
    $st->execute([$pasarela, $eventoId]);
    return (int) $st->fetchColumn();
}

function webhook_fila(string $pasarela, string $eventoId): array
{
    $st = db()->prepare('SELECT * FROM pagos_eventos WHERE pasarela = ? AND evento_id = ?');
    $st->execute([$pasarela, $eventoId]);
    return (array) $st->fetch();
}

// --- Firmas (sin BD) --------------------------------------------------------

prueba('Firma de Stripe: válida, otro secreto, cuerpo alterado, vieja y mal formada', function (): void {
    $cuerpo = '{"id":"evt_1","type":"checkout.session.completed"}';
    $ahora = 1_800_000_000;
    $firma = webhook_firmar_stripe($cuerpo, PRUEBA_WHSEC, $ahora);
    afirmar(webhook_firma_stripe($cuerpo, $firma, PRUEBA_WHSEC, $ahora), 'válida');
    afirmar(webhook_firma_stripe($cuerpo, 't=' . $ahora . ',v1=00ff,' . substr($firma, strpos($firma, 'v1=')), PRUEBA_WHSEC, $ahora), 'una de varias v1');
    afirmar(!webhook_firma_stripe($cuerpo, $firma, 'whsec_otro', $ahora), 'otro secreto');
    afirmar(!webhook_firma_stripe($cuerpo . ' ', $firma, PRUEBA_WHSEC, $ahora), 'cuerpo alterado');
    afirmar(!webhook_firma_stripe($cuerpo, $firma, PRUEBA_WHSEC, $ahora + 301), 'más de 5 minutos');
    afirmar(!webhook_firma_stripe($cuerpo, 'basura', PRUEBA_WHSEC, $ahora), 'mal formada');
    afirmar(!webhook_firma_stripe($cuerpo, $firma, '', $ahora), 'sin secreto');
});

prueba('Firma de Mercado Pago: manifiesto id;request-id;ts y data.id en minúsculas', function (): void {
    $ts = '1704908010';
    $v1 = hash_hmac('sha256', 'id:abc123;request-id:req-9;ts:' . $ts . ';', PRUEBA_MP_SECRETO);
    afirmar(webhook_firma_mercadopago("ts={$ts},v1={$v1}", 'req-9', 'ABC123', PRUEBA_MP_SECRETO), 'alfanumérico a minúsculas');
    afirmar(!webhook_firma_mercadopago("ts={$ts},v1={$v1}", 'req-OTRA', 'ABC123', PRUEBA_MP_SECRETO), 'otro request-id');
    $sinId = hash_hmac('sha256', 'request-id:req-9;ts:' . $ts . ';', PRUEBA_MP_SECRETO);
    afirmar(webhook_firma_mercadopago("ts={$ts},v1={$sinId}", 'req-9', '', PRUEBA_MP_SECRETO), 'omite la parte que no viene');
    afirmar(!webhook_firma_mercadopago("v1={$v1}", 'req-9', 'abc123', PRUEBA_MP_SECRETO), 'sin ts');
});

prueba('Firma de Conekta: RSA-SHA256 con la llave pública de webhooks', function (): void {
    $llaves = webhook_llaves_rsa();
    afirmar($llaves !== null, 'OpenSSL no pudo generar llaves RSA');
    $cuerpo = '{"id":"evt_c1","type":"order.paid"}';
    openssl_sign($cuerpo, $firma, $llaves['privada'], OPENSSL_ALGO_SHA256);
    afirmar(webhook_firma_conekta($cuerpo, base64_encode($firma), $llaves['publica']), 'válida');
    afirmar(!webhook_firma_conekta($cuerpo . 'x', base64_encode($firma), $llaves['publica']), 'cuerpo alterado');
    afirmar(!webhook_firma_conekta($cuerpo, 'no-es-base64!!', $llaves['publica']), 'digest inválido');
    afirmar(!webhook_firma_conekta($cuerpo, base64_encode($firma), 'no es pem'), 'llave inválida');
});

prueba('webhook_query conserva data.id (PHP lo convertiría en data_id)', function (): void {
    afirmar_igual(['data.id' => '123', 'type' => 'payment'], webhook_query('data.id=123&type=payment'));
    afirmar_igual([], webhook_query(''));
});

// --- Procesamiento con BD ---------------------------------------------------

prueba_bd('Sin llave secreta: 503 para que la pasarela reintente; JSON inválido: 400', function (): void {
    // prueba_16 deja Mercado Pago sin llave secreta.
    afirmar_igual(null, configuracion_secreto('pagos.mercadopago.llave_secreta'), 'precondición');
    afirmar_igual(503, webhook_procesar('mercadopago', '{}', [], [], webhook_red_falsa([]))['codigo']);
    $actor = crear_usuario_prueba('superadmin');
    afirmar(pagos_guardar('stripe', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => 'pk_test_51AbCdEfGhIjKlMnOp', 'llave_secreta' => 'sk_test_51SecretoWebhook0001', 'webhook_secreto' => PRUEBA_WHSEC], (int) $actor['id'])['ok']);
    afirmar_igual(400, webhook_procesar('stripe', 'no-json', [], [], webhook_red_falsa([]))['codigo']);
    afirmar_igual(400, webhook_procesar('stripe', '{"type":"x"}', ['stripe-signature' => webhook_firmar_stripe('{"type":"x"}', PRUEBA_WHSEC)], [], webhook_red_falsa([]))['codigo'], 'sin id');
    afirmar_igual(404, webhook_procesar('paypal', '{}', [])['codigo']);
});

prueba_bd('Stripe: firma inválida 401 sin registrar; válida se confirma con la API y se registra', function (): void {
    $cuerpo = (string) json_encode(['id' => 'evt_ok1', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_FALSO', 'amount_total' => 99999]]]);
    $llamadas = [];
    $r = webhook_procesar('stripe', $cuerpo, ['stripe-signature' => webhook_firmar_stripe($cuerpo, 'whsec_otroSecreto1234')], [], webhook_red_falsa([], $llamadas));
    afirmar_igual(401, $r['codigo']);
    afirmar_igual([], $llamadas, 'no consulta la API con firma inválida');
    afirmar_igual(0, webhook_contar('stripe', 'evt_ok1'));

    $api = ['https://api.stripe.com/v1/events/evt_ok1' => [200, ['id' => 'evt_ok1', 'type' => 'checkout.session.completed', 'livemode' => false,
        'data' => ['object' => ['id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 35000, 'currency' => 'mxn', 'client_reference_id' => 'cuota-2026-15']]]]];
    $r = webhook_procesar('stripe', $cuerpo, ['stripe-signature' => webhook_firmar_stripe($cuerpo, PRUEBA_WHSEC)], [], webhook_red_falsa($api));
    afirmar_igual(200, $r['codigo']);
    afirmar_igual('registrado', $r['resultado']);
    $fila = webhook_fila('stripe', 'evt_ok1');
    afirmar_igual('cs_test_1', $fila['referencia'], 'datos de la API, no del aviso');
    afirmar_igual('350.00', $fila['monto'], 'monto de la API (no los 999.99 del aviso)');
    afirmar_igual('MXN', $fila['moneda']);
    afirmar_igual('paid', $fila['estado']);
    afirmar_igual('cuota-2026-15', $fila['referencia_externa']);
    afirmar_igual('valida', $fila['firma']);
    afirmar_igual('prueba', $fila['modo']);

    // Duplicado: no vuelve a consultar ni a registrar.
    $llamadas = [];
    $r = webhook_procesar('stripe', $cuerpo, ['stripe-signature' => webhook_firmar_stripe($cuerpo, PRUEBA_WHSEC)], [], webhook_red_falsa($api, $llamadas));
    afirmar_igual(200, $r['codigo']);
    afirmar_igual('duplicado', $r['resultado']);
    afirmar_igual([], $llamadas);
    afirmar_igual(1, webhook_contar('stripe', 'evt_ok1'));
});

prueba_bd('Stripe: API caída = 503 y error registrado; el reintento lo completa (intentos = 2)', function (): void {
    $cuerpo = (string) json_encode(['id' => 'evt_reintento', 'type' => 'checkout.session.async_payment_succeeded']);
    $cab = ['stripe-signature' => webhook_firmar_stripe($cuerpo, PRUEBA_WHSEC)];
    $r = webhook_procesar('stripe', $cuerpo, $cab, [], webhook_red_falsa(['https://api.stripe.com/v1/events/evt_reintento' => [500, []]]));
    afirmar_igual(503, $r['codigo']);
    afirmar_igual('error', webhook_fila('stripe', 'evt_reintento')['resultado']);
    $api = ['https://api.stripe.com/v1/events/evt_reintento' => [200, ['type' => 'checkout.session.async_payment_succeeded', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_2', 'payment_status' => 'paid', 'amount_total' => 1000, 'currency' => 'mxn']]]]];
    afirmar_igual(200, webhook_procesar('stripe', $cuerpo, $cab, [], webhook_red_falsa($api))['codigo']);
    $fila = webhook_fila('stripe', 'evt_reintento');
    afirmar_igual('registrado', $fila['resultado']);
    afirmar_igual(2, (int) $fila['intentos']);
});

prueba_bd('Stripe: evento de producción con la pasarela en pruebas se registra como ignorado', function (): void {
    $cuerpo = (string) json_encode(['id' => 'evt_live', 'type' => 'checkout.session.completed']);
    $api = ['https://api.stripe.com/v1/events/evt_live' => [200, ['type' => 'checkout.session.completed', 'livemode' => true, 'data' => ['object' => ['id' => 'cs_live_1']]]]];
    $r = webhook_procesar('stripe', $cuerpo, ['stripe-signature' => webhook_firmar_stripe($cuerpo, PRUEBA_WHSEC)], [], webhook_red_falsa($api));
    afirmar_igual('ignorado', $r['resultado']);
    afirmar(str_contains(webhook_fila('stripe', 'evt_live')['detalle'], 'producción'));
});

prueba_bd('Mercado Pago sin secreto: el evento real se acepta (confirmado por API); el falso no se registra', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    afirmar(pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => 'TEST-1a2b3c4d-5e6f-7a8b-9c0d-ef1234567890', 'llave_secreta' => 'TEST-1234567890123456-120826-abcdef0123456789-99887766'], (int) $actor['id'])['ok']);
    $cuerpo = (string) json_encode(['id' => 9001, 'type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => '555']]);
    $api = ['https://api.mercadopago.com/v1/payments/555' => [200, ['id' => 555, 'status' => 'approved', 'transaction_amount' => 250.5, 'currency_id' => 'MXN', 'external_reference' => 'cuota-7', 'live_mode' => false]]];
    $r = webhook_procesar('mercadopago', $cuerpo, ['x-request-id' => 'r1'], ['data.id' => '555', 'type' => 'payment'], webhook_red_falsa($api));
    afirmar_igual(200, $r['codigo']);
    $fila = webhook_fila('mercadopago', '9001');
    afirmar_igual('approved', $fila['estado']);
    afirmar_igual('250.50', $fila['monto']);
    afirmar_igual('cuota-7', $fila['referencia_externa']);
    afirmar_igual('no_configurada', $fila['firma']);

    // Pago inventado: la API no lo conoce → 400 y nada en la bitácora.
    $falso = (string) json_encode(['id' => 9002, 'type' => 'payment', 'data' => ['id' => '999']]);
    afirmar_igual(400, webhook_procesar('mercadopago', $falso, [], ['data.id' => '999'], webhook_red_falsa([]))['codigo']);
    afirmar_igual(0, webhook_contar('mercadopago', '9002'));
    // data.id no numérico.
    afirmar_igual(400, webhook_procesar('mercadopago', (string) json_encode(['id' => 9003, 'type' => 'payment', 'data' => ['id' => '../x']]), [], [], webhook_red_falsa([]))['codigo']);
    // Otro tipo sin firma: 200 pero no se guarda.
    $r = webhook_procesar('mercadopago', (string) json_encode(['id' => 9004, 'type' => 'merchant_order']), [], [], webhook_red_falsa([]));
    afirmar(200 === $r['codigo'] && webhook_contar('mercadopago', '9004') === 0, 'tipo no usado sin firma');
});

prueba_bd('Mercado Pago con secreto: la firma es obligatoria', function (): void {
    $actor = crear_usuario_prueba('superadmin');
    afirmar(pagos_guardar('mercadopago', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => 'TEST-1a2b3c4d-5e6f-7a8b-9c0d-ef1234567890', 'webhook_secreto' => PRUEBA_MP_SECRETO], (int) $actor['id'])['ok']);
    $cuerpo = (string) json_encode(['id' => 9100, 'type' => 'payment', 'data' => ['id' => '777']]);
    $api = ['https://api.mercadopago.com/v1/payments/777' => [200, ['id' => 777, 'status' => 'pending', 'live_mode' => false]]];
    afirmar_igual(401, webhook_procesar('mercadopago', $cuerpo, ['x-request-id' => 'r2'], ['data.id' => '777'], webhook_red_falsa($api))['codigo'], 'sin x-signature');
    $ts = (string) time();
    $v1 = hash_hmac('sha256', "id:777;request-id:r2;ts:{$ts};", PRUEBA_MP_SECRETO);
    $r = webhook_procesar('mercadopago', $cuerpo, ['x-request-id' => 'r2', 'x-signature' => "ts={$ts},v1={$v1}"], ['data.id' => '777'], webhook_red_falsa($api));
    afirmar_igual(200, $r['codigo']);
    afirmar_igual('valida', webhook_fila('mercadopago', '9100')['firma']);
});

prueba_bd('Conekta: ping ignorado, order.paid firmado y charge.paid usa su order_id', function (): void {
    $llaves = webhook_llaves_rsa();
    afirmar($llaves !== null, 'OpenSSL no pudo generar llaves RSA');
    $actor = crear_usuario_prueba('superadmin');
    $g = pagos_guardar('conekta', ['modo' => 'prueba', 'activa' => true, 'llave_publica' => 'key_PublicaConekta123', 'llave_secreta' => 'key_PrivadaConekta456', 'webhook_llave_publica' => $llaves['publica']], (int) $actor['id']);
    afirmar($g['ok'], $g['error'] ?? '');
    afirmar(!pagos_guardar('conekta', ['modo' => 'prueba', 'webhook_llave_publica' => "-----BEGIN PUBLIC KEY-----\nAAAA\n-----END PUBLIC KEY-----"], (int) $actor['id'])['ok'], 'PEM con formato pero inválido');

    $firmar = static function (string $cuerpo) use ($llaves): array {
        openssl_sign($cuerpo, $f, $llaves['privada'], OPENSSL_ALGO_SHA256);
        return ['digest' => base64_encode($f)];
    };
    $ping = '{"id":"evt_ping","type":"webhook_ping"}';
    $r = webhook_procesar('conekta', $ping, $firmar($ping), [], webhook_red_falsa([]));
    afirmar_igual('ignorado', $r['resultado']);

    $orden = ['https://api.conekta.io/orders/ord_2abcDEF123' => [200, ['id' => 'ord_2abcDEF123', 'payment_status' => 'paid', 'amount' => 50000, 'currency' => 'MXN', 'livemode' => false, 'metadata' => ['referencia' => 'cuota-9']]]];
    $cuerpo = (string) json_encode(['id' => 'evt_c_paid', 'type' => 'order.paid', 'data' => ['object' => ['id' => 'ord_2abcDEF123']]]);
    afirmar_igual(401, webhook_procesar('conekta', $cuerpo, ['digest' => 'AAAA'], [], webhook_red_falsa($orden))['codigo'], 'firma falsa');
    $r = webhook_procesar('conekta', $cuerpo, $firmar($cuerpo), [], webhook_red_falsa($orden));
    afirmar_igual('registrado', $r['resultado']);
    $fila = webhook_fila('conekta', 'evt_c_paid');
    afirmar_igual('500.00', $fila['monto']);
    afirmar_igual('cuota-9', $fila['referencia_externa']);

    $llamadas = [];
    $cargo = (string) json_encode(['id' => 'evt_c_charge', 'type' => 'charge.paid', 'data' => ['object' => ['id' => 'chr_1', 'order_id' => 'ord_2abcDEF123']]]);
    afirmar_igual(200, webhook_procesar('conekta', $cargo, $firmar($cargo), [], webhook_red_falsa($orden, $llamadas))['codigo']);
    afirmar_igual(['https://api.conekta.io/orders/ord_2abcDEF123'], $llamadas);
});

prueba('Los webhooks no abren sesión y delegan en webhook_atender()', function (): void {
    foreach (['stripe', 'mercadopago', 'conekta'] as $p) {
        $codigo = (string) file_get_contents(RAIZ . "/webhooks/{$p}.php");
        afirmar(strpos($codigo, 'SIN_SESION') < strpos($codigo, 'bootstrap.php'), "{$p}: SIN_SESION antes del bootstrap");
        afirmar(str_contains($codigo, "webhook_atender('{$p}')"), $p);
    }
    afirmar(str_ends_with(webhook_url('conekta'), '/webhooks/conekta.php'));
});
