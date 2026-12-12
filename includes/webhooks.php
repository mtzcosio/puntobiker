<?php
declare(strict_types=1);

/*
 * Webhooks de pagos: webhooks/stripe.php, webhooks/mercadopago.php y
 * webhooks/conekta.php llaman a webhook_atender().
 *
 * Flujo de cada aviso:
 *   1. Solo POST, cuerpo de 1 MB como máximo, límite de rechazos por IP.
 *   2. Firma: si hay secreto o llave del webhook configurada, DEBE ser válida.
 *      Si no la hay, se acepta solo si el paso 4 confirma el evento.
 *   3. Idempotencia: un evento ya registrado (y no en error) no se reprocesa.
 *   4. El estado se toma SIEMPRE de la API de la pasarela con la llave secreta,
 *      nunca del cuerpo del aviso.
 *   5. Se registra en pagos_eventos y se aplica con webhook_aplicar().
 *
 * Códigos de respuesta: 200 recibido (también duplicados e ignorados), 400 aviso
 * no válido, 401 firma inválida, 405 método, 413 muy grande, 429 demasiados
 * rechazos, 503 no configurada o la API no respondió (la pasarela reintenta).
 */

const WEBHOOK_MAX_BYTES = 1048576;
const WEBHOOK_TOLERANCIA_SEGUNDOS = 300;     // antigüedad máxima de la firma de Stripe
const WEBHOOK_MAX_RECHAZOS = 30;             // por IP en 15 minutos

// ---------------------------------------------------------------------------
// Firmas
// ---------------------------------------------------------------------------

/**
 * Stripe: cabecera Stripe-Signature "t=1700000000,v1=hex[,v1=hex]".
 * Firma = HMAC-SHA256("{t}.{cuerpo}", whsec_...). Rechaza firmas viejas.
 */
function webhook_firma_stripe(string $cuerpo, string $cabecera, string $secreto, ?int $ahora = null): bool
{
    $ahora ??= time();
    $t = null;
    $firmas = [];
    foreach (explode(',', $cabecera) as $parte) {
        [$k, $v] = array_pad(explode('=', trim($parte), 2), 2, '');
        if ($k === 't' && ctype_digit($v)) {
            $t = (int) $v;
        } elseif ($k === 'v1' && $v !== '') {
            $firmas[] = $v;
        }
    }
    if ($t === null || $firmas === [] || $secreto === '' || abs($ahora - $t) > WEBHOOK_TOLERANCIA_SEGUNDOS) {
        return false;
    }
    $esperada = hash_hmac('sha256', $t . '.' . $cuerpo, $secreto);
    foreach ($firmas as $firma) {
        if (hash_equals($esperada, strtolower($firma))) {
            return true;
        }
    }
    return false;
}

/**
 * Mercado Pago: cabecera x-signature "ts=...,v1=hex" y x-request-id.
 * Texto firmado: "id:{data.id};request-id:{x-request-id};ts:{ts};" (se omite
 * cada parte que no venga). data.id alfanumérico va en minúsculas.
 */
function webhook_firma_mercadopago(string $cabecera, string $requestId, string $dataId, string $secreto): bool
{
    $ts = '';
    $v1 = '';
    foreach (explode(',', $cabecera) as $parte) {
        [$k, $v] = array_pad(explode('=', trim($parte), 2), 2, '');
        if ($k === 'ts') {
            $ts = $v;
        } elseif ($k === 'v1') {
            $v1 = strtolower($v);
        }
    }
    if ($ts === '' || $v1 === '' || $secreto === '') {
        return false;
    }
    if (ctype_alnum($dataId)) {
        $dataId = strtolower($dataId);
    }
    $manifiesto = ($dataId !== '' ? "id:{$dataId};" : '')
        . ($requestId !== '' ? "request-id:{$requestId};" : '')
        . "ts:{$ts};";
    return hash_equals(hash_hmac('sha256', $manifiesto, $secreto), $v1);
}

