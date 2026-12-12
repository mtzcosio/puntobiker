<?php
declare(strict_types=1);

/*
 * Sesión, CSRF, flash, redirecciones, límite de intentos, IP y agente.
 * (Las cabeceras HTTP se envían desde layout.php.)
 */

const SESION_NOMBRE = 'puntobiker_sid';
const SESION_INACTIVIDAD_ADMIN = 30 * 60;
const SESION_INACTIVIDAD_USUARIO = 2 * 60 * 60;
const SESION_ABSOLUTA = 12 * 60 * 60;

const LIMITE_INTENTOS = 5;
const LIMITE_VENTANA_MINUTOS = 15;

// ---------------------------------------------------------------------------
// Sesión
// ---------------------------------------------------------------------------

function es_https(): bool
{
    if (PHP_SAPI === 'cli') {
        return false;
    }
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    return ($https !== '' && $https !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function sesion_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.cookie_secure', es_https() ? '1' : '0');
    ini_set('session.gc_maxlifetime', (string) SESION_ABSOLUTA);
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    session_name(SESION_NOMBRE);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL === '' ? '/' : BASE_URL . '/',
        'secure' => es_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Nuevo id de sesión (login, 2FA, cambio de rol o contraseña, logout). */
function sesion_regenerar(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $anterior = session_id();
    session_regenerate_id(true);
    if (!empty($_SESSION['uid']) && function_exists('sesiones_actualizar_id')) {
        sesiones_actualizar_id($anterior, session_id());
    }
}

/** Vacía $_SESSION, borra la cookie y destruye la sesión. */
function sesion_destruir(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    if (!headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
}

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_renovar(): void
{
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Token recibido: campo oculto o encabezado X-CSRF-Token (fetch). */
function csrf_desde_peticion(): ?string
{
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    return is_string($token) ? $token : null;
}

function csrf_verificar(?string $token): bool
{
    $esperado = $_SESSION['_csrf'] ?? null;
    if (!is_string($esperado) || $esperado === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($esperado, $token);
}

// ---------------------------------------------------------------------------
// Flash y redirecciones
// ---------------------------------------------------------------------------

/** @param 'exito'|'error'|'aviso'|'info' $tipo */
function flash(string $tipo, string $mensaje): void
{
    $_SESSION['_flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

/** @return list<array{tipo:string,mensaje:string}> */
function flash_obtener(): array
{
    $mensajes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($mensajes) ? $mensajes : [];
}

/**
 * ¿Es una ruta relativa interna del proyecto? Ej.: "admin/usuario.php?id=3".
 * Rechaza esquemas, "//", "\", "..", saltos de línea y rutas absolutas.
 */
function ruta_interna_valida(?string $ruta): bool
{
    if ($ruta === null || $ruta === '' || strlen($ruta) > 300) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F\\\\]/', $ruta) || str_contains($ruta, '..') || str_contains($ruta, '//')) {
        return false;
    }
    $partes = explode('?', $ruta, 2);
    $camino = rawurldecode($partes[0]);
    if (preg_match('/[\x00-\x1F\x7F\\\\:]/', $camino) || str_contains($camino, '..') || str_contains($camino, '//')) {
        return false;
    }
    if (!preg_match('#^(?:[A-Za-z0-9_-]+/)*(?:[A-Za-z0-9_-]+\.php)?$#', $partes[0])) {
        return false;
    }
    if (isset($partes[1]) && !preg_match('/^[A-Za-z0-9_\-=&%.\[\]+]*$/', $partes[1])) {
        return false;
    }
    return true;
}

/** Devuelve $ruta si es interna; si no, $porDefecto. */
function volver_seguro(mixed $ruta, string $porDefecto): string
{
    return is_string($ruta) && ruta_interna_valida($ruta) ? $ruta : $porDefecto;
}

/** Redirige solo a rutas internas del proyecto. */
function redirigir(string $ruta): never
{
    if (!ruta_interna_valida($ruta)) {
        $ruta = 'index.php';
    }
    header('Location: ' . url($ruta), true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Peticiones POST (patrón PRG)
// ---------------------------------------------------------------------------

function metodo_es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/**
 * Primer paso de todo endpoint en auth/: método POST y token CSRF.
 * Si algo falla: flash de error y redirección, sin ejecutar nada.
 */
function post_exigir(string $rutaRegreso): void
{
    if (!metodo_es_post()) {
        http_response_code(405);
        header('Allow: POST');
        exit;
    }
    if (!csrf_verificar(csrf_desde_peticion())) {
        flash('error', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirigir($rutaRegreso);
    }
}

/** Texto de un campo POST (recortado, sin bytes nulos). */
function post_texto(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim(str_replace("\0", '', $valor)) : '';
}

/** Valor crudo de un campo POST sin recortar (contraseñas). */
function post_crudo(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? $valor : '';
}

function get_texto(string $campo): string
{
    $valor = $_GET[$campo] ?? '';
    return is_string($valor) ? trim(str_replace("\0", '', $valor)) : '';
}

function get_entero(string $campo, int $porDefecto = 0): int
{
    $valor = filter_var($_GET[$campo] ?? null, FILTER_VALIDATE_INT);
    return $valor === false || $valor === null ? $porDefecto : (int) $valor;
}

// ---------------------------------------------------------------------------
// Cliente
// ---------------------------------------------------------------------------

/** IP del cliente. Solo REMOTE_ADDR: los encabezados X-Forwarded-For se pueden falsificar. */
function ip_cliente(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/** sha256(ip + sal). La sal vive en `configuracion` y se crea sola. */
function ip_hash(?string $ip = null): string
{
    return hash('sha256', ($ip ?? ip_cliente()) . configuracion_sal_ip());
}

function agente_cliente(): string
{
    $agente = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $agente = preg_replace('/[\x00-\x1F\x7F]/', '', $agente) ?? '';
    return mb_substr($agente, 0, 255);
}

// ---------------------------------------------------------------------------
// Límite de intentos (en BD, fuera de la sesión)
// ---------------------------------------------------------------------------

function limite_clave(string $tipo, string $identificador): string
{
    return hash('sha256', $tipo . '|' . mb_strtolower(trim($identificador)));
}

/** ¿Se alcanzó el máximo de fallos en la ventana? */
function limite_excedido(string $ambito, string $claveHash, int $maximo = LIMITE_INTENTOS, int $ventanaMinutos = LIMITE_VENTANA_MINUTOS): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM intentos_acceso WHERE ambito = ? AND clave_hash = ? AND fecha > (NOW() - INTERVAL ? MINUTE)');
    $st->execute([$ambito, $claveHash, $ventanaMinutos]);
    return (int) $st->fetchColumn() >= $maximo;
}

function limite_registrar_fallo(string $ambito, string $claveHash): void
{
    db()->prepare('INSERT INTO intentos_acceso (ambito, clave_hash, fecha) VALUES (?, ?, NOW())')->execute([$ambito, $claveHash]);
}

function limite_limpiar(string $ambito, string $claveHash): void
{
    db()->prepare('DELETE FROM intentos_acceso WHERE ambito = ? AND clave_hash = ?')->execute([$ambito, $claveHash]);
}

/**
 * Claves a vigilar para una petición: la IP siempre y, si se da, el correo/usuario.
 *
 * @return list<string>
 */
function limite_claves_peticion(?string $identificador = null): array
{
    $claves = [limite_clave('ip', ip_hash())];
    if ($identificador !== null && $identificador !== '') {
        $claves[] = limite_clave('id', $identificador);
    }
    return $claves;
}

/** ¿Alguna de las claves (IP o correo) está bloqueada? Audita el bloqueo. */
function limite_bloqueado(string $ambito, ?string $identificador = null): bool
{
    foreach (limite_claves_peticion($identificador) as $clave) {
        if (limite_excedido($ambito, $clave)) {
            auditoria_registrar('bloqueo_intentos', $ambito, null, null, ['ambito' => $ambito]);
            return true;
        }
    }
    return false;
}

function limite_fallo(string $ambito, ?string $identificador = null): void
{
    foreach (limite_claves_peticion($identificador) as $clave) {
        limite_registrar_fallo($ambito, $clave);
    }
}

/**
 * Tras un acceso correcto se limpia solo el contador de la cuenta, no el de la IP:
 * así no se puede "reiniciar" el contador de una IP entrando con una cuenta propia.
 */
function limite_exito(string $ambito, string $identificador): void
{
    limite_limpiar($ambito, limite_clave('id', $identificador));
}
