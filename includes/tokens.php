<?php
declare(strict_types=1);

/*
 * Tokens de un solo uso (verificación de correo y recuperación de contraseña).
 * Solo se guarda sha256(token); el token en claro únicamente viaja en el correo.
 */

/** tipo => duración en segundos */
const TOKENS_DURACION = [
    'verificacion_email' => 48 * 3600,
    'recuperacion_password' => 3600,
];

function tokens_hash(string $token): string
{
    return hash('sha256', $token);
}

function tokens_formato_valido(string $token): bool
{
    return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
}

/** Crea un token nuevo e invalida los anteriores del mismo tipo. Devuelve el token en claro. */
function tokens_crear(int $usuarioId, string $tipo): string
{
    if (!isset(TOKENS_DURACION[$tipo])) {
        throw new InvalidArgumentException('Tipo de token no válido.');
    }
    $token = bin2hex(random_bytes(32));
    $pdo = db();
    $pdo->prepare('UPDATE tokens_usuario SET usado_en = NOW() WHERE usuario_id = ? AND tipo = ? AND usado_en IS NULL')
        ->execute([$usuarioId, $tipo]);
    $pdo->prepare('INSERT INTO tokens_usuario (usuario_id, tipo, token_hash, expira_en) VALUES (?, ?, ?, NOW() + INTERVAL ? SECOND)')
        ->execute([$usuarioId, $tipo, tokens_hash($token), TOKENS_DURACION[$tipo]]);
    return $token;
}

/** Token vigente y sin usar (no lo consume). */
function tokens_validar(string $token, string $tipo): ?array
{
    if (!tokens_formato_valido($token) || !isset(TOKENS_DURACION[$tipo])) {
        return null;
    }
    $st = db()->prepare('SELECT id, usuario_id, expira_en FROM tokens_usuario WHERE token_hash = ? AND tipo = ? AND usado_en IS NULL AND expira_en > NOW() LIMIT 1');
    $st->execute([tokens_hash($token), $tipo]);
    $fila = $st->fetch();
    return $fila ?: null;
}

/** Consume el token de forma atómica. Devuelve el id del usuario o null. */
function tokens_consumir(string $token, string $tipo): ?int
{
    $fila = tokens_validar($token, $tipo);
    if ($fila === null) {
        return null;
    }
    $st = db()->prepare('UPDATE tokens_usuario SET usado_en = NOW() WHERE id = ? AND usado_en IS NULL AND expira_en > NOW()');
    $st->execute([$fila['id']]);
    return $st->rowCount() === 1 ? (int) $fila['usuario_id'] : null;
}

function tokens_invalidar_usuario(int $usuarioId, string $tipo): void
{
    db()->prepare('UPDATE tokens_usuario SET usado_en = NOW() WHERE usuario_id = ? AND tipo = ? AND usado_en IS NULL')
        ->execute([$usuarioId, $tipo]);
}
