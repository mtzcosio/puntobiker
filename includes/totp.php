<?php
declare(strict_types=1);

/*
 * TOTP propio según RFC 6238 (HMAC-SHA1, pasos de 30 s, 6 dígitos, ventana ±1)
 * y códigos de respaldo de un solo uso.
 */

const TOTP_PASO = 30;
const TOTP_DIGITOS = 6;
const TOTP_VENTANA = 1;
const TOTP_CODIGOS_RESPALDO = 10;
const BASE32_ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function totp_base32_codificar(string $bin): string
{
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $salida = '';
    foreach (str_split($bits, 5) as $grupo) {
        if ($grupo === '') {
            continue;
        }
        $salida .= BASE32_ALFABETO[bindec(str_pad($grupo, 5, '0', STR_PAD_RIGHT))];
    }
    return $salida;
}

/** Devuelve null si el texto no es base32 válido. */
function totp_base32_decodificar(string $texto): ?string
{
    $texto = strtoupper(preg_replace('/[\s=-]/', '', $texto) ?? '');
    if ($texto === '' || strspn($texto, BASE32_ALFABETO) !== strlen($texto)) {
        return null;
    }
    $bits = '';
    foreach (str_split($texto) as $c) {
        $bits .= str_pad(decbin(strpos(BASE32_ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
    }
    $salida = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $salida .= chr(bindec($byte));
        }
    }
    return $salida;
}

/** Secreto nuevo de 160 bits en base32. */
function totp_generar_secreto(): string
{
    return totp_base32_codificar(random_bytes(20));
}

/** HOTP/TOTP sobre una clave binaria (RFC 4226 §5.3 + RFC 6238). */
function totp_codigo_crudo(string $clave, int $tiempo, int $digitos = TOTP_DIGITOS, string $algoritmo = 'sha1', int $paso = TOTP_PASO): string
{
    $contador = intdiv($tiempo, $paso);
    $mensaje = pack('J', $contador); // 64 bits big-endian
    $hmac = hash_hmac($algoritmo, $mensaje, $clave, true);
    $desplazamiento = ord($hmac[strlen($hmac) - 1]) & 0x0F;
    $binario = ((ord($hmac[$desplazamiento]) & 0x7F) << 24)
        | (ord($hmac[$desplazamiento + 1]) << 16)
        | (ord($hmac[$desplazamiento + 2]) << 8)
        | ord($hmac[$desplazamiento + 3]);
    return str_pad((string) ($binario % (10 ** $digitos)), $digitos, '0', STR_PAD_LEFT);
}

function totp_codigo(string $secretoBase32, ?int $tiempo = null): string
{
    $clave = totp_base32_decodificar($secretoBase32);
    if ($clave === null) {
        throw new InvalidArgumentException('Secreto TOTP inválido.');
    }
    return totp_codigo_crudo($clave, $tiempo ?? time());
}

/**
 * Verifica un código con ventana ±1 paso. Devuelve el número de paso aceptado
 * (para impedir reutilizarlo) o null. Rechaza pasos <= $ultimoPasoUsado.
 */
function totp_verificar(string $secretoBase32, string $codigo, ?int $tiempo = null, int $ventana = TOTP_VENTANA, ?int $ultimoPasoUsado = null): ?int
{
    $codigo = preg_replace('/\s+/', '', $codigo) ?? '';
    if (!preg_match('/^\d{' . TOTP_DIGITOS . '}$/', $codigo)) {
        return null;
    }
    $clave = totp_base32_decodificar($secretoBase32);
    if ($clave === null) {
        return null;
    }
    $tiempo ??= time();
    $pasoActual = intdiv($tiempo, TOTP_PASO);
    $aceptado = null;
    for ($i = -$ventana; $i <= $ventana; $i++) {
        $paso = $pasoActual + $i;
        // Se comparan todos los pasos para no filtrar información por tiempo.
        if (hash_equals(totp_codigo_crudo($clave, $paso * TOTP_PASO), $codigo) && ($ultimoPasoUsado === null || $paso > $ultimoPasoUsado)) {
            $aceptado = $paso;
        }
    }
    return $aceptado;
}

/** URI otpauth:// para el QR (se dibuja en el navegador). */
function totp_uri(string $secretoBase32, string $cuenta, string $emisor): string
{
    return 'otpauth://totp/' . rawurlencode($emisor . ':' . $cuenta)
        . '?secret=' . $secretoBase32
        . '&issuer=' . rawurlencode($emisor)
        . '&algorithm=SHA1&digits=' . TOTP_DIGITOS . '&period=' . TOTP_PASO;
}

// ---------------------------------------------------------------------------
// Códigos de respaldo
// ---------------------------------------------------------------------------

/** @return list<string> códigos tipo "ABCDE-FGHJK" (50 bits cada uno) */
function totp_respaldo_generar(int $cantidad = TOTP_CODIGOS_RESPALDO): array
{
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O/1/I
    $codigos = [];
    while (count($codigos) < $cantidad) {
        $c = '';
        for ($i = 0; $i < 10; $i++) {
            $c .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        $codigos[substr($c, 0, 5) . '-' . substr($c, 5)] = true;
    }
    return array_keys($codigos);
}

function totp_respaldo_normalizar(string $codigo): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
}

function totp_respaldo_hash(string $codigo): string
{
    return hash('sha256', 'respaldo2fa|' . totp_respaldo_normalizar($codigo));
}

/** Reemplaza los códigos del usuario. Solo se guardan hashes. */
function totp_respaldo_guardar(int $usuarioId, array $codigos): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM codigos_respaldo_2fa WHERE usuario_id = ?')->execute([$usuarioId]);
    $ins = $pdo->prepare('INSERT INTO codigos_respaldo_2fa (usuario_id, codigo_hash) VALUES (?, ?)');
    foreach ($codigos as $codigo) {
        $ins->execute([$usuarioId, totp_respaldo_hash($codigo)]);
    }
}

