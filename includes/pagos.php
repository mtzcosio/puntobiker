<?php
declare(strict_types=1);

/*
 * Pasarelas de pago: Stripe, Mercado Pago y Conekta.
 *
 * Aquí solo vive la CONFIGURACIÓN (credenciales cifradas, modo, activación,
 * pasarela predeterminada) y la prueba de conexión. El cobro se hará en el
 * módulo de cobros con los formularios alojados por cada pasarela: el portal
 * nunca recibe ni guarda datos de tarjeta (fuera del alcance de PCI DSS).
 *
 * Claves en la tabla configuracion:  pagos.predeterminada
 *   pagos.<pasarela>.activa | modo | llave_publica | verificada_en | cuenta
 *   pagos.<pasarela>.llave_secreta | webhook_secreto   (cifradas)
 */

const PAGOS_MODOS = ['prueba' => 'Pruebas (sandbox)', 'produccion' => 'Producción (cobros reales)'];

/**
 * Definición de cada pasarela. Campo 'secreto' => se cifra y nunca se muestra.
 * Campo 'opcional' => puede quedar vacío aunque la pasarela esté activa.
 */
const PAGOS_PASARELAS = [
    'stripe' => [
        'nombre' => 'Stripe',
        'descripcion' => 'Tarjetas de crédito y débito, OXXO y transferencias SPEI.',
        'panel' => 'https://dashboard.stripe.com/apikeys',
        'panel_webhooks' => 'Desarrolladores → Webhooks → Agregar destino',
        'eventos' => ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'charge.refunded'],
        'campos' => [
            'llave_publica' => ['etiqueta' => 'Llave publicable', 'ejemplo' => 'pk_test_…', 'patron' => '/^pk_(test|live)_[A-Za-z0-9]{10,250}$/'],
            'llave_secreta' => ['etiqueta' => 'Llave secreta o restringida', 'ejemplo' => 'sk_test_… o rk_test_…', 'patron' => '/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,250}$/', 'secreto' => true],
            'webhook_secreto' => ['etiqueta' => 'Secreto de firma del webhook', 'ejemplo' => 'whsec_…', 'patron' => '/^whsec_[A-Za-z0-9+\/=]{10,250}$/', 'secreto' => true, 'opcional' => true],
        ],
    ],
    'mercadopago' => [
        'nombre' => 'Mercado Pago',
        'descripcion' => 'Tarjetas, saldo de Mercado Pago, OXXO y meses sin intereses.',
        'panel' => 'https://www.mercadopago.com.mx/developers/panel/app',
        'panel_webhooks' => 'Tus integraciones → tu aplicación → Webhooks → Configurar notificaciones (modo prueba y modo productivo)',
        'eventos' => ['Pagos (payment)', 'Contracargos (opcional)'],
        'campos' => [
            'llave_publica' => ['etiqueta' => 'Public Key', 'ejemplo' => 'APP_USR-… o TEST-…', 'patron' => '/^(TEST|APP_USR)-[A-Za-z0-9\-]{20,250}$/'],
            'llave_secreta' => ['etiqueta' => 'Access Token', 'ejemplo' => 'APP_USR-… o TEST-…', 'patron' => '/^(TEST|APP_USR)-[A-Za-z0-9\-]{20,250}$/', 'secreto' => true],
            'webhook_secreto' => ['etiqueta' => 'Clave secreta de notificaciones (webhooks)', 'ejemplo' => 'la que muestra Mercado Pago al configurar webhooks', 'patron' => '/^[A-Za-z0-9]{16,250}$/', 'secreto' => true, 'opcional' => true],
        ],
    ],
    'conekta' => [
        'nombre' => 'Conekta',
        'descripcion' => 'Tarjetas, OXXO Pay y SPEI. Pasarela mexicana.',
        'panel' => 'https://panel.conekta.com/developers/api-keys',
        'panel_webhooks' => 'Desarrolladores → Webhooks → Agregar webhook',
        'eventos' => ['order.paid', 'order.pending_payment', 'order.expired', 'order.canceled', 'order.refunded', 'charge.chargeback.created'],
        'campos' => [
            'llave_publica' => ['etiqueta' => 'Llave pública', 'ejemplo' => 'key_…', 'patron' => '/^key_[A-Za-z0-9]{10,250}$/'],
            'llave_secreta' => ['etiqueta' => 'Llave privada', 'ejemplo' => 'key_…', 'patron' => '/^key_[A-Za-z0-9]{10,250}$/', 'secreto' => true],
            'webhook_llave_publica' => ['etiqueta' => 'Llave pública de webhooks (PEM)', 'ejemplo' => '-----BEGIN PUBLIC KEY----- …', 'patron' => '/^-----BEGIN PUBLIC KEY-----\n[A-Za-z0-9+\/=\n]+\n-----END PUBLIC KEY-----$/', 'opcional' => true, 'multilinea' => true],
        ],
    ],
];

