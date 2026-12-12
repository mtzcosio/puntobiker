<?php
declare(strict_types=1);

/*
 * Bitácora de auditoría. Solo inserciones: no se edita ni se borra desde la app.
 * Nunca guarda contraseñas, tokens ni secretos.
 */

/** Fragmentos de claves que jamás se guardan. */
const AUDITORIA_CLAVES_PROHIBIDAS = [
    'password', 'contrasena', 'contraseña', 'pass', 'token', 'secreto', 'secret', 'totp',
    'codigo', 'clave_api', 'api_key', 'csrf', 'hash', 'cifrado',
];

/** Quita recursivamente cualquier dato sensible. */
function auditoria_limpiar_datos(?array $datos): ?array
{
    if ($datos === null) {
        return null;
    }
    $limpio = [];
    foreach ($datos as $clave => $valor) {
        $claveTexto = mb_strtolower((string) $clave);
        foreach (AUDITORIA_CLAVES_PROHIBIDAS as $prohibida) {
            if (str_contains($claveTexto, $prohibida)) {
                $limpio[$clave] = '[omitido]';
                continue 2;
            }
        }
        if (is_array($valor)) {
            $limpio[$clave] = auditoria_limpiar_datos($valor);
        } elseif (is_string($valor)) {
            $limpio[$clave] = mb_substr($valor, 0, 500);
        } else {
            $limpio[$clave] = $valor;
        }
    }
    return $limpio;
}

/**
 * Registra un evento. $usuarioId por defecto es el usuario de la sesión.
 * Nunca rompe la petición: si falla, se escribe en el log.
 */
function auditoria_registrar(string $accion, string $entidad = '', int|string|null $id = null, ?array $antes = null, ?array $despues = null, ?int $usuarioId = null): void
{
    try {
        $usuarioId ??= isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
        $json = static fn (?array $d): ?string => $d === null ? null : json_encode(auditoria_limpiar_datos($d), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        db()->prepare('INSERT INTO auditoria (usuario_id, accion, entidad, entidad_id, datos_antes, datos_despues, ip_hash, agente, fecha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([
                $usuarioId,
                mb_substr($accion, 0, 60),
                mb_substr($entidad, 0, 60),
                $id === null ? null : (string) $id,
                $json($antes),
                $json($despues),
                PHP_SAPI === 'cli' ? '' : ip_hash(),
                PHP_SAPI === 'cli' ? 'cli' : agente_cliente(),
            ]);
    } catch (Throwable $e) {
        if (Database::esFalloDeConexion($e)) {
            throw $e;
        }
        error_log('[auditoria] No se pudo registrar "' . $accion . '": ' . $e->getMessage());
    }
}

/**
 * Filtros permitidos (lista blanca) → cláusula WHERE y parámetros.
 *
 * @return array{0:string,1:list<mixed>}
 */
function auditoria_where(array $filtros): array
{
    $where = ['1 = 1'];
    $params = [];
    if (!empty($filtros['usuario_id'])) {
        $where[] = 'a.usuario_id = ?';
        $params[] = (int) $filtros['usuario_id'];
    }
    if (!empty($filtros['usuario'])) {
        $where[] = '(u.email LIKE ? OR u.nombre LIKE ?)';
        $like = '%' . addcslashes((string) $filtros['usuario'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    if (!empty($filtros['accion'])) {
        $where[] = 'a.accion = ?';
        $params[] = (string) $filtros['accion'];
    }
    if (!empty($filtros['entidad'])) {
        $where[] = 'a.entidad = ?';
        $params[] = (string) $filtros['entidad'];
    }
    if (!empty($filtros['entidad_id'])) {
        $where[] = 'a.entidad_id = ?';
        $params[] = (string) $filtros['entidad_id'];
    }
    if (!empty($filtros['desde'])) {
        $where[] = 'a.fecha >= ?';
        $params[] = $filtros['desde'] . ' 00:00:00';
    }
    if (!empty($filtros['hasta'])) {
        $where[] = 'a.fecha <= ?';
        $params[] = $filtros['hasta'] . ' 23:59:59';
    }
    return [implode(' AND ', $where), $params];
}

/** @return array{filas:list<array>,total:int} */
function auditoria_listar(array $filtros, int $pagina = 1, int $porPagina = 25): array
{
    [$where, $params] = auditoria_where($filtros);
    $base = 'FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id WHERE ' . $where;
    $st = db()->prepare('SELECT COUNT(*) ' . $base);
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $offset = max(0, ($pagina - 1) * $porPagina);
    $st = db()->prepare('SELECT a.*, u.nombre AS usuario_nombre, u.email AS usuario_email ' . $base . ' ORDER BY a.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) $offset);
    $st->execute($params);
    return ['filas' => $st->fetchAll(), 'total' => $total];
}

/** @return list<string> */
function auditoria_acciones(): array
{
    return db()->query('SELECT DISTINCT accion FROM auditoria ORDER BY accion')->fetchAll(PDO::FETCH_COLUMN);
}

/** @return list<string> */
function auditoria_entidades(): array
{
    return db()->query("SELECT DISTINCT entidad FROM auditoria WHERE entidad <> '' ORDER BY entidad")->fetchAll(PDO::FETCH_COLUMN);
}

/** Escribe el CSV directamente a la salida (sin cargar todo en memoria). */
function auditoria_exportar_csv(array $filtros): void
{
    [$where, $params] = auditoria_where($filtros);
    $st = db()->prepare('SELECT a.id, a.fecha, u.email AS usuario, a.accion, a.entidad, a.entidad_id, a.datos_antes, a.datos_despues, a.agente
        FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id WHERE ' . $where . ' ORDER BY a.id DESC LIMIT 50000');
    $st->execute($params);
    $salida = fopen('php://output', 'wb');
    fwrite($salida, "\xEF\xBB\xBF"); // BOM para Excel
    fputcsv($salida, ['id', 'fecha', 'usuario', 'accion', 'entidad', 'entidad_id', 'datos_antes', 'datos_despues', 'agente']);
    while ($fila = $st->fetch()) {
        // Evita inyección de fórmulas en hojas de cálculo.
        $fila = array_map(static function ($v): string {
            $v = (string) ($v ?? '');
            return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
        }, $fila);
        fputcsv($salida, $fila);
    }
    fclose($salida);
}
