<?php
declare(strict_types=1);

/*
 * Cliente SMTP propio (sin librerías): SSL implícito (465) o STARTTLS (587),
 * AUTH LOGIN, mensaje multipart (texto + HTML) en UTF-8.
 */

/**
 * @param array{host:string,puerto:int,seguridad:string,usuario:string,contrasena:string} $cfg
 * @throws RuntimeException con un mensaje sin secretos
 */
function smtp_enviar(array $cfg, string $de, string $deNombre, string $para, string $asunto, string $html, string $texto): void
{
    $host = $cfg['host'];
    $puerto = (int) $cfg['puerto'];
    $seguridad = $cfg['seguridad']; // ssl | tls | ninguna
    $contexto = stream_context_create(['ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'SNI_enabled' => true,
        'peer_name' => $host,
    ]]);
    $destino = ($seguridad === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $puerto;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($destino, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $contexto);
    if (!is_resource($socket)) {
        throw new RuntimeException("No se pudo conectar al servidor SMTP ({$host}:{$puerto}).");
    }
    stream_set_timeout($socket, 20);

    try {
        smtp_esperar($socket, [220]);
        $dominioLocal = (string) (parse_url((string) entorno('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost');
        smtp_comando($socket, 'EHLO ' . $dominioLocal, [250]);
        if ($seguridad === 'tls') {
            smtp_comando($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar TLS con el servidor SMTP.');
            }
            smtp_comando($socket, 'EHLO ' . $dominioLocal, [250]);
        }
        if ($cfg['usuario'] !== '') {
            smtp_comando($socket, 'AUTH LOGIN', [334]);
            smtp_comando($socket, base64_encode($cfg['usuario']), [334], true);
            smtp_comando($socket, base64_encode($cfg['contrasena']), [235], true);
        }
        smtp_comando($socket, 'MAIL FROM:<' . $de . '>', [250]);
        smtp_comando($socket, 'RCPT TO:<' . $para . '>', [250, 251]);
        smtp_comando($socket, 'DATA', [354]);
        $mensaje = smtp_construir_mensaje($de, $deNombre, $para, $asunto, $html, $texto);
        // "Dot-stuffing": las líneas que empiezan con punto se duplican.
        $mensaje = preg_replace('/^\./m', '..', $mensaje) ?? $mensaje;
        fwrite($socket, $mensaje . "\r\n.\r\n");
        smtp_esperar($socket, [250]);
        smtp_comando($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}

function smtp_construir_mensaje(string $de, string $deNombre, string $para, string $asunto, string $html, string $texto): string
{
    $limite = 'pb_' . bin2hex(random_bytes(12));
    $dominio = substr((string) strrchr($de, '@'), 1) ?: 'localhost';
    $cabeceras = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . smtp_codificar_cabecera($deNombre) . ' <' . $de . '>',
        'To: <' . $para . '>',
        'Subject: ' . smtp_codificar_cabecera($asunto),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $limite . '"',
    ];
    $cuerpo = '--' . $limite . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($texto)) . "\r\n"
        . '--' . $limite . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html)) . "\r\n"
        . '--' . $limite . '--';
    return implode("\r\n", $cabeceras) . "\r\n\r\n" . $cuerpo;
}

/** Codificación RFC 2047 para encabezados con acentos. */
function smtp_codificar_cabecera(string $texto): string
{
    $texto = correo_limpiar_cabecera($texto);
    return preg_match('/[^\x20-\x7E]/', $texto) ? '=?UTF-8?B?' . base64_encode($texto) . '?=' : $texto;
}

/** @param resource $socket */
function smtp_comando($socket, string $comando, array $esperados, bool $secreto = false): string
{
    fwrite($socket, $comando . "\r\n");
    return smtp_esperar($socket, $esperados, $secreto ? '[credencial]' : strtok($comando, ' '));
}

/** @param resource $socket */
function smtp_esperar($socket, array $esperados, string $contexto = 'conexión'): string
{
    $respuesta = '';
    while (($linea = fgets($socket, 515)) !== false) {
        $respuesta .= $linea;
        if (strlen($linea) < 4 || $linea[3] === ' ') {
            break;
        }
    }
    $codigo = (int) substr($respuesta, 0, 3);
    if (!in_array($codigo, $esperados, true)) {
        // El texto del servidor no incluye credenciales; se recorta por si acaso.
        throw new RuntimeException('El servidor SMTP rechazó ' . $contexto . ' (código ' . $codigo . ').');
    }
    return $respuesta;
}
