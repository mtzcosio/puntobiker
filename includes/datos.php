<?php
declare(strict_types=1);

/*
 * Consultas de datos (datos_*) y configuración del portal.
 * Toda consulta a tablas maestras filtra eliminado = 0.
 */

// ---------------------------------------------------------------------------
// Configuración
// ---------------------------------------------------------------------------

/** Claves que se guardan cifradas. Las de pagos deben coincidir con pagos_claves_sensibles() (lo verifica una prueba). */
const CONFIGURACION_SENSIBLES = [
    'smtp.contrasena',
    'pagos.stripe.llave_secreta', 'pagos.stripe.webhook_secreto',
    'pagos.mercadopago.llave_secreta', 'pagos.mercadopago.webhook_secreto',
    'pagos.conekta.llave_secreta',
];

/**
 * Configuración vigente (cacheada por petición). Los valores cifrados NO se
 * incluyen en claro: se reemplazan por la máscara "••••1234".
 *
 * @return array<string,string>
 */
function configuracion_activa(bool $recargar = false): array
{
    static $cache = null;
    if ($cache === null || $recargar) {
        // Se arma aparte: si la consulta falla, la caché no queda vacía a medias.
        $nueva = [];
        foreach (db()->query('SELECT clave, valor, cifrado FROM configuracion')->fetchAll() as $fila) {
            if ((int) $fila['cifrado'] === 1) {
                $claro = cifrado_descifrar((string) $fila['valor']);
                $nueva[$fila['clave']] = $claro === null ? '' : cifrado_enmascarar($claro);
            } elseif ($fila['clave'] !== 'seguridad.sal_ip') {
                $nueva[$fila['clave']] = (string) $fila['valor'];
            }
        }
        $cache = $nueva;
    }
    return $cache;
}

function configuracion_valor(string $clave, string $porDefecto = ''): string
{
    return configuracion_activa()[$clave] ?? $porDefecto;
}

/** Valor sensible descifrado (solo para uso interno, nunca para la UI). */
function configuracion_secreto(string $clave): ?string
{
    $st = db()->prepare('SELECT valor, cifrado FROM configuracion WHERE clave = ?');
    $st->execute([$clave]);
    $fila = $st->fetch();
    if (!$fila || $fila['valor'] === '') {
        return null;
    }
    return (int) $fila['cifrado'] === 1 ? cifrado_descifrar((string) $fila['valor']) : (string) $fila['valor'];
}

/**
 * Guarda un valor. Los sensibles se cifran; si no hay APP_CLAVE se lanza
 * excepción y no se guarda nada.
 */