/** Conekta: cabecera digest = base64(firma RSA-SHA256 del cuerpo) con su llave privada. */
function webhook_firma_conekta(string $cuerpo, string $digest, string $llavePublicaPem): bool
{
    if ($digest === '' || $llavePublicaPem === '' || !function_exists('openssl_verify')) {
        return false;
    }
    $firma = base64_decode($digest, true);
    $llave = openssl_pkey_get_public($llavePublicaPem);
    if ($firma === false || $llave === false) {
        return false;
    }
    return openssl_verify($cuerpo, $firma, $llave, OPENSSL_ALGO_SHA256) === 1;
}

// ---------------------------------------------------------------------------
// Procesamiento
// ---------------------------------------------------------------------------

/** Respuesta interna del procesamiento. */
function webhook_respuesta(int $codigo, string $resultado, string $detalle = ''): array
{
    return ['codigo' => $codigo, 'resultado' => $resultado, 'detalle' => $detalle];
}

/** Lee un valor anidado de un arreglo: webhook_dato($a, 'data.object.id'). */
function webhook_dato(array $datos, string $ruta): mixed
{
    foreach (explode('.', $ruta) as $parte) {
        if (!is_array($datos) || !array_key_exists($parte, $datos)) {
            return null;
        }
        $datos = $datos[$parte];
    }
    return $datos;
}

/** Texto corto y seguro de un valor escalar (o null). */
function webhook_texto(mixed $valor, int $max = 120): ?string
{
    if (!is_scalar($valor) || (string) $valor === '') {
        return null;
    }
    return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $valor) ?? '', 0, $max);
}

/** Centavos de la API → unidades. */
function webhook_monto(mixed $centavos): ?string
{
    return is_numeric($centavos) ? number_format(((int) $centavos) / 100, 2, '.', '') : null;
}

/**
 * Consulta la API de la pasarela. Devuelve el JSON decodificado o null y un
 * código que indica si conviene que la pasarela reintente.
 *
 * @return array{datos:?array,codigo:int}
 */
function webhook_api(callable $http, string $url, array $cabeceras): array
{
    $r = $http($url, $cabeceras);
    $datos = $r['codigo'] === 200 ? json_decode($r['cuerpo'], true) : null;
    return ['datos' => is_array($datos) ? $datos : null, 'codigo' => (int) $r['codigo']];
}

/**
 * Procesa un aviso ya leído. Separado de la entrada HTTP para poder probarlo.
 *
 * @param array<string,string> $cabeceras  nombres en minúsculas
 * @param array<string,string> $query      parámetros de la URL SIN la conversión de PHP (data.id, no data_id)
 * @param callable|null $http              fn(string $url, array $cabeceras): array{codigo,cuerpo,error}
 * @return array{codigo:int,resultado:string,detalle:string}
 */