/** Claves de configuración cifradas (las usa CONFIGURACION_SENSIBLES). */
function pagos_claves_sensibles(): array
{
    $claves = [];
    foreach (PAGOS_PASARELAS as $p => $def) {
        foreach ($def['campos'] as $campo => $c) {
            if (!empty($c['secreto'])) {
                $claves[] = "pagos.{$p}.{$campo}";
            }
        }
    }
    return $claves;
}

function pagos_existe(string $pasarela): bool
{
    return isset(PAGOS_PASARELAS[$pasarela]);
}

/**
 * Estado de una pasarela para la UI. Los secretos solo como máscara (••••1234).
 *
 * @return array{activa:bool,modo:string,llave_publica:string,verificada_en:string,cuenta:string,secretos:array<string,string>,publicos:array<string,string>,completa:bool}
 */
function pagos_estado(string $pasarela): array
{
    $cfg = configuracion_activa();
    $base = "pagos.{$pasarela}.";
    $secretos = [];
    $publicos = [];
    $completa = true;
    foreach (PAGOS_PASARELAS[$pasarela]['campos'] as $campo => $c) {
        $valor = (string) ($cfg[$base . $campo] ?? '');
        if (!empty($c['secreto'])) {
            $secretos[$campo] = $valor;
        } else {
            $publicos[$campo] = $valor;
        }
        if (empty($c['opcional']) && $valor === '') {
            $completa = false;
        }
    }
    $modo = (string) ($cfg[$base . 'modo'] ?? 'prueba');
    return [
        'activa' => ($cfg[$base . 'activa'] ?? '0') === '1',
        'modo' => isset(PAGOS_MODOS[$modo]) ? $modo : 'prueba',
        'llave_publica' => (string) ($cfg[$base . 'llave_publica'] ?? ''),
        'verificada_en' => (string) ($cfg[$base . 'verificada_en'] ?? ''),
        'cuenta' => (string) ($cfg[$base . 'cuenta'] ?? ''),
        'secretos' => $secretos,
        'publicos' => $publicos,
        'completa' => $completa,
    ];
}

/** Credenciales descifradas. SOLO para hablar con la pasarela, nunca para la UI ni logs. */
function pagos_credenciales(string $pasarela): array
{
    $credenciales = [];
    foreach (PAGOS_PASARELAS[$pasarela]['campos'] as $campo => $c) {
        $credenciales[$campo] = !empty($c['secreto'])
            ? (string) configuracion_secreto("pagos.{$pasarela}.{$campo}")
            : configuracion_valor("pagos.{$pasarela}.{$campo}");
    }
    return $credenciales;
}

/** Pasarelas activas y con credenciales completas, en el orden de PAGOS_PASARELAS. */
function pagos_disponibles(): array
{
    return array_values(array_filter(array_keys(PAGOS_PASARELAS), static function (string $p): bool {
        $estado = pagos_estado($p);
        return $estado['activa'] && $estado['completa'];
    }));
}