/** Consume un código si existe y no se ha usado. Atómico. */
function totp_respaldo_consumir(int $usuarioId, string $codigo): bool
{
    if (strlen(totp_respaldo_normalizar($codigo)) !== 10) {
        return false;
    }
    $st = db()->prepare('UPDATE codigos_respaldo_2fa SET usado_en = NOW() WHERE usuario_id = ? AND codigo_hash = ? AND usado_en IS NULL LIMIT 1');
    $st->execute([$usuarioId, totp_respaldo_hash($codigo)]);
    return $st->rowCount() === 1;
}

function totp_respaldo_restantes(int $usuarioId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM codigos_respaldo_2fa WHERE usuario_id = ? AND usado_en IS NULL');
    $st->execute([$usuarioId]);
    return (int) $st->fetchColumn();
}

/** ¿El usuario tiene 2FA pero este servidor no puede leer su secreto? (configuración del cifrado, no un código mal escrito) */
function totp_secreto_ilegible(array $usuario): bool
{
    return (string) ($usuario['totp_secreto_cifrado'] ?? '') !== '' && !empty($usuario['totp_activado_en']) && totp_secreto_usuario($usuario) === null;
}

/** Secreto TOTP descifrado de un usuario (o null). */
function totp_secreto_usuario(array $usuario): ?string
{
    $cifrado = (string) ($usuario['totp_secreto_cifrado'] ?? '');
    if ($cifrado === '' || empty($usuario['totp_activado_en'])) {
        return null;
    }
    return cifrado_descifrar($cifrado);
}

/**
 * Verifica un código TOTP o de respaldo de un usuario y registra el paso usado.
 *
 * @return 'totp'|'respaldo'|null
 */
function totp_verificar_usuario(array $usuario, string $codigo): ?string
{
    $id = (int) $usuario['id'];
    $limpio = preg_replace('/\s+/', '', $codigo) ?? '';
    if (preg_match('/^\d{6}$/', $limpio)) {
        $secreto = totp_secreto_usuario($usuario);
        if ($secreto === null) {
            if ((string) ($usuario['totp_secreto_cifrado'] ?? '') !== '') {
                // No es un código mal escrito: el secreto existe pero esta APP_CLAVE (o falta de sodium) no lo abre.
                error_log('[2fa] No se puede descifrar el secreto 2FA del usuario #' . $id . ': ' . cifrado_problema() . '. Revisa con php database/diagnostico.php');
            }
            return null;
        }
        $ultimo = isset($usuario['totp_ultimo_paso']) ? (int) $usuario['totp_ultimo_paso'] : null;
        $paso = totp_verificar($secreto, $limpio, null, TOTP_VENTANA, $ultimo);
        if ($paso === null) {
            return null;
        }
        // Solo avanza si nadie usó ese paso antes (carrera entre dos peticiones).
        $st = db()->prepare('UPDATE usuarios SET totp_ultimo_paso = ? WHERE id = ? AND (totp_ultimo_paso IS NULL OR totp_ultimo_paso < ?)');
        $st->execute([$paso, $id, $paso]);
        return $st->rowCount() === 1 ? 'totp' : null;
    }
    return totp_respaldo_consumir($id, $codigo) ? 'respaldo' : null;
}

/**
 * Hora del servidor para la pantalla del 2FA: los códigos dependen del reloj y fallan con más
 * de TOTP_PASO × TOTP_VENTANA segundos de diferencia. app.js la hace avanzar y compara con el
 * reloj del dispositivo que ve la página ([data-reloj-servidor] = milisegundos Unix).
 */
function totp_reloj_html(): string
{
    $ahora = microtime(true);
    $tolerancia = TOTP_PASO * TOTP_VENTANA;
    return '<div class="reloj-servidor" data-reloj-servidor="' . (int) round($ahora * 1000) . '" data-reloj-tolerancia="' . $tolerancia . '">'
        . '<p><span class="reloj-etiqueta">' . icono('reloj') . ' Hora del servidor</span> '
        . '<strong class="reloj-hora" data-reloj-hora>' . e(date('d/m/Y H:i:s', (int) $ahora)) . '</strong> '
        . '<small class="texto-suave">' . e(date('T', (int) $ahora)) . ' · ' . e(gmdate('H:i:s', (int) $ahora)) . ' UTC</small></p>'
        . '<p class="reloj-diferencia texto-suave" data-reloj-diferencia>Compárala con la hora de tu celular: si difieren más de ' . $tolerancia
        . ' segundos, el código no coincidirá. Activa la hora automática en tu celular.</p>'
        . '</div>';
}