function webhook_procesar(string $pasarela, string $cuerpo, array $cabeceras, array $query = [], ?callable $http = null): array
{
    if (!pagos_existe($pasarela)) {
        return webhook_respuesta(404, 'rechazado', 'Pasarela desconocida.');
    }
    $http ??= 'pagos_http_get';
    $credenciales = pagos_credenciales($pasarela);
    if ($credenciales['llave_secreta'] === '') {
        // 503: la pasarela reintentará y da tiempo a configurar las llaves.
        return webhook_respuesta(503, 'no_configurada', 'La pasarela no tiene llave secreta configurada.');
    }
    $aviso = json_decode($cuerpo, true);
    if (!is_array($aviso)) {
        return webhook_respuesta(400, 'rechazado', 'El cuerpo no es JSON válido.');
    }

    // 1. Identificar el evento y validar la firma.
    $dataId = '';
    switch ($pasarela) {
        case 'stripe':
            $eventoId = webhook_texto($aviso['id'] ?? null);
            $tipo = webhook_texto($aviso['type'] ?? null, 80);
            $secreto = $credenciales['webhook_secreto'];
            $firmaValida = $secreto !== '' && webhook_firma_stripe($cuerpo, $cabeceras['stripe-signature'] ?? '', $secreto);
            break;
        case 'mercadopago':
            $dataId = (string) ($query['data.id'] ?? webhook_dato($aviso, 'data.id') ?? '');
            $eventoId = webhook_texto($aviso['id'] ?? ($cabeceras['x-request-id'] ?? null));
            $tipo = webhook_texto($aviso['type'] ?? ($query['type'] ?? null), 80);
            $secreto = $credenciales['webhook_secreto'];
            $firmaValida = $secreto !== '' && webhook_firma_mercadopago($cabeceras['x-signature'] ?? '', $cabeceras['x-request-id'] ?? '', $dataId, $secreto);
            break;
        default: // conekta
            $eventoId = webhook_texto($aviso['id'] ?? null);
            $tipo = webhook_texto($aviso['type'] ?? null, 80);
            $secreto = $credenciales['webhook_llave_publica'];
            $firmaValida = $secreto !== '' && webhook_firma_conekta($cuerpo, $cabeceras['digest'] ?? '', $secreto);
    }
    if ($eventoId === null || $tipo === null) {
        return webhook_respuesta(400, 'rechazado', 'Aviso sin identificador o tipo.');
    }
    if ($secreto !== '' && !$firmaValida) {
        return webhook_respuesta(401, 'rechazado', 'Firma inválida.');
    }
    $firma = $firmaValida ? 'valida' : 'no_configurada';

    // 2. Idempotencia.
    $previo = db()->prepare('SELECT resultado FROM pagos_eventos WHERE pasarela = ? AND evento_id = ?');
    $previo->execute([$pasarela, $eventoId]);
    $resultadoPrevio = $previo->fetchColumn();
    if ($resultadoPrevio !== false && $resultadoPrevio !== 'error') {
        return webhook_respuesta(200, 'duplicado', 'El evento ya se había recibido.');
    }

    // 3. Confirmar con la API (fuente de verdad).
    $secreta = $credenciales['llave_secreta'];
    $evento = [
        'pasarela' => $pasarela, 'evento_id' => $eventoId, 'tipo' => $tipo, 'firma' => $firma,
        'modo' => null, 'referencia' => null, 'referencia_externa' => null, 'estado' => null, 'monto' => null, 'moneda' => null,
    ];
    $ignorar = null;
    switch ($pasarela) {
        case 'stripe':
            $api = webhook_api($http, 'https://api.stripe.com/v1/events/' . rawurlencode($eventoId), ['Authorization: Bearer ' . $secreta]);
            if ($api['datos'] === null) {
                break;
            }
            $objeto = (array) (webhook_dato($api['datos'], 'data.object') ?? []);
            $evento['tipo'] = webhook_texto($api['datos']['type'] ?? $tipo, 80);
            $evento['modo'] = !empty($api['datos']['livemode']) ? 'produccion' : 'prueba';
            $evento['referencia'] = webhook_texto($objeto['id'] ?? null);
            $evento['referencia_externa'] = webhook_texto($objeto['client_reference_id'] ?? webhook_dato($objeto, 'metadata.referencia'));
            $evento['estado'] = webhook_texto($objeto['payment_status'] ?? $objeto['status'] ?? null, 40);
            $evento['monto'] = webhook_monto($objeto['amount_total'] ?? $objeto['amount'] ?? null);
            $evento['moneda'] = webhook_texto(isset($objeto['currency']) ? strtoupper((string) $objeto['currency']) : null, 3);
            break;

        case 'mercadopago':
            if ($tipo !== 'payment') {
                $api = ['datos' => [], 'codigo' => 200];
                $ignorar = 'Tipo de aviso no usado por el portal.';
                break;
            }
            if (!preg_match('/^\d{1,30}$/', $dataId)) {
                return webhook_respuesta(400, 'rechazado', 'Aviso de pago sin data.id válido.');
            }
            $api = webhook_api($http, 'https://api.mercadopago.com/v1/payments/' . $dataId, ['Authorization: Bearer ' . $secreta]);
            if ($api['datos'] === null) {
                break;
            }
            $evento['modo'] = array_key_exists('live_mode', $api['datos']) ? ($api['datos']['live_mode'] ? 'produccion' : 'prueba') : null;
            $evento['referencia'] = webhook_texto($api['datos']['id'] ?? $dataId);
            $evento['referencia_externa'] = webhook_texto($api['datos']['external_reference'] ?? null);
            $evento['estado'] = webhook_texto($api['datos']['status'] ?? null, 40);
            $monto = $api['datos']['transaction_amount'] ?? null;
            $evento['monto'] = is_numeric($monto) ? number_format((float) $monto, 2, '.', '') : null;
            $evento['moneda'] = webhook_texto($api['datos']['currency_id'] ?? null, 3);
            break;

        default: // conekta
            if ($tipo === 'webhook_ping') {
                $api = ['datos' => [], 'codigo' => 200];
                $ignorar = 'Aviso de prueba de Conekta (webhook_ping).';
                break;
            }
            $objeto = (array) (webhook_dato($aviso, 'data.object') ?? []);
            $ordenId = (string) (str_starts_with($tipo, 'order.') ? ($objeto['id'] ?? '') : ($objeto['order_id'] ?? ''));
            if (!preg_match('/^ord_[A-Za-z0-9]{6,64}$/', $ordenId)) {
                $api = ['datos' => [], 'codigo' => 200];
                $ignorar = 'Evento sin orden asociada.';
                break;
            }
            $api = webhook_api($http, 'https://api.conekta.io/orders/' . $ordenId, [
                'Authorization: Bearer ' . $secreta, 'Accept: application/vnd.conekta-v2.1.0+json', 'Accept-Language: es',
            ]);
            if ($api['datos'] === null) {
                break;
            }
            $evento['modo'] = array_key_exists('livemode', $api['datos']) ? ($api['datos']['livemode'] ? 'produccion' : 'prueba') : null;
            $evento['referencia'] = webhook_texto($api['datos']['id'] ?? $ordenId);
            $evento['referencia_externa'] = webhook_texto(webhook_dato($api['datos'], 'metadata.referencia'));
            $evento['estado'] = webhook_texto($api['datos']['payment_status'] ?? null, 40);
            $evento['monto'] = webhook_monto($api['datos']['amount'] ?? null);
            $evento['moneda'] = webhook_texto(isset($api['datos']['currency']) ? strtoupper((string) $api['datos']['currency']) : null, 3);
    }

    if ($api['datos'] === null) {
        if (in_array($api['codigo'], [404, 400], true)) {
            // No existe en la cuenta: aviso falso o de otra cuenta. No se registra.
            return webhook_respuesta(400, 'rechazado', 'La pasarela no reconoce el evento en esta cuenta.');
        }
        // Red caída, 5xx o llaves mal configuradas (401/403): que la pasarela reintente.
        $detalle = in_array($api['codigo'], [401, 403], true)
            ? 'La API rechazó la llave secreta: revisa la configuración.'
            : 'No se pudo confirmar con la API (HTTP ' . $api['codigo'] . ').';
        if ($firma === 'valida') {
            webhook_registrar($evento + ['resultado' => 'error', 'detalle' => $detalle]);
        }
        return webhook_respuesta(503, 'error', $detalle);
    }

    // 4. Modo distinto al configurado: se registra pero no se aplica.
    $modoConfigurado = pagos_estado($pasarela)['modo'];
    if ($ignorar === null && $evento['modo'] !== null && $evento['modo'] !== $modoConfigurado) {
        $ignorar = 'Evento de ' . ($evento['modo'] === 'produccion' ? 'producción' : 'pruebas') . ' con la pasarela en modo ' . ($modoConfigurado === 'produccion' ? 'producción' : 'pruebas') . '.';
    }

    // Sin firma y sin confirmación de la API (tipos ignorados antes de consultar):
    // se responde 200 para que no reintente, pero no se guarda (evita llenar la bitácora con avisos falsos).
    if ($firma === 'no_configurada' && $api['datos'] === []) {
        return webhook_respuesta(200, 'ignorado', (string) $ignorar);
    }
    $aplicado = $ignorar !== null ? ['resultado' => 'ignorado', 'detalle' => $ignorar] : webhook_aplicar($evento);
    webhook_registrar($evento + $aplicado);
    return webhook_respuesta(200, $aplicado['resultado'], $aplicado['detalle']);
}