/** Pasarela predeterminada si sigue disponible; si no, la primera disponible o null. */
function pagos_predeterminada(): ?string
{
    $disponibles = pagos_disponibles();
    $elegida = configuracion_valor('pagos.predeterminada');
    if (in_array($elegida, $disponibles, true)) {
        return $elegida;
    }
    return $disponibles[0] ?? null;
}

/**
 * Modo que revela la propia llave: Stripe (test/live) y Mercado Pago (TEST-).
 * null = la llave no lo indica (Conekta, o APP_USR de Mercado Pago, que también
 * se usa en cuentas de prueba).
 */
function pagos_modo_de_llave(string $pasarela, string $llave): ?string
{
    if ($pasarela === 'stripe' && preg_match('/^(pk|sk|rk)_(test|live)_/', $llave, $m)) {
        return $m[2] === 'live' ? 'produccion' : 'prueba';
    }
    if ($pasarela === 'mercadopago' && str_starts_with($llave, 'TEST-')) {
        return 'prueba';
    }
    return null;
}

/**
 * Valida y guarda la configuración de una pasarela.
 *
 * $entrada: activa (bool), modo, llave_publica, y por cada secreto su valor
 * nuevo ('' = conservar el guardado); 'borrar' => lista de secretos a borrar.
 *
 * @return array{ok:bool,error?:string,antes?:array,despues?:array}
 */
