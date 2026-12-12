<?php
declare(strict_types=1);

/*
 * Integrantes de un motoclub, gestionados por su Administrador de Club
 * (permiso club.integrantes.gestionar) y SOLO dentro de su propio club.
 *
 * - Sin cuenta: el club captura nombre, apodo y cargo.
 * - Con cuenta: el club envía una invitación por correo (token de un solo uso,
 *   7 días). La persona la acepta con la sesión iniciada en ESE correo; nadie
 *   queda ligado a un club sin consentirlo y no se revela si un correo tiene cuenta.
 * - Baja = estatus inactivo (se puede reactivar). La cuenta queda libre para otro
 *   club: el índice único integrantes.usuario_vigente solo cuenta integrantes activos.
 * - Roles: al aceptar, un Prospecto pasa a Miembro Oficial; el club puede asignar
 *   Miembro u Oficial de Ruta; al dar de baja vuelve a Prospecto. Las cuentas con
 *   rol Administrador de Club o de administración del portal solo las gestiona el superadmin.
 */

/** Roles que el Administrador de Club puede asignar a sus integrantes con cuenta. */
const INTEGRANTE_ROLES_ASIGNABLES = ['miembro', 'oficial_ruta'];

/** Roles que el club puede cambiar (incluye al Prospecto que aún no se actualiza). */
const INTEGRANTE_ROLES_GESTIONABLES = ['prospecto', 'miembro', 'oficial_ruta'];

const INTEGRANTE_ROL_INICIAL = 'miembro';
const INTEGRANTE_ROL_BAJA = 'prospecto';
const INTEGRANTE_INVITACION_DIAS = 7;
/** Máximo de invitaciones que un administrador de club envía en 24 horas (evita usarlo para spam). */
const INTEGRANTE_INVITACIONES_DIA = 30;

const INTEGRANTE_SELECT = 'SELECT i.*, u.email, u.estatus AS cuenta_estatus, r.clave AS rol_clave, r.nombre AS rol_nombre, r.es_admin
    FROM integrantes i
    LEFT JOIN usuarios u ON u.id = i.usuario_id AND u.eliminado = 0
    LEFT JOIN roles r ON r.id = u.rol_id';

/**
 * ¿Puede el actor gestionar integrantes de su club? null = sí; si no, el motivo.
 */
function integrante_puede_gestionar(?array $club): ?string
{
    return match (true) {
        !Auth::tienePermiso('club.integrantes.gestionar') => 'Tu rol no permite gestionar integrantes.',
        $club === null => 'No perteneces a ningún motoclub.',
        $club['estatus'] !== 'activo' => 'Tu motoclub no está activo: la gestión de integrantes está detenida.',
        default => null,
    };
}

/** Integrante del club indicado (IDOR: nunca se busca solo por id). */
function integrante_obtener(int $id, int $motoclubId): ?array
{
    $st = db()->prepare(INTEGRANTE_SELECT . ' WHERE i.id = ? AND i.motoclub_id = ? AND i.eliminado = 0');
    $st->execute([$id, $motoclubId]);
    return $st->fetch() ?: null;
}

/**
 * @param array{q?:string,estatus?:string} $filtros  estatus: activo (defecto), inactivo o todos
 * @return list<array>
 */