function configuracion_guardar(string $clave, string $valor, ?int $usuarioId = null): void
{
    $cifrar = in_array($clave, CONFIGURACION_SENSIBLES, true) && $valor !== '';
    $guardar = $cifrar ? cifrado_cifrar($valor) : $valor;
    db()->prepare('INSERT INTO configuracion (clave, valor, cifrado, usuario_modificacion, fecha_modificacion) VALUES (?, ?, ?, ?, NOW())
                   ON DUPLICATE KEY UPDATE valor = VALUES(valor), cifrado = VALUES(cifrado), usuario_modificacion = VALUES(usuario_modificacion), fecha_modificacion = NOW()')
        ->execute([$clave, $guardar, $cifrar ? 1 : 0, $usuarioId]);
    configuracion_activa(true);
}

/** Sal para el hash de IP. Se crea sola la primera vez. */
function configuracion_sal_ip(): string
{
    static $sal = null;
    if ($sal !== null) {
        return $sal;
    }
    $st = db()->prepare("SELECT valor FROM configuracion WHERE clave = 'seguridad.sal_ip'");
    $st->execute();
    $valor = $st->fetchColumn();
    if (!is_string($valor) || strlen($valor) < 32) {
        $nueva = bin2hex(random_bytes(32));
        db()->prepare("INSERT IGNORE INTO configuracion (clave, valor, cifrado) VALUES ('seguridad.sal_ip', ?, 0)")->execute([$nueva]);
        $st->execute();
        $valor = (string) $st->fetchColumn();
    }
    return $sal = $valor;
}

// ---------------------------------------------------------------------------
// Usuarios
// ---------------------------------------------------------------------------

const DATOS_ESTATUS_USUARIO = ['pendiente', 'activo', 'suspendido'];

const DATOS_SELECT_USUARIO = 'SELECT u.*, r.clave AS rol_clave, r.nombre AS rol_nombre, r.es_admin, r.exige_2fa
    FROM usuarios u JOIN roles r ON r.id = u.rol_id';

function datos_usuario_por_id(int $id): ?array
{
    $st = db()->prepare(DATOS_SELECT_USUARIO . ' WHERE u.id = ? AND u.eliminado = 0');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function datos_usuario_por_email(string $email): ?array
{
    $st = db()->prepare(DATOS_SELECT_USUARIO . ' WHERE u.email = ? AND u.eliminado = 0');
    $st->execute([mb_strtolower(trim($email))]);
    return $st->fetch() ?: null;
}

/** ¿Existe el correo, incluso en cuentas eliminadas? (el índice único lo exige) */
function datos_email_existe(string $email): bool
{
    $st = db()->prepare('SELECT 1 FROM usuarios WHERE email = ? LIMIT 1');
    $st->execute([mb_strtolower(trim($email))]);
    return (bool) $st->fetchColumn();
}

/** Columnas por las que se puede ordenar (lista blanca). */
const DATOS_ORDEN_USUARIOS = [
    'nombre' => 'u.nombre',
    'email' => 'u.email',
    'fecha' => 'u.fecha_creacion',
    'acceso' => 'u.ultimo_acceso',
];

/** @return array{filas:list<array>,total:int} */
function datos_usuarios_listar(array $filtros, int $pagina = 1, int $porPagina = 20): array
{
    $where = ['u.eliminado = 0'];
    $params = [];
    if (($filtros['q'] ?? '') !== '') {
        $where[] = '(u.nombre LIKE ? OR u.email LIKE ?)';
        $like = '%' . addcslashes((string) $filtros['q'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    if (in_array($filtros['estatus'] ?? '', DATOS_ESTATUS_USUARIO, true)) {
        $where[] = 'u.estatus = ?';
        $params[] = $filtros['estatus'];
    }
    if (!empty($filtros['rol_id'])) {
        $where[] = 'u.rol_id = ?';
        $params[] = (int) $filtros['rol_id'];
    }
    $sqlWhere = ' WHERE ' . implode(' AND ', $where);
    $st = db()->prepare('SELECT COUNT(*) FROM usuarios u' . $sqlWhere);
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $orden = DATOS_ORDEN_USUARIOS[$filtros['orden'] ?? ''] ?? 'u.fecha_creacion';
    $direccion = ($filtros['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
    $offset = max(0, ($pagina - 1) * $porPagina);
    $st = db()->prepare(DATOS_SELECT_USUARIO . $sqlWhere . " ORDER BY {$orden} {$direccion}, u.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) $offset);
    $st->execute($params);
    return ['filas' => $st->fetchAll(), 'total' => $total];
}

/** Superadmins activos (opcionalmente bloqueando filas dentro de una transacción). */
function datos_contar_superadmins_activos(bool $bloquear = false): int
{
    $sql = "SELECT u.id FROM usuarios u JOIN roles r ON r.id = u.rol_id
            WHERE r.clave = 'superadmin' AND u.estatus = 'activo' AND u.eliminado = 0";
    $filas = db()->query($sql . ($bloquear ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_COLUMN);
    return count($filas);
}

/** Datos mínimos para auditoría (sin secretos). */
function datos_usuario_para_auditoria(array $u): array
{
    return [
        'nombre' => $u['nombre'] ?? null,
        'email' => $u['email'] ?? null,
        'rol' => $u['rol_clave'] ?? null,
        'estatus' => $u['estatus'] ?? null,
        'debe_cambiar' => (int) ($u['debe_cambiar_contrasena'] ?? 0),
        'dos_pasos' => !empty($u['totp_activado_en']),
    ];
}

/** @return list<array> */
function datos_notas_usuario(int $usuarioId): array
{
    $st = db()->prepare('SELECT n.*, a.nombre AS autor FROM notas_usuario n LEFT JOIN usuarios a ON a.id = n.usuario_creacion
                         WHERE n.usuario_id = ? AND n.eliminado = 0 ORDER BY n.id DESC');
    $st->execute([$usuarioId]);
    return $st->fetchAll();
}

// ---------------------------------------------------------------------------
// Roles y permisos
// ---------------------------------------------------------------------------

/** @return list<array> */
function datos_roles(): array
{
    return db()->query('SELECT * FROM roles WHERE eliminado = 0 ORDER BY orden, id')->fetchAll();
}

function datos_rol(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM roles WHERE id = ? AND eliminado = 0');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function datos_rol_por_clave(string $clave): ?array
{
    $st = db()->prepare('SELECT * FROM roles WHERE clave = ? AND eliminado = 0');
    $st->execute([$clave]);
    return $st->fetch() ?: null;
}

/** @return list<array> */
function datos_permisos(): array
{
    return db()->query('SELECT * FROM permisos WHERE eliminado = 0 ORDER BY grupo, clave')->fetchAll();
}

/** @return list<string> claves de permiso del rol */
function datos_permisos_de_rol(int $rolId): array
{
    $st = db()->prepare('SELECT p.clave FROM rol_permiso rp JOIN permisos p ON p.id = rp.permiso_id
                         JOIN roles r ON r.id = rp.rol_id
                         WHERE rp.rol_id = ? AND p.eliminado = 0 AND r.eliminado = 0');
    $st->execute([$rolId]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/** @return array<int,array<int,true>> rol_id => [permiso_id => true] */
function datos_matriz_permisos(): array
{
    $matriz = [];
    foreach (db()->query('SELECT rol_id, permiso_id FROM rol_permiso')->fetchAll() as $f) {
        $matriz[(int) $f['rol_id']][(int) $f['permiso_id']] = true;
    }
    return $matriz;
}

// ---------------------------------------------------------------------------
// Plantillas de correo
// ---------------------------------------------------------------------------

/** @return list<array> */
function datos_plantillas(): array
{
    return db()->query('SELECT * FROM plantillas_correo WHERE eliminado = 0 ORDER BY id')->fetchAll();
}

function datos_plantilla(string $clave): ?array
{
    $st = db()->prepare('SELECT * FROM plantillas_correo WHERE clave = ? AND eliminado = 0');
    $st->execute([$clave]);
    return $st->fetch() ?: null;
}

// ---------------------------------------------------------------------------
// Resumen del panel
// ---------------------------------------------------------------------------

function datos_resumen(): array
{
    $pdo = db();
    $porEstatus = array_fill_keys(DATOS_ESTATUS_USUARIO, 0);
    foreach ($pdo->query('SELECT estatus, COUNT(*) c FROM usuarios WHERE eliminado = 0 GROUP BY estatus')->fetchAll() as $f) {
        $porEstatus[$f['estatus']] = (int) $f['c'];
    }
    $recientes = $pdo->query(DATOS_SELECT_USUARIO . ' WHERE u.eliminado = 0 ORDER BY u.fecha_creacion DESC LIMIT 5')->fetchAll();
    $altas7 = (int) $pdo->query('SELECT COUNT(*) FROM usuarios WHERE eliminado = 0 AND fecha_creacion > NOW() - INTERVAL 7 DAY')->fetchColumn();
    $fallos = (int) $pdo->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'login_fallido' AND fecha > NOW() - INTERVAL 24 HOUR")->fetchColumn();
    $bloqueos = (int) $pdo->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'bloqueo_intentos' AND fecha > NOW() - INTERVAL 24 HOUR")->fetchColumn();
    $adminsSin2fa = (int) $pdo->query("SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id
        WHERE (r.es_admin = 1 OR r.exige_2fa = 1) AND u.eliminado = 0 AND u.estatus = 'activo' AND u.totp_activado_en IS NULL")->fetchColumn();
    return [
        'por_estatus' => $porEstatus,
        'recientes' => $recientes,
        'altas_7_dias' => $altas7,
        'fallos_24h' => $fallos,
        'bloqueos_24h' => $bloqueos,
        'admins_sin_2fa' => $adminsSin2fa,
    ];
}

/**
 * Alertas de configuración para el resumen.
 *
 * @return list<array{tipo:string,mensaje:string}>
 */
function datos_alertas_configuracion(): array
{
    $alertas = [];
    if (!es_https()) {
        $alertas[] = ['tipo' => es_produccion() ? 'error' : 'aviso', 'mensaje' => 'El sitio no se está sirviendo por HTTPS.'];
    }
    if (!cifrado_disponible()) {
        $alertas[] = ['tipo' => 'error', 'mensaje' => 'Falta APP_CLAVE (o la extensión sodium): no se pueden guardar secretos ni activar 2FA. Ejecuta php database/generar_clave.php.'];
    }
    if (!correo_smtp_configurado()) {
        $alertas[] = ['tipo' => 'aviso', 'mensaje' => 'SMTP sin configurar: no se envían correos de verificación ni de recuperación.'];
    }
    if (entorno('APP_URL') === null) {
        $alertas[] = ['tipo' => 'aviso', 'mensaje' => 'APP_URL no está definido en database/.env: los enlaces de los correos pueden ser incorrectos.'];
    }
    if (!Auth::dosPasosObligatorio()) {
        $alertas[] = ['tipo' => 'error', 'mensaje' => 'El 2FA obligatorio para administradores está DESACTIVADO (APP_2FA_OBLIGATORIO=0 en database/.env). Actívalo antes de usar datos reales; en producción siempre es obligatorio.'];
    }
    $sin2fa = (int) db()->query("SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id
        WHERE (r.es_admin = 1 OR r.exige_2fa = 1) AND u.eliminado = 0 AND u.estatus = 'activo' AND u.totp_activado_en IS NULL")->fetchColumn();
    if ($sin2fa > 0) {
        $alertas[] = ['tipo' => 'aviso', 'mensaje' => "Hay {$sin2fa} cuenta(s) que deben usar 2FA y aún no lo activan."];
    }
    $ultimaLimpieza = configuracion_valor('sistema.ultima_limpieza');
    if ($ultimaLimpieza === '' || strtotime($ultimaLimpieza) < time() - 2 * 86400) {
        $alertas[] = ['tipo' => 'aviso', 'mensaje' => 'El cron de limpieza (database/limpiar.php) no ha corrido en las últimas 48 horas.'];
    }
    if (!extension_loaded('gd')) {
        $alertas[] = ['tipo' => 'aviso', 'mensaje' => 'La extensión GD no está activa: no se pueden subir imágenes.'];
    }
    return $alertas;
}
