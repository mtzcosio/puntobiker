<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Diagnóstico del servidor (por SSH): entorno, extensiones, APP_CLAVE, secretos cifrados,
 * reloj (para el 2FA), base de datos y SMTP. NUNCA muestra secretos: de APP_CLAVE solo da
 * una huella corta para compararla con la de otro equipo.
 *
 *   php database/diagnostico.php                      revisa todo sin enviar nada
 *   php database/diagnostico.php --enviar=tu@correo   además envía un correo de prueba
 */

$enviarA = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--enviar=')) {
        $enviarA = substr($arg, 9);
    }
}

$ok = static fn (string $t) => print("  [ OK ] {$t}\n");
$mal = static fn (string $t) => print("  [FALLA] {$t}\n");
$aviso = static fn (string $t) => print("  [AVISO] {$t}\n");
$titulo = static fn (string $t) => print("\n== {$t}\n");

$titulo('PHP');
echo '  Versión de PHP en la terminal: ' . PHP_VERSION . " (la del sitio la eliges en hPanel; deben coincidir)\n";
foreach (['sodium', 'pdo_mysql', 'gd', 'fileinfo', 'mbstring', 'dom', 'openssl'] as $ext) {
    extension_loaded($ext) ? $ok("Extensión {$ext}") : $mal("Falta la extensión {$ext} (hPanel → Avanzado → Configuración de PHP → Extensiones)");
}

require_once __DIR__ . '/../includes/bootstrap.php';

$titulo('database/.env');
es_produccion() ? $ok('APP_ENTORNO=produccion') : $mal('APP_ENTORNO no es «produccion»');
$url = (string) entorno('APP_URL', '');
if ($url === '') {
    $mal('Falta APP_URL');
} elseif (str_contains($url, 'localhost') || !str_starts_with($url, 'https://')) {
    $mal("APP_URL={$url} (debe ser https://tu-dominio, sin / al final)");
} else {
    $ok("APP_URL={$url}");
}
$clave = cifrado_clave();
if ($clave === null) {
    $mal('APP_CLAVE vacía o inválida (deben ser 32 bytes en base64)');
} else {
    $ok('APP_CLAVE válida · huella ' . substr(hash('sha256', 'puntobiker-huella:' . $clave), 0, 12)
        . ' (compárala con la del equipo donde se cifraron los datos; si difiere, no se pueden descifrar)');
}
cifrado_sodium_cargado() ? $ok('Cifrado disponible (sodium)') : $mal('sodium no está cargado: no se puede cifrar ni descifrar nada');

$titulo('Base de datos');
try {
    $pdo = db();
    $ok('Conexión correcta a la base «' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn() . '»');
    $columnas = array_column($pdo->query('SHOW COLUMNS FROM retos')->fetchAll(), 'Field');
    in_array('estados_extra', $columnas, true) ? $ok('Esquema al día (migración 020 aplicada)') : $mal('Faltan migraciones: corre php database/setup_schema.php');
} catch (Throwable $e) {
    $mal('No hay conexión a la base: ' . $e->getMessage());
    exit(1);
}

$titulo('Secretos cifrados (¿se pueden leer con esta APP_CLAVE?)');
$fila = $pdo->query("SELECT valor, cifrado FROM configuracion WHERE clave = 'smtp.contrasena'")->fetch();
if (!$fila || $fila['valor'] === '') {
    $aviso('No hay contraseña SMTP guardada');
} elseif ((int) $fila['cifrado'] === 1 && cifrado_descifrar((string) $fila['valor']) === null) {
    $mal('La contraseña SMTP NO se puede descifrar: se guardó con otra APP_CLAVE. Captúrala de nuevo en Admin → Configuración → Correo');
} else {
    $ok('La contraseña SMTP se descifra bien');
}
$totales = ['total' => 0, 'bien' => 0];
$malos = [];
foreach ($pdo->query("SELECT email, totp_secreto_cifrado FROM usuarios WHERE eliminado = 0 AND totp_secreto_cifrado IS NOT NULL AND totp_secreto_cifrado <> ''") as $u) {
    $totales['total']++;
    if (cifrado_descifrar((string) $u['totp_secreto_cifrado']) !== null) {
        $totales['bien']++;
    } else {
        $malos[] = preg_replace('/^(.{2}).*@/', '$1…@', (string) $u['email']);
    }
}
if ($totales['total'] === 0) {
    $aviso('Ninguna cuenta tiene el 2FA activado todavía');
} elseif ($totales['bien'] === $totales['total']) {
    $ok("Los {$totales['total']} secretos de 2FA se descifran bien");
} else {
    $mal(($totales['total'] - $totales['bien']) . " de {$totales['total']} secretos de 2FA NO se descifran (otra APP_CLAVE): " . implode(', ', array_slice($malos, 0, 5))
        . '. Esas cuentas deben restablecer su 2FA');
}