function pagos_guardar(string $pasarela, array $entrada, int $actorId): array
{
    if (!pagos_existe($pasarela)) {
        return ['ok' => false, 'error' => 'Pasarela no válida.'];
    }
    $def = PAGOS_PASARELAS[$pasarela];
    $nombre = $def['nombre'];
    $modo = (string) ($entrada['modo'] ?? '');
    if (!isset(PAGOS_MODOS[$modo])) {
        return ['ok' => false, 'error' => 'Modo no válido.'];
    }
    $activa = (bool) ($entrada['activa'] ?? false);
    $borrar = array_values(array_filter((array) ($entrada['borrar'] ?? []), 'is_string'));
    $actuales = pagos_credenciales($pasarela);

    // Valor final de cada campo y validación de formato.
    $finales = [];
    $nuevosSecretos = [];
    foreach ($def['campos'] as $campo => $c) {
        $valor = trim(str_replace(["\r\n", "\r"], "\n", (string) ($entrada[$campo] ?? '')));
        if (!empty($c['secreto'])) {
            if ($valor !== '') {
                $nuevosSecretos[$campo] = $valor;
            } elseif (in_array($campo, $borrar, true)) {
                $nuevosSecretos[$campo] = '';
            }
            $valor = $nuevosSecretos[$campo] ?? $actuales[$campo];
            $esNuevo = isset($nuevosSecretos[$campo]) && $nuevosSecretos[$campo] !== '';
        } else {
            $esNuevo = true;
        }
        if ($valor !== '' && $esNuevo && !preg_match($c['patron'], $valor)) {
            return ['ok' => false, 'error' => "{$nombre}: «{$c['etiqueta']}» no tiene el formato esperado ({$c['ejemplo']})."];
        }
        if ($campo === 'webhook_llave_publica' && $valor !== '' && (!function_exists('openssl_pkey_get_public') || openssl_pkey_get_public($valor) === false)) {
            return ['ok' => false, 'error' => "{$nombre}: la llave pública de webhooks no es una llave PEM válida."];
        }
        if ($activa && $valor === '' && empty($c['opcional'])) {
            return ['ok' => false, 'error' => "{$nombre}: para activarla falta «{$c['etiqueta']}»."];
        }
        $finales[$campo] = $valor;
    }

    // Las llaves que revelan su modo deben coincidir con el modo elegido.
    foreach (['llave_publica', 'llave_secreta'] as $campo) {
        $modoLlave = $finales[$campo] === '' ? null : pagos_modo_de_llave($pasarela, $finales[$campo]);
        if ($modoLlave !== null && $modoLlave !== $modo) {
            return ['ok' => false, 'error' => "{$nombre}: «{$def['campos'][$campo]['etiqueta']}» es de " . ($modoLlave === 'prueba' ? 'PRUEBAS' : 'PRODUCCIÓN') . ' pero el modo elegido es ' . ($modo === 'prueba' ? 'pruebas' : 'producción') . '.'];
        }
    }

    if ($nuevosSecretos !== [] && !cifrado_disponible()) {
        return ['ok' => false, 'error' => 'Falta APP_CLAVE: las llaves secretas no se pueden guardar de forma segura.'];
    }

    $base = "pagos.{$pasarela}.";
    $estadoAntes = pagos_estado($pasarela);
    $antes = ['activa' => $estadoAntes['activa'] ? '1' : '0', 'modo' => $estadoAntes['modo']] + $estadoAntes['publicos'];
    $despues = ['activa' => $activa ? '1' : '0', 'modo' => $modo] + array_intersect_key($finales, $estadoAntes['publicos']);
    // Solo modo y llaves de API invalidan la verificación (no los datos del webhook).
    $credencialesCambiaron = $despues['modo'] !== $antes['modo'] || $despues['llave_publica'] !== $antes['llave_publica'] || isset($nuevosSecretos['llave_secreta']);

    db()->beginTransaction();
    try {
        foreach ($despues as $campo => $valor) {
            configuracion_guardar($base . $campo, $valor, $actorId);
        }
        foreach ($nuevosSecretos as $campo => $valor) {
            configuracion_guardar($base . $campo, $valor, $actorId);
        }
        // Credenciales distintas = la verificación anterior ya no vale.
        if ($credencialesCambiaron) {
            configuracion_guardar($base . 'verificada_en', '', $actorId);
            configuracion_guardar($base . 'cuenta', '', $actorId);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    // Para auditoría: solo lo que cambió, y de los secretos únicamente el hecho.
    $cambiosAntes = [];
    $cambiosDespues = [];
    foreach ($despues as $campo => $valor) {
        if ($antes[$campo] !== $valor) {
            $cambiosAntes[$campo] = $antes[$campo];
            $cambiosDespues[$campo] = $valor;
        }
    }
    foreach ($nuevosSecretos as $campo => $valor) {
        $cambiosDespues[$campo] = $valor === '' ? 'borrada' : 'reemplazada';
    }
    return ['ok' => true, 'antes' => $cambiosAntes, 'despues' => $cambiosDespues];
}

/** Guarda la pasarela predeterminada ('' = ninguna). Debe estar disponible. */
function pagos_guardar_predeterminada(string $pasarela, int $actorId): bool
{
    if ($pasarela !== '' && !in_array($pasarela, pagos_disponibles(), true)) {
        return false;
    }
    configuracion_guardar('pagos.predeterminada', $pasarela, $actorId);
    return true;
}

// ---------------------------------------------------------------------------
// Prueba de conexión
// ---------------------------------------------------------------------------

/**
 * GET HTTPS mínimo con cURL (verifica certificado, sin redirecciones).
 *
 * @param list<string> $cabeceras
 * @return array{codigo:int,cuerpo:string,error:string}
 */
function pagos_http_get(string $url, array $cabeceras): array
{
    if (!function_exists('curl_init')) {
        return ['codigo' => 0, 'cuerpo' => '', 'error' => 'El servidor no tiene la extensión cURL.'];
    }
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $cabeceras,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'Puntobiker/1.0',
    ]);
    $cuerpo = curl_exec($c);
    $resultado = [
        'codigo' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE),
        'cuerpo' => is_string($cuerpo) ? $cuerpo : '',
        'error' => curl_error($c),
    ];
    curl_close($c);
    return $resultado;
}

/**
 * Comprueba las credenciales guardadas contra la API de la pasarela.
 * $http permite sustituir la red en las pruebas: fn(string $url, array $cabeceras): array.
 *
 * @return array{ok:bool,mensaje:string,cuenta?:string}
 */