/**
 * Aplica un evento confirmado al negocio. PUNTO DE ENTRADA DEL MÓDULO DE COBROS:
 * cuando exista, aquí se busca el cobro por $evento['referencia_externa'] (o
 * 'referencia'), se compara monto y moneda, y se marca pagado, vencido o
 * reembolsado según 'estado'. Debe ser idempotente.
 *
 * @return array{resultado:string,detalle:string}
 */
function webhook_aplicar(array $evento): array
{
    return ['resultado' => 'registrado', 'detalle' => 'Verificado y guardado. Aún no hay módulo de cobros que lo aplique.'];
}

/** Inserta el evento o, si estaba en error, actualiza el intento. */
function webhook_registrar(array $e): void
{
    db()->prepare('INSERT INTO pagos_eventos (pasarela, evento_id, tipo, modo, referencia, referencia_externa, estado, monto, moneda, firma, resultado, detalle, ip_hash, fecha_procesado)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                   ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), modo = VALUES(modo), referencia = VALUES(referencia),
                       referencia_externa = VALUES(referencia_externa), estado = VALUES(estado), monto = VALUES(monto),
                       moneda = VALUES(moneda), firma = VALUES(firma), resultado = VALUES(resultado), detalle = VALUES(detalle),
                       intentos = intentos + 1, fecha_procesado = NOW()')
        ->execute([
            $e['pasarela'], $e['evento_id'], $e['tipo'], $e['modo'], $e['referencia'], $e['referencia_externa'],
            $e['estado'], $e['monto'], $e['moneda'], $e['firma'], $e['resultado'], mb_substr((string) $e['detalle'], 0, 500),
            PHP_SAPI === 'cli' ? '' : ip_hash(),
        ]);
}

/** Últimos avisos recibidos (para la pantalla de configuración). */
function webhook_listar(?string $pasarela = null, int $limite = 20): array
{
    $sql = 'SELECT * FROM pagos_eventos' . ($pasarela !== null ? ' WHERE pasarela = ?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(200, $limite));
    $st = db()->prepare($sql);
    $st->execute($pasarela !== null ? [$pasarela] : []);
    return $st->fetchAll();
}

/** URL pública que se registra en el panel de la pasarela. */
function webhook_url(string $pasarela): string
{
    return url_absoluta('webhooks/' . $pasarela . '.php');
}

// ---------------------------------------------------------------------------
// Entrada HTTP
// ---------------------------------------------------------------------------

/** Cabeceras de la petición con nombre en minúsculas. */
function webhook_cabeceras(): array
{
    $cabeceras = [];
    foreach ($_SERVER as $clave => $valor) {
        if (str_starts_with((string) $clave, 'HTTP_') && is_string($valor)) {
            $cabeceras[strtolower(str_replace('_', '-', substr((string) $clave, 5)))] = $valor;
        }
    }
    return $cabeceras;
}

/** Parámetros de la URL conservando los puntos (PHP convierte data.id en data_id). */
function webhook_query(string $queryString): array
{
    $query = [];
    foreach (explode('&', $queryString) as $par) {
        if ($par === '') {
            continue;
        }
        [$k, $v] = array_pad(explode('=', $par, 2), 2, '');
        $query[urldecode($k)] = urldecode($v);
    }
    return $query;
}

function webhook_enviar(int $codigo, string $resultado): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['recibido' => $codigo === 200, 'resultado' => $resultado]);
    exit;
}

/** Atiende la petición web del webhook de $pasarela. */
function webhook_atender(string $pasarela): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        webhook_enviar(405, 'metodo_no_permitido');
    }
    $claveIp = limite_clave('ip', ip_hash());
    if (limite_excedido('webhook', $claveIp, WEBHOOK_MAX_RECHAZOS)) {
        webhook_enviar(429, 'demasiados_rechazos');
    }
    $cuerpo = (string) file_get_contents('php://input', false, null, 0, WEBHOOK_MAX_BYTES + 1);
    if (strlen($cuerpo) > WEBHOOK_MAX_BYTES) {
        webhook_enviar(413, 'demasiado_grande');
    }
    $r = webhook_procesar($pasarela, $cuerpo, webhook_cabeceras(), webhook_query((string) ($_SERVER['QUERY_STRING'] ?? '')));
    if (in_array($r['codigo'], [400, 401], true)) {
        limite_registrar_fallo('webhook', $claveIp);
        error_log("[webhook] {$pasarela}: {$r['detalle']}");
    } elseif ($r['codigo'] >= 500) {
        error_log("[webhook] {$pasarela}: {$r['detalle']}");
    }
    webhook_enviar($r['codigo'], $r['resultado']);
}