$titulo('Reloj (el 2FA tolera ±' . (TOTP_PASO * TOTP_VENTANA) . ' segundos)');
echo '  Hora del servidor: ' . date('Y-m-d H:i:s T') . ' · MySQL: ' . (string) $pdo->query('SELECT NOW()')->fetchColumn() . "\n";
$cabeceras = @get_headers('https://www.google.com/', true, stream_context_create(['http' => ['method' => 'HEAD', 'timeout' => 8]]));
$fecha = is_array($cabeceras) ? ($cabeceras['Date'] ?? $cabeceras['date'] ?? null) : null;
$fecha = is_array($fecha) ? end($fecha) : $fecha;
if (!is_string($fecha) || strtotime($fecha) === false) {
    $aviso('No se pudo comparar con la hora de internet');
} else {
    $desfase = time() - (int) strtotime($fecha);
    abs($desfase) <= 5 ? $ok("Reloj en hora (desfase {$desfase} s)")
        : (abs($desfase) <= TOTP_PASO ? $aviso("Desfase de {$desfase} s: el 2FA aún funciona, pero revisa la hora del servidor")
        : $mal("Desfase de {$desfase} s: los códigos del 2FA fallarán. Pide a soporte de Hostinger que sincronice la hora"));
}

$titulo('Correo (SMTP)');
$cfg = [
    'host' => configuracion_valor('smtp.host'),
    'puerto' => (int) configuracion_valor('smtp.puerto', '587'),
    'seguridad' => configuracion_valor('smtp.seguridad', 'tls'),
    'usuario' => configuracion_valor('smtp.usuario'),
    'contrasena' => (string) configuracion_secreto('smtp.contrasena'),
];
if (!correo_smtp_configurado()) {
    $mal('SMTP sin configurar (Admin → Configuración → Correo)');
} else {
    echo "  Servidor: {$cfg['host']}:{$cfg['puerto']} ({$cfg['seguridad']}) · usuario: " . ($cfg['usuario'] !== '' ? preg_replace('/^(.{2}).*@/', '$1…@', $cfg['usuario']) : '(ninguno)')
        . ' · remitente: ' . configuracion_valor('smtp.remitente') . "\n";
    $ip = gethostbyname($cfg['host']);
    $ip !== $cfg['host'] ? $ok("El nombre {$cfg['host']} resuelve") : $mal("El nombre {$cfg['host']} no resuelve (¿está bien escrito?)");
    $destino = ($cfg['seguridad'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['puerto'];
    $socket = @stream_socket_client($destino, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['peer_name' => $cfg['host']]]));
    if (!is_resource($socket)) {
        $mal("No se puede conectar a {$cfg['host']}:{$cfg['puerto']} ({$errstr}). En Hostinger usa smtp.hostinger.com, puerto 465 con SSL o 587 con TLS");
    } else {
        stream_set_timeout($socket, 10);
        $saludo = (string) fgets($socket, 512);
        fclose($socket);
        str_starts_with($saludo, '220') ? $ok('El servidor SMTP responde') : $aviso('Respuesta inesperada del servidor: ' . trim($saludo));
    }
    $remitente = (string) validar_email(configuracion_valor('smtp.remitente'));
    if ($cfg['usuario'] !== '' && $remitente !== '' && strcasecmp($remitente, $cfg['usuario']) !== 0) {
        $aviso('El remitente no es la misma cuenta que el usuario SMTP: muchos servidores (Hostinger incluido) rechazan enviar como otra dirección');
    }
    if ($enviarA !== null) {
        if (validar_email($enviarA) === null) {
            $mal('El correo de --enviar no es válido');
        } else {
            try {
                smtp_enviar($cfg, $remitente, configuracion_valor('smtp.remitente_nombre', 'Puntobiker'), $enviarA, 'Prueba de correo · diagnóstico',
                    correo_maquetar('<p>Si lees esto, el correo del portal funciona.</p>', 'Prueba de correo', 'Diagnóstico'), 'Si lees esto, el correo del portal funciona.');
                $ok("Correo de prueba enviado a {$enviarA} (revisa también spam)");
            } catch (Throwable $e) {
                $mal('El envío falló: ' . $e->getMessage());
            }
        }
    } else {
        echo "  Para probar el envío completo: php database/diagnostico.php --enviar=tu@correo\n";
    }
}

$titulo('Bitácora de errores');
$log = RAIZ . '/storage/logs/php_errores.log';
if (is_file($log)) {
    $lineas = array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -8);
    echo "  Últimas líneas de storage/logs/php_errores.log:\n";
    foreach ($lineas as $l) {
        echo '    ' . mb_substr((string) preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/', '(correo)', $l), 0, 220) . "\n";
    }
} else {
    $aviso('Aún no hay storage/logs/php_errores.log');
}
echo "\n";