function pagos_probar(string $pasarela, ?callable $http = null): array
{
    if (!pagos_existe($pasarela)) {
        return ['ok' => false, 'mensaje' => 'Pasarela no válida.'];
    }
    $http ??= 'pagos_http_get';
    $nombre = PAGOS_PASARELAS[$pasarela]['nombre'];
    $credenciales = pagos_credenciales($pasarela);
    $secreta = $credenciales['llave_secreta'];
    if ($secreta === '') {
        return ['ok' => false, 'mensaje' => "Primero guarda la llave secreta de {$nombre}."];
    }
    $modo = pagos_estado($pasarela)['modo'];

    [$url, $cabeceras] = match ($pasarela) {
        'stripe' => ['https://api.stripe.com/v1/account', ['Authorization: Bearer ' . $secreta]],
        'mercadopago' => ['https://api.mercadopago.com/users/me', ['Authorization: Bearer ' . $secreta]],
        'conekta' => ['https://api.conekta.io/customers?limit=1', ['Authorization: Bearer ' . $secreta, 'Accept: application/vnd.conekta-v2.1.0+json', 'Accept-Language: es']],
    };
    $r = $http($url, $cabeceras);

    // Llave restringida de Stripe sin permiso de leer la cuenta: se prueba con el saldo.
    if ($pasarela === 'stripe' && $r['codigo'] === 403) {
        $r = $http('https://api.stripe.com/v1/balance', ['Authorization: Bearer ' . $secreta]);
    }

    if ($r['codigo'] === 0) {
        error_log("[pagos] {$nombre}: sin conexión: {$r['error']}");
        return ['ok' => false, 'mensaje' => "No se pudo conectar con {$nombre}. Revisa la conexión del servidor e intenta de nuevo."];
    }
    if (in_array($r['codigo'], [401, 403], true)) {
        return ['ok' => false, 'mensaje' => "{$nombre} rechazó las credenciales. Verifica que copiaste la llave completa y que corresponde al modo elegido."];
    }
    if ($r['codigo'] !== 200) {
        error_log("[pagos] {$nombre}: HTTP {$r['codigo']}");
        return ['ok' => false, 'mensaje' => "{$nombre} respondió con un error inesperado (HTTP {$r['codigo']}). Intenta más tarde."];
    }

    $datos = json_decode($r['cuerpo'], true);
    $datos = is_array($datos) ? $datos : [];
    $avisos = [];
    $cuenta = '';
    switch ($pasarela) {
        case 'stripe':
            $cuenta = (string) ($datos['settings']['dashboard']['display_name'] ?? $datos['business_profile']['name'] ?? $datos['email'] ?? $datos['id'] ?? '');
            if (isset($datos['country']) && $datos['country'] !== 'MX') {
                $avisos[] = 'la cuenta no es de México (' . $datos['country'] . ')';
            }
            if (isset($datos['livemode']) && ($datos['livemode'] ? 'produccion' : 'prueba') !== $modo) {
                return ['ok' => false, 'mensaje' => 'Stripe indica que la llave es de ' . ($datos['livemode'] ? 'producción' : 'pruebas') . ', distinto al modo elegido.'];
            }
            break;
        case 'mercadopago':
            $cuenta = trim((string) ($datos['nickname'] ?? '') . (isset($datos['id']) ? ' (ID ' . $datos['id'] . ')' : ''));
            if (isset($datos['site_id']) && $datos['site_id'] !== 'MLM') {
                $avisos[] = 'la cuenta no es de Mercado Pago México (' . $datos['site_id'] . ')';
            }
            break;
        case 'conekta':
            $cuenta = 'Llave privada válida';
            break;
    }
    $cuenta = mb_substr(strip_tags($cuenta), 0, 120);
    return [
        'ok' => true,
        'cuenta' => $cuenta,
        'mensaje' => "Conexión con {$nombre} correcta" . ($cuenta !== '' ? ": {$cuenta}" : '') . '.' . ($avisos ? ' Atención: ' . implode('; ', $avisos) . '.' : ''),
    ];
}