function integrante_listar(int $motoclubId, array $filtros = []): array
{
    $where = ['i.motoclub_id = ?', 'i.eliminado = 0'];
    $params = [$motoclubId];
    $estatus = $filtros['estatus'] ?? 'activo';
    if ($estatus === 'activo' || $estatus === 'inactivo') {
        $where[] = 'i.estatus = ?';
        $params[] = $estatus;
    }
    if (($filtros['q'] ?? '') !== '') {
        $where[] = '(i.nombre LIKE ? OR i.apodo LIKE ? OR i.cargo LIKE ?)';
        $like = '%' . addcslashes((string) $filtros['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    $st = db()->prepare(INTEGRANTE_SELECT . ' WHERE ' . implode(' AND ', $where) . " ORDER BY i.estatus = 'activo' DESC, i.cargo = '', i.nombre");
    $st->execute($params);
    return $st->fetchAll();
}

/** @return array{activos:int,inactivos:int,con_cuenta:int,invitaciones:int} */
function integrante_conteo(int $motoclubId): array
{
    $st = db()->prepare("SELECT SUM(estatus = 'activo') activos, SUM(estatus = 'inactivo') inactivos,
            SUM(estatus = 'activo' AND usuario_id IS NOT NULL) con_cuenta,
            SUM(estatus = 'activo' AND invitacion_hash IS NOT NULL AND invitacion_vence > NOW()) invitaciones
        FROM integrantes WHERE motoclub_id = ? AND eliminado = 0");
    $st->execute([$motoclubId]);
    return array_map('intval', $st->fetch() ?: []) + ['activos' => 0, 'inactivos' => 0, 'con_cuenta' => 0, 'invitaciones' => 0];
}

/**
 * Valida nombre, apodo y cargo.
 *
 * @return array{0:?array{nombre:string,apodo:string,cargo:string},1:?string}
 */
function integrante_validar(array $entrada): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace("\0", '', $entrada[$c])) : '';
    $nombre = validar_nombre($texto('nombre'));
    $apodo = validar_linea($texto('apodo'), 0, 60);
    $cargo = validar_linea($texto('cargo'), 0, 60);
    $error = match (true) {
        $nombre === null => 'El nombre debe tener de 2 a 120 letras (sin números ni símbolos).',
        $apodo === null => 'El apodo admite hasta 60 caracteres.',
        $cargo === null => 'El cargo admite hasta 60 caracteres.',
        default => null,
    };
    return $error !== null ? [null, $error] : [['nombre' => $nombre, 'apodo' => $apodo, 'cargo' => $cargo], null];
}

/**
 * Alta de un integrante. Si trae correo, se le envía la invitación.
 *
 * @return array{ok:bool,id?:int,error?:string,invitacion?:?bool}
 */
function integrante_crear(array $club, array $actor, array $datos, string $correo = ''): array
{
    if ($correo !== '' && validar_email($correo) === null) {
        return ['ok' => false, 'error' => 'El correo de la invitación no es válido.'];
    }
    db()->prepare("INSERT INTO integrantes (motoclub_id, nombre, apodo, cargo, estatus, usuario_creacion) VALUES (?, ?, ?, ?, 'activo', ?)")
        ->execute([$club['id'], $datos['nombre'], $datos['apodo'], $datos['cargo'], $actor['id']]);
    $id = (int) db()->lastInsertId();
    expediente_historial_registrar($id, (int) $club['id'], 'alta', 'Alta en el club' . ($datos['cargo'] !== '' ? ' como ' . $datos['cargo'] : ''), (int) $actor['id']);
    auditoria_registrar('integrante_alta', 'integrantes', $id, null, ['motoclub_id' => (int) $club['id']] + $datos);
    $invitacion = null;
    if ($correo !== '') {
        $error = integrante_invitar($club, $actor, $id, $correo, $invitacion);
        if ($error !== null) {
            return ['ok' => true, 'id' => $id, 'error' => $error, 'invitacion' => false];
        }
    }
    return ['ok' => true, 'id' => $id, 'invitacion' => $invitacion];
}

/**
 * Edita nombre, apodo y cargo; y el rol de su cuenta si $rolClave no es null.
 */
function integrante_editar(array $club, array $actor, int $id, array $datos, ?string $rolClave = null): ?string
{
    $antes = integrante_obtener($id, (int) $club['id']);
    if ($antes === null) {
        return 'El integrante no existe en tu club.';
    }
    $rolNuevo = null;
    if ($rolClave !== null && $antes['usuario_id'] !== null && $rolClave !== $antes['rol_clave']) {
        $error = integrante_validar_rol($actor, $antes, $rolClave);
        if ($error !== null) {
            return $error;
        }
        $rolNuevo = $rolClave;
    }
    db()->prepare('UPDATE integrantes SET nombre = ?, apodo = ?, cargo = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ? AND eliminado = 0')
        ->execute([$datos['nombre'], $datos['apodo'], $datos['cargo'], $actor['id'], $id, $club['id']]);
    if ($rolNuevo !== null) {
        integrante_cambiar_rol((int) $antes['usuario_id'], $rolNuevo, $actor);
    }
    if ((string) $antes['cargo'] !== $datos['cargo']) {
        expediente_historial_registrar($id, (int) $club['id'], 'cargo',
            $datos['cargo'] === '' ? 'Deja el cargo de ' . $antes['cargo'] : 'Cargo: ' . $datos['cargo'] . ($antes['cargo'] !== '' ? ' (antes ' . $antes['cargo'] . ')' : ''),
            (int) $actor['id']);
    }
    auditoria_registrar('integrante_editado', 'integrantes', $id, integrante_para_auditoria($antes), integrante_para_auditoria(integrante_obtener($id, (int) $club['id'])));
    return null;
}

/** ¿Puede el actor dejar la cuenta del integrante con $rolClave? */
function integrante_validar_rol(array $actor, array $integrante, string $rolClave): ?string
{
    return match (true) {
        (int) $integrante['usuario_id'] === (int) $actor['id'] => 'No puedes cambiar tu propio rol.',
        $integrante['estatus'] !== 'activo' => 'El integrante está dado de baja.',
        !in_array((string) $integrante['rol_clave'], INTEGRANTE_ROLES_GESTIONABLES, true) => 'El rol de esa cuenta solo lo cambia la administración del portal.',
        !in_array($rolClave, INTEGRANTE_ROLES_ASIGNABLES, true) => 'Rol no permitido.',
        default => null,
    };
}

/** Cambia el rol de una cuenta y cierra sus sesiones (igual que desde Usuarios). */
function integrante_cambiar_rol(int $usuarioId, string $rolClave, array $actor): void
{
    $rol = datos_rol_por_clave($rolClave);
    $cuenta = datos_usuario_por_id($usuarioId);
    if ($rol === null || $cuenta === null || (int) $cuenta['rol_id'] === (int) $rol['id']) {
        return;
    }
    db()->prepare('UPDATE usuarios SET rol_id = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')
        ->execute([$rol['id'], $actor['id'], $usuarioId]);
    if ($usuarioId === (int) $actor['id']) {
        // Es quien hace la petición (al aceptar una invitación): sigue dentro con el rol nuevo.
        $_SESSION['rol_id'] = (int) $rol['id'];
        sesion_regenerar();
        sesiones_revocar_todas($usuarioId, true);
        Auth::reiniciarCache();
    } else {
        sesiones_revocar_todas($usuarioId);
    }
    auditoria_registrar('rol_cambiado', 'usuarios', $usuarioId, ['rol' => $cuenta['rol_clave']], ['rol' => $rolClave, 'motivo' => 'integrantes']);
}

/**
 * Envía (o reenvía) la invitación para ligar una cuenta a un integrante sin cuenta.
 *
 * @param bool|null $enviado  sale con true si el correo se envió
 */
function integrante_invitar(array $club, array $actor, int $id, string $correo, ?bool &$enviado = null): ?string
{
    $enviado = false;
    $correo = validar_email($correo);
    $integrante = integrante_obtener($id, (int) $club['id']);
    if ($correo === null) {
        return 'El correo de la invitación no es válido.';
    }
    if ($integrante === null || $integrante['estatus'] !== 'activo') {
        return 'El integrante no existe o está dado de baja.';
    }
    if ($integrante['usuario_id'] !== null) {
        return 'Ese integrante ya tiene una cuenta ligada.';
    }
    $repetido = db()->prepare('SELECT COUNT(*) FROM integrantes i LEFT JOIN usuarios u ON u.id = i.usuario_id
        WHERE i.motoclub_id = ? AND i.id <> ? AND i.eliminado = 0 AND i.estatus = \'activo\'
          AND (u.email = ? OR (i.correo_invitacion = ? AND i.invitacion_vence > NOW()))');
    $repetido->execute([$club['id'], $id, $correo, $correo]);
    if ((int) $repetido->fetchColumn() > 0) {
        return 'Ese correo ya pertenece o fue invitado a otro integrante de tu club.';
    }
    $recientes = db()->prepare("SELECT COUNT(*) FROM auditoria WHERE accion = 'integrante_invitado' AND usuario_id = ? AND fecha > NOW() - INTERVAL 1 DAY");
    $recientes->execute([$actor['id']]);
    if ((int) $recientes->fetchColumn() >= INTEGRANTE_INVITACIONES_DIA) {
        return 'Alcanzaste el máximo de ' . INTEGRANTE_INVITACIONES_DIA . ' invitaciones en 24 horas. Intenta más tarde.';
    }

    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE integrantes SET correo_invitacion = ?, invitacion_hash = ?, invitacion_vence = NOW() + INTERVAL ' . INTEGRANTE_INVITACION_DIAS . ' DAY,
            usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ?')
        ->execute([$correo, tokens_hash($token), $actor['id'], $id, $club['id']]);
    auditoria_registrar('integrante_invitado', 'integrantes', $id, null, ['correo' => $correo]);
    $enviado = correo_enviar_plantilla('integrante_invitacion', $correo, [
        'nombre' => (string) $integrante['nombre'],
        'club' => (string) $club['nombre'],
        'invita' => (string) $actor['nombre'],
        'enlace' => url_absoluta('unirse.php?token=' . $token),
    ]);
    return null;
}

function integrante_cancelar_invitacion(array $club, array $actor, int $id): ?string
{
    $st = db()->prepare("UPDATE integrantes SET correo_invitacion = '', invitacion_hash = NULL, invitacion_vence = NULL,
            usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ? AND eliminado = 0 AND invitacion_hash IS NOT NULL");
    $st->execute([$actor['id'], $id, $club['id']]);
    if ($st->rowCount() !== 1) {
        return 'No hay una invitación pendiente para ese integrante.';
    }
    auditoria_registrar('integrante_invitacion_cancelada', 'integrantes', $id);
    return null;
}

/** Baja: estatus inactivo, se cancela su invitación y su cuenta (si la hay) vuelve a Prospecto. */
function integrante_baja(array $club, array $actor, int $id): ?string
{
    $antes = integrante_obtener($id, (int) $club['id']);
    $error = match (true) {
        $antes === null => 'El integrante no existe en tu club.',
        $antes['estatus'] !== 'activo' => 'El integrante ya está dado de baja.',
        $antes['usuario_id'] !== null && (int) $antes['usuario_id'] === (int) $actor['id'] => 'No puedes darte de baja a ti mismo.',
        $antes['usuario_id'] !== null && !in_array((string) $antes['rol_clave'], INTEGRANTE_ROLES_GESTIONABLES, true) => 'Esa cuenta es de administración: solo la administración del portal puede darla de baja.',
        default => null,
    };
    if ($error !== null) {
        return $error;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE integrantes SET estatus = 'inactivo', correo_invitacion = '', invitacion_hash = NULL, invitacion_vence = NULL,
                usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ? AND estatus = 'activo'")
            ->execute([$actor['id'], $id, $club['id']]);
        if ($antes['usuario_id'] !== null && $antes['rol_clave'] !== INTEGRANTE_ROL_BAJA) {
            integrante_cambiar_rol((int) $antes['usuario_id'], INTEGRANTE_ROL_BAJA, $actor);
        }
        expediente_historial_registrar($id, (int) $club['id'], 'baja', 'Baja del club', (int) $actor['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    auditoria_registrar('integrante_baja', 'integrantes', $id, integrante_para_auditoria($antes), integrante_para_auditoria(integrante_obtener($id, (int) $club['id'])));
    return null;
}

/**
 * Al eliminar una cuenta: si era integrante activo de un club, queda dado de baja
 * (su expediente sigue en el club como integrante inactivo, sin cuenta). Corre dentro
 * de la transacción de auth/usuarios.php.
 */
function integrante_baja_por_cuenta_eliminada(int $usuarioId, array $actor): ?int
{
    $integrante = motoclub_integrante_de_usuario($usuarioId);
    if ($integrante === null) {
        return null;
    }
    db()->prepare("UPDATE integrantes SET estatus = 'inactivo', usuario_id = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")
        ->execute([$actor['id'], $integrante['id']]);
    expediente_historial_registrar((int) $integrante['id'], (int) $integrante['motoclub_id'], 'baja', 'Baja: su cuenta se eliminó del portal', (int) $actor['id']);
    return (int) $integrante['motoclub_id'];
}

/** Reactiva a un integrante dado de baja (si su cuenta no pertenece ya a otro club). */
function integrante_reactivar(array $club, array $actor, int $id): ?string
{
    $antes = integrante_obtener($id, (int) $club['id']);
    if ($antes === null || $antes['estatus'] !== 'inactivo') {
        return 'El integrante no está dado de baja.';
    }
    if ($antes['usuario_id'] !== null && motoclub_integrante_de_usuario((int) $antes['usuario_id']) !== null) {
        return 'Esa cuenta ya pertenece a otro motoclub: no se puede reactivar aquí.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE integrantes SET estatus = 'activo', usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ? AND estatus = 'inactivo'")
            ->execute([$actor['id'], $id, $club['id']]);
        if ($antes['usuario_id'] !== null && $antes['rol_clave'] === INTEGRANTE_ROL_BAJA) {
            integrante_cambiar_rol((int) $antes['usuario_id'], INTEGRANTE_ROL_INICIAL, $actor);
        }
        expediente_historial_registrar($id, (int) $club['id'], 'reactivacion', 'Reactivación en el club', (int) $actor['id']);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') {
            return 'Esa cuenta ya pertenece a otro motoclub: no se puede reactivar aquí.';
        }
        throw $e;
    }
    auditoria_registrar('integrante_reactivado', 'integrantes', $id, integrante_para_auditoria($antes), integrante_para_auditoria(integrante_obtener($id, (int) $club['id'])));
    return null;
}

const INTEGRANTE_SELECT_INVITACION = "SELECT i.*, m.nombre AS club_nombre, m.estatus AS club_estatus, m.logo AS club_logo
    FROM integrantes i JOIN motoclubs m ON m.id = i.motoclub_id AND m.eliminado = 0
    WHERE i.invitacion_vence > NOW() AND i.eliminado = 0 AND i.estatus = 'activo' AND i.usuario_id IS NULL";

/** Invitación vigente por su token en claro (con los datos del club), o null. */
function integrante_invitacion(string $token): ?array
{
    if (!tokens_formato_valido($token)) {
        return null;
    }
    $st = db()->prepare(INTEGRANTE_SELECT_INVITACION . ' AND i.invitacion_hash = ?');
    $st->execute([tokens_hash($token)]);
    return $st->fetch() ?: null;
}

/**
 * Invitaciones vigentes para el correo de la cuenta, de clubes activos. Solo si
 * el correo está verificado: eso prueba que es su dueño y permite aceptarlas
 * desde el panel sin volver a abrir el enlace del correo.
 *
 * @return list<array>
 */
function integrante_invitaciones_para(array $usuario): array
{
    if (empty($usuario['email_verificado_en'])) {
        return [];
    }
    $st = db()->prepare(INTEGRANTE_SELECT_INVITACION . " AND i.invitacion_hash IS NOT NULL AND i.correo_invitacion = ? AND m.estatus = 'activo' ORDER BY i.invitacion_vence DESC");
    $st->execute([mb_strtolower((string) $usuario['email'])]);
    return $st->fetchAll();
}

/** Invitación vigente con ese id dirigida al correo (verificado) de la cuenta, o null. */
function integrante_invitacion_para(array $usuario, int $integranteId): ?array
{
    foreach (integrante_invitaciones_para($usuario) as $invitacion) {
        if ((int) $invitacion['id'] === $integranteId) {
            return $invitacion;
        }
    }
    return null;
}

/**
 * La cuenta con sesión iniciada acepta la invitación del enlace (token).
 * Si es Prospecto, pasa a Miembro Oficial.
 */
function integrante_aceptar(string $token, array $usuario): ?string
{
    return integrante_ligar(integrante_invitacion($token), $usuario);
}

/** Acepta desde el panel una invitación dirigida a su correo verificado. */
function integrante_aceptar_desde_panel(int $integranteId, array $usuario): ?string
{
    return integrante_ligar(integrante_invitacion_para($usuario, $integranteId), $usuario);
}

/** Rechaza una invitación dirigida a su correo: deja de estar vigente (el club puede reenviarla). */
function integrante_rechazar_invitacion(int $integranteId, array $usuario): ?string
{
    $invitacion = integrante_invitacion_para($usuario, $integranteId);
    if ($invitacion === null) {
        return 'La invitación no es válida, ya se usó o venció.';
    }
    db()->prepare("UPDATE integrantes SET correo_invitacion = '', invitacion_hash = NULL, invitacion_vence = NULL,
            usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND invitacion_hash = ?")
        ->execute([$usuario['id'], $invitacion['id'], $invitacion['invitacion_hash']]);
    auditoria_registrar('integrante_invitacion_rechazada', 'integrantes', (int) $invitacion['id'], null, ['usuario_id' => (int) $usuario['id']]);
    return null;
}

/** Liga la cuenta al integrante de la invitación (validaciones comunes a ambos caminos). */
function integrante_ligar(?array $invitacion, array $usuario): ?string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $error = match (true) {
            $invitacion === null => 'La invitación no es válida, ya se usó o venció. Pide al club que te envíe otra.',
            $invitacion['club_estatus'] !== 'activo' => 'El motoclub no está activo por ahora.',
            !hash_equals((string) $invitacion['correo_invitacion'], mb_strtolower((string) $usuario['email'])) => 'La invitación es para otro correo. Entra con la cuenta de ese correo.',
            motoclub_integrante_de_usuario((int) $usuario['id']) !== null => 'Ya perteneces a un motoclub: una cuenta solo puede pertenecer a un club.',
            default => null,
        };
        if ($error !== null) {
            $pdo->rollBack();
            return $error;
        }
        $st = $pdo->prepare("UPDATE integrantes SET usuario_id = ?, correo_invitacion = '', invitacion_hash = NULL, invitacion_vence = NULL,
                usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND invitacion_hash = ? AND usuario_id IS NULL");
        $st->execute([$usuario['id'], $usuario['id'], $invitacion['id'], $invitacion['invitacion_hash']]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            return 'La invitación ya se usó.';
        }
        if ($usuario['rol_clave'] === INTEGRANTE_ROL_BAJA) {
            integrante_cambiar_rol((int) $usuario['id'], INTEGRANTE_ROL_INICIAL, $usuario);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            return 'Ya perteneces a un motoclub: una cuenta solo puede pertenecer a un club.';
        }
        throw $e;
    }
    auditoria_registrar('integrante_cuenta_ligada', 'integrantes', (int) $invitacion['id'], null, ['usuario_id' => (int) $usuario['id'], 'motoclub_id' => (int) $invitacion['motoclub_id']]);
    return null;
}

/** Estado de la cuenta del integrante para la lista. */
function integrante_estado_cuenta(array $i): string
{
    if ($i['usuario_id'] !== null) {
        return 'ligada';
    }
    if ($i['invitacion_hash'] !== null) {
        return strtotime((string) $i['invitacion_vence']) > time() ? 'invitado' : 'vencida';
    }
    return 'sin_cuenta';
}

function integrante_para_auditoria(?array $i): ?array
{
    return $i === null ? null : array_intersect_key($i, array_flip(['motoclub_id', 'usuario_id', 'nombre', 'apodo', 'cargo', 'estatus', 'rol_clave']));
}
