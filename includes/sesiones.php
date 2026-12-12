<?php
declare(strict_types=1);

/*
 * Registro de sesiones en BD (para listarlas y revocarlas).
 * El id de sesión y la IP se guardan solo como hash.
 */

function sesiones_hash_id(string $idSesion): string
{
    return hash('sha256', 'sesion|' . $idSesion);
}

/** Registra la sesión actual del usuario. Devuelve el id de la fila. */
function sesiones_registrar(int $usuarioId): int
{
    db()->prepare('INSERT INTO sesiones_usuario (usuario_id, sesion_hash, ip_hash, agente, fecha_creacion, ultimo_uso) VALUES (?, ?, ?, ?, NOW(), NOW())')
        ->execute([$usuarioId, sesiones_hash_id(session_id()), ip_hash(), agente_cliente()]);
    return (int) db()->lastInsertId();
}

/** Tras session_regenerate_id(). */
function sesiones_actualizar_id(string $anterior, string $nuevo): void
{
    db()->prepare('UPDATE sesiones_usuario SET sesion_hash = ? WHERE sesion_hash = ?')
        ->execute([sesiones_hash_id($nuevo), sesiones_hash_id($anterior)]);
}

/** ¿La sesión actual sigue vigente en BD? Actualiza el último uso (máx. 1 vez por minuto). */
function sesiones_vigente(int $usuarioId): bool
{
    $st = db()->prepare('SELECT id, revocada_en, ultimo_uso < (NOW() - INTERVAL 1 MINUTE) AS tocar FROM sesiones_usuario WHERE sesion_hash = ? AND usuario_id = ? LIMIT 1');
    $st->execute([sesiones_hash_id(session_id()), $usuarioId]);
    $fila = $st->fetch();
    if (!$fila || $fila['revocada_en'] !== null) {
        return false;
    }
    if ((int) $fila['tocar'] === 1) {
        db()->prepare('UPDATE sesiones_usuario SET ultimo_uso = NOW() WHERE id = ?')->execute([$fila['id']]);
    }
    return true;
}

function sesiones_revocar_actual(): void
{
    db()->prepare('UPDATE sesiones_usuario SET revocada_en = NOW() WHERE sesion_hash = ? AND revocada_en IS NULL')
        ->execute([sesiones_hash_id(session_id())]);
}

/** Revoca una sesión concreta. Si se da $usuarioId, solo si le pertenece (anti-IDOR). */
function sesiones_revocar(int $sesionId, ?int $usuarioId = null): bool
{
    $sql = 'UPDATE sesiones_usuario SET revocada_en = NOW() WHERE id = ? AND revocada_en IS NULL';
    $params = [$sesionId];
    if ($usuarioId !== null) {
        $sql .= ' AND usuario_id = ?';
        $params[] = $usuarioId;
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount() === 1;
}

/** Revoca todas las sesiones del usuario, salvo (opcional) la actual. */
function sesiones_revocar_todas(int $usuarioId, bool $exceptoActual = false): int
{
    $sql = 'UPDATE sesiones_usuario SET revocada_en = NOW() WHERE usuario_id = ? AND revocada_en IS NULL';
    $params = [$usuarioId];
    if ($exceptoActual && session_status() === PHP_SESSION_ACTIVE) {
        $sql .= ' AND sesion_hash <> ?';
        $params[] = sesiones_hash_id(session_id());
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

function sesiones_obtener(int $sesionId): ?array
{
    $st = db()->prepare('SELECT * FROM sesiones_usuario WHERE id = ?');
    $st->execute([$sesionId]);
    return $st->fetch() ?: null;
}

/**
 * Sesiones activas (no revocadas y con uso en las últimas 12 h).
 * $usuarioId null = de todos los usuarios.
 *
 * @return list<array>
 */
function sesiones_listar(?int $usuarioId = null, int $limite = 200): array
{
    $sql = 'SELECT s.*, u.nombre, u.email FROM sesiones_usuario s JOIN usuarios u ON u.id = s.usuario_id
            WHERE s.revocada_en IS NULL AND s.ultimo_uso > (NOW() - INTERVAL ' . (int) SESION_ABSOLUTA . ' SECOND)';
    $params = [];
    if ($usuarioId !== null) {
        $sql .= ' AND s.usuario_id = ?';
        $params[] = $usuarioId;
    }
    $sql .= ' ORDER BY s.ultimo_uso DESC LIMIT ' . (int) $limite;
    $st = db()->prepare($sql);
    $st->execute($params);
    $actual = session_status() === PHP_SESSION_ACTIVE ? sesiones_hash_id(session_id()) : '';
    $filas = $st->fetchAll();
    foreach ($filas as &$f) {
        $f['es_actual'] = hash_equals($f['sesion_hash'], $actual);
    }
    return $filas;
}

/** ¿Este usuario ya había entrado desde esta IP y navegador? */
function sesiones_dispositivo_conocido(int $usuarioId): bool
{
    $st = db()->prepare('SELECT 1 FROM sesiones_usuario WHERE usuario_id = ? AND ip_hash = ? AND agente = ? LIMIT 1');
    $st->execute([$usuarioId, ip_hash(), agente_cliente()]);
    return (bool) $st->fetchColumn();
}

/** Descripción corta del navegador para la UI. */
function sesiones_describir_agente(string $agente): string
{
    $nav = 'Navegador';
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $marca => $nombre) {
        if (str_contains($agente, $marca)) {
            $nav = $nombre;
            break;
        }
    }
    $so = '';
    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $marca => $nombre) {
        if (str_contains($agente, $marca)) {
            $so = $nombre;
            break;
        }
    }
    return $so !== '' ? $nav . ' en ' . $so : ($agente === '' ? 'Desconocido' : $nav);
}
