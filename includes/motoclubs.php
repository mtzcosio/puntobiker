<?php
declare(strict_types=1);

/*
 * Motoclubs: solicitud de alta con aprobación manual de la administración.
 *
 * Flujo: un usuario (permiso motoclubs.solicitar) envía la solicitud → el club
 * queda en «revision» y se avisa por correo a quien tenga motoclubs.gestionar →
 * la administración aprueba (el solicitante pasa a Administrador de Club y queda
 * como su primer integrante) o rechaza con motivo. Por ahora no hay cobro en
 * línea: si el alta tiene costo, el pago se confirma a mano antes de aprobar.
 *
 * Una cuenta pertenece a un solo motoclub: lo garantiza el índice único de
 * integrantes.usuario_vigente y se comprueba también aquí antes de cada paso.
 */

const MOTOCLUB_ESTATUS = [
    'revision' => 'En revisión',
    'activo' => 'Activo',
    'rechazado' => 'Rechazado',
    'suspendido' => 'Suspendido',
];

/** Clase de etiqueta (CSS) para cada estatus. */
const MOTOCLUB_ETIQUETAS = [
    'revision' => 'pendiente',
    'activo' => 'activo',
    'rechazado' => 'suspendido',
    'suspendido' => 'suspendido',
];

const MOTOCLUB_ESTADOS = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua',
    'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México', 'Guanajuato', 'Guerrero',
    'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit', 'Nuevo León', 'Oaxaca', 'Puebla',
    'Querétaro', 'Quintana Roo', 'San Luis Potosí', 'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas',
    'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas',
];

/** País predeterminado (y el único con estados de lista fija y mapa por estados). */
const MOTOCLUB_PAIS_LOCAL = 'MX';

/**
 * Países admitidos: código ISO 3166-1 alfa-2 => nombre en español, México
 * primero y luego en orden alfabético. Salen del mapa mundial generado.
 *
 * @return array<string,string>
 */
function motoclub_paises(): array
{
    static $paises = null;
    if ($paises === null) {
        $mapa = require RAIZ . '/includes/datos/mundo_paises.php';
        $paises = [MOTOCLUB_PAIS_LOCAL => $mapa['paises'][MOTOCLUB_PAIS_LOCAL]['nombre']];
        foreach ($mapa['paises'] as $iso => $p) {
            $paises[$iso] ??= $p['nombre'];
        }
    }
    return $paises;
}

function motoclub_pais_nombre(string $iso): string
{
    return motoclub_paises()[$iso] ?? $iso;
}

/**
 * Valida país y estado. En México el estado es de la lista fija (campo
 * «estado»); en otro país es texto libre (campo «estado_otro», o «estado» si
 * viene de un formulario sin ese campo).
 *
 * @return array{0:?string,1:?string,2:?string} [país, estado, error]
 */
function motoclub_ubicacion_validar(mixed $pais, mixed $estadoMx, mixed $estadoOtro): array
{
    $pais = is_string($pais) && $pais !== '' ? $pais : MOTOCLUB_PAIS_LOCAL;
    if (!isset(motoclub_paises()[$pais])) {
        return [null, null, 'Elige el país de la lista.'];
    }
    if ($pais === MOTOCLUB_PAIS_LOCAL) {
        $estado = validar_enum($estadoMx, MOTOCLUB_ESTADOS);
        return $estado === null ? [null, null, 'Elige el estado de la lista.'] : [$pais, $estado, null];
    }
    $texto = is_string($estadoOtro) && trim($estadoOtro) !== '' ? $estadoOtro : (is_string($estadoMx) ? $estadoMx : '');
    $estado = validar_linea(motoclub_nombre_limpio($texto), 2, 80);
    return $estado === null ? [null, null, 'Escribe el estado, provincia o región (2 a 80 caracteres).'] : [$pais, $estado, null];
}

/** «Ciudad, Estado» y, fuera de México, «, País». */
function motoclub_sede(array $fila): string
{
    $pais = (string) ($fila['pais'] ?? MOTOCLUB_PAIS_LOCAL);
    return $fila['ciudad'] . ', ' . $fila['estado'] . ($pais !== MOTOCLUB_PAIS_LOCAL ? ', ' . motoclub_pais_nombre($pais) : '');
}

/**
 * Campos de país y estado (select de estados para México, texto para otro
 * país; app.js muestra solo el que aplica). $prefijo: '' o 'capitulo_'.
 */
function motoclub_ubicacion_html(string $pais, string $estado, string $prefijo = '', bool $obligatorio = true): string
{
    $pais = isset(motoclub_paises()[$pais]) ? $pais : MOTOCLUB_PAIS_LOCAL;
    $esLocal = $pais === MOTOCLUB_PAIS_LOCAL;
    $opcionesPais = '';
    foreach (motoclub_paises() as $iso => $nombre) {
        $opcionesPais .= '<option value="' . e($iso) . '"' . ($iso === $pais ? ' selected' : '') . '>' . e($nombre) . '</option>';
    }
    $opcionesEstado = '<option value="">Elige…</option>';
    foreach (MOTOCLUB_ESTADOS as $e) {
        $opcionesEstado .= '<option value="' . e($e) . '"' . ($esLocal && $estado === $e ? ' selected' : '') . '>' . e($e) . '</option>';
    }
    $id = 'campo_' . $prefijo;
    return '<div class="campo"><label for="' . $id . 'pais">País</label><select id="' . $id . 'pais" name="' . $prefijo . 'pais" data-pais' . ($obligatorio ? ' required' : '') . '>' . $opcionesPais . '</select></div>'
        . '<div class="campo" data-solo-pais="local"><label for="' . $id . 'estado">Estado</label><select id="' . $id . 'estado" name="' . $prefijo . 'estado">' . $opcionesEstado . '</select></div>'
        . '<div class="campo" data-solo-pais="otro"><label for="' . $id . 'estado_otro">Estado, provincia o región</label>'
        . '<input id="' . $id . 'estado_otro" name="' . $prefijo . 'estado_otro" type="text" maxlength="80" value="' . e($esLocal ? '' : $estado) . '"></div>';
}

/** Rol que recibe el solicitante al aprobarse su club. */
const MOTOCLUB_ROL_ADMINISTRADOR = 'admin_club';

/** Logo del club: imagen recodificada, lado mayor de 800 px. */
const MOTOCLUB_LOGO_LADO = 800;

const MOTOCLUB_SELECT = 'SELECT m.*, u.nombre AS solicitante_nombre, u.email AS solicitante_email,
        r.nombre AS revisor_nombre
    FROM motoclubs m
    JOIN usuarios u ON u.id = m.solicitante_id
    LEFT JOIN usuarios r ON r.id = m.revisado_por';

function motoclub_obtener(int $id, bool $bloquear = false): ?array
{
    $st = db()->prepare(MOTOCLUB_SELECT . ' WHERE m.id = ? AND m.eliminado = 0' . ($bloquear ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Club al que pertenece la cuenta como integrante activo, o null. */
function motoclub_de_usuario(int $usuarioId): ?array
{
    $st = db()->prepare(MOTOCLUB_SELECT . " JOIN integrantes i ON i.motoclub_id = m.id
        WHERE i.usuario_id = ? AND i.eliminado = 0 AND i.estatus = 'activo' AND m.eliminado = 0 LIMIT 1");
    $st->execute([$usuarioId]);
    return $st->fetch() ?: null;
}

/** Última solicitud enviada por la cuenta (cualquier estatus), o null. */
function motoclub_ultima_solicitud(int $usuarioId): ?array
{
    $st = db()->prepare(MOTOCLUB_SELECT . ' WHERE m.solicitante_id = ? AND m.eliminado = 0 ORDER BY m.id DESC LIMIT 1');
    $st->execute([$usuarioId]);
    return $st->fetch() ?: null;
}

/** Registro de integrante activo de la cuenta, o null (dado de baja = libre para otro club). */
function motoclub_integrante_de_usuario(int $usuarioId): ?array
{
    $st = db()->prepare("SELECT * FROM integrantes WHERE usuario_id = ? AND eliminado = 0 AND estatus = 'activo' LIMIT 1");
    $st->execute([$usuarioId]);
    return $st->fetch() ?: null;
}

/** Quita espacios sobrantes de un nombre de club. */
function motoclub_nombre_limpio(string $nombre): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $nombre));
}

/**
 * ¿Hay otro club vigente (no rechazado) con ese nombre? La intercalación
 * utf8mb4_unicode_ci compara sin distinguir mayúsculas ni acentos.
 */
function motoclub_nombre_ocupado(string $nombre, int $exceptoId = 0): bool
{
    $st = db()->prepare("SELECT COUNT(*) FROM motoclubs WHERE nombre = ? AND id <> ? AND eliminado = 0 AND estatus <> 'rechazado'");
    $st->execute([motoclub_nombre_limpio($nombre), $exceptoId]);
    return (int) $st->fetchColumn() > 0;
}

/**
 * Valida los datos del formulario del club (solicitud o edición).
 *
 * @param array<string,mixed> $entrada
 * @return array{0:?array<string,mixed>,1:?string} [datos limpios, error]
 */
function motoclub_validar(array $entrada, bool $conSolicitante = true): array
{
    $texto = static fn (string $campo): string => is_string($entrada[$campo] ?? null) ? trim(str_replace("\0", '', $entrada[$campo])) : '';
    $nombre = validar_linea(motoclub_nombre_limpio($texto('nombre')), 3, 120);
    $siglas = validar_linea($texto('siglas'), 0, 20);
    $lema = validar_linea($texto('lema'), 0, 160);
    $descripcion = validar_texto(str_replace("\r\n", "\n", $texto('descripcion')), 0, 1000);
    $ciudad = validar_linea($texto('ciudad'), 2, 80);
    [$pais, $estado, $errorUbicacion] = motoclub_ubicacion_validar($entrada['pais'] ?? null, $entrada['estado'] ?? null, $entrada['estado_otro'] ?? null);
    $anioTexto = $texto('anio_fundacion');
    $anio = $anioTexto === '' ? null : validar_entero($anioTexto, 1900, (int) date('Y'));
    $telefono = preg_replace('/[\s\-().]/', '', $texto('telefono')) ?? '';
    $cargo = $texto('cargo') === '' ? 'Presidente' : validar_linea($texto('cargo'), 2, 60);

    $error = match (true) {
        $nombre === null => 'El nombre del club debe tener de 3 a 120 caracteres.',
        $siglas === null => 'Las siglas admiten hasta 20 caracteres.',
        $lema === null => 'El lema admite hasta 160 caracteres en una sola línea.',
        $descripcion === null => 'La presentación admite hasta 1000 caracteres de texto.',
        $ciudad === null => 'Escribe la ciudad o municipio de la sede.',
        $errorUbicacion !== null => $errorUbicacion,
        $anioTexto !== '' && $anio === null => 'El año de fundación no es válido.',
        $conSolicitante && preg_match('/^\+?\d{10,15}$/', $telefono) !== 1 => 'Escribe un teléfono de contacto de 10 a 15 dígitos.',
        $conSolicitante && $cargo === null => 'Tu cargo en el club debe tener de 2 a 60 caracteres.',
        default => null,
    };
    if ($error !== null) {
        return [null, $error];
    }
    return [[
        'nombre' => $nombre,
        'siglas' => $siglas,
        'lema' => $lema,
        'descripcion' => $descripcion,
        'ciudad' => $ciudad,
        'estado' => $estado,
        'pais' => $pais,
        'anio_fundacion' => $anio,
        'telefono' => $telefono,
        'cargo_solicitante' => $cargo,
    ], null];
}

/**
 * ¿Puede esta cuenta solicitar un club? null = sí; si no, el motivo.
 */
function motoclub_puede_solicitar(array $usuario): ?string
{
    $uid = (int) $usuario['id'];
    if (motoclub_integrante_de_usuario($uid) !== null) {
        return 'Ya perteneces a un motoclub: una cuenta solo puede pertenecer a un club.';
    }
    $ultima = motoclub_ultima_solicitud($uid);
    if ($ultima !== null && $ultima['estatus'] === 'revision') {
        return 'Ya tienes una solicitud en revisión. Espera la respuesta de la administración.';
    }
    return null;
}

/**
 * Registra la solicitud de alta y avisa a la administración.
 *
 * @param array<string,mixed> $datos  de motoclub_validar()
 * @param array<string,mixed>|null $logo  elemento de $_FILES (opcional)
 * @return array{ok:bool,id?:int,error?:string}
 */
function motoclub_solicitar(array $usuario, array $datos, ?array $logo = null): array
{
    $motivo = motoclub_puede_solicitar($usuario);
    if ($motivo !== null) {
        return ['ok' => false, 'error' => $motivo];
    }
    if (motoclub_nombre_ocupado($datos['nombre'])) {
        return ['ok' => false, 'error' => 'Ya existe un motoclub registrado o en revisión con ese nombre.'];
    }
    $nombreLogo = '';
    if ($logo !== null && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $subida = archivo_guardar_subida($logo, ARCHIVOS_IMAGENES, ARCHIVOS_MAX_BYTES, ['lado_maximo' => MOTOCLUB_LOGO_LADO]);
        if (!$subida['ok']) {
            return ['ok' => false, 'error' => 'Logo: ' . $subida['error']];
        }
        $nombreLogo = $subida['nombre'];
    }

    $uid = (int) $usuario['id'];
    try {
        // La liga de la ficha (puntobiker.com/SLUG) se reserva desde la solicitud; se publica al aprobarse.
        for ($intento = 1; ; $intento++) {
            $slug = motoclub_slug_libre($datos['nombre']);
            try {
                db()->prepare('INSERT INTO motoclubs (nombre, siglas, lema, descripcion, ciudad, estado, pais, anio_fundacion, logo, slug, telefono,
                        estatus, solicitante_id, cargo_solicitante, usuario_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'revision\', ?, ?, ?)')
                    ->execute([
                        $datos['nombre'], $datos['siglas'], $datos['lema'], $datos['descripcion'], $datos['ciudad'], $datos['estado'], $datos['pais'],
                        $datos['anio_fundacion'], $nombreLogo, $slug, $datos['telefono'], $uid, $datos['cargo_solicitante'], $uid,
                    ]);
                break;
            } catch (PDOException $e) {
                // Otra solicitud tomó la misma liga al mismo tiempo: se calcula la siguiente.
                if ($e->getCode() !== '23000' || $intento >= 3 || !str_contains($e->getMessage(), 'uq_motoclubs_slug')) {
                    throw $e;
                }
            }
        }
    } catch (Throwable $e) {
        if ($nombreLogo !== '') {
            archivo_borrar($nombreLogo);
        }
        throw $e;
    }
    $id = (int) db()->lastInsertId();
    $club = motoclub_obtener($id);
    auditoria_registrar('motoclub_solicitado', 'motoclubs', $id, null, motoclub_para_auditoria($club));
    motoclub_avisar_solicitud($club);
    return ['ok' => true, 'id' => $id];
}

/**
 * Correo de aviso a cada cuenta activa con permiso motoclubs.gestionar.
 * Devuelve a cuántas se envió.
 */
function motoclub_avisar_solicitud(array $club): int
{
    $st = db()->query("SELECT DISTINCT u.nombre, u.email FROM usuarios u
        JOIN rol_permiso rp ON rp.rol_id = u.rol_id
        JOIN permisos p ON p.id = rp.permiso_id AND p.clave = 'motoclubs.gestionar'
        WHERE u.eliminado = 0 AND u.estatus = 'activo'");
    $enviados = 0;
    foreach ($st->fetchAll() as $admin) {
        $ok = correo_enviar_plantilla('motoclub_solicitud', (string) $admin['email'], [
            'nombre' => (string) $admin['nombre'],
            'solicitante' => (string) $club['solicitante_nombre'],
            'correo' => (string) $club['solicitante_email'],
            'club' => (string) $club['nombre'],
            'sede' => motoclub_sede($club),
            'enlace' => url_absoluta('admin/motoclub.php?id=' . (int) $club['id']),
        ]);
        $enviados += $ok ? 1 : 0;
    }
    return $enviados;
}

/**
 * Aprueba una solicitud: club activo, el solicitante pasa a Administrador de
 * Club (si no tiene ya un rol de administración del portal) y queda como su
 * primer integrante con el cargo que indicó. Todo en una transacción.
 *
 * @param bool|null $correoEnviado  sale con true si el aviso al solicitante se envió
 * @return string|null  error, o null si se aprobó
 */
function motoclub_aprobar(int $id, array $actor, string $nota, ?bool &$correoEnviado = null): ?string
{
    $correoEnviado = false;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $club = motoclub_obtener($id, true);
        if ($club === null || $club['estatus'] !== 'revision') {
            $pdo->rollBack();
            return 'La solicitud ya no está en revisión.';
        }
        $solicitante = datos_usuario_por_id((int) $club['solicitante_id']);
        if ($solicitante === null || $solicitante['estatus'] !== 'activo') {
            $pdo->rollBack();
            return 'La cuenta del solicitante no está activa: no se puede aprobar.';
        }
        if (motoclub_integrante_de_usuario((int) $solicitante['id']) !== null) {
            $pdo->rollBack();
            return 'El solicitante ya pertenece a otro motoclub.';
        }
        if (motoclub_nombre_ocupado((string) $club['nombre'], $id)) {
            $pdo->rollBack();
            return 'Ya hay otro motoclub vigente con ese nombre.';
        }

        $pdo->prepare("UPDATE motoclubs SET estatus = 'activo', revision_nota = ?, revisado_por = ?, fecha_revision = NOW(),
                usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?")
            ->execute([$nota, $actor['id'], $actor['id'], $id]);
        $pdo->prepare('INSERT INTO integrantes (motoclub_id, usuario_id, nombre, cargo, estatus, usuario_creacion) VALUES (?, ?, ?, ?, \'activo\', ?)')
            ->execute([$id, $solicitante['id'], $solicitante['nombre'], $club['cargo_solicitante'], $actor['id']]);
        expediente_historial_registrar((int) $pdo->lastInsertId(), $id, 'alta',
            'Alta como fundador del club en el portal' . ($club['cargo_solicitante'] !== '' ? ' (' . $club['cargo_solicitante'] . ')' : ''), (int) $actor['id']);

        $rolNuevo = null;
        if ((int) $solicitante['es_admin'] !== 1 && $solicitante['rol_clave'] !== MOTOCLUB_ROL_ADMINISTRADOR) {
            $rolNuevo = datos_rol_por_clave(MOTOCLUB_ROL_ADMINISTRADOR);
            if ($rolNuevo === null) {
                throw new RuntimeException('No existe el rol ' . MOTOCLUB_ROL_ADMINISTRADOR . '. Ejecuta las migraciones.');
            }
            $pdo->prepare('UPDATE usuarios SET rol_id = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')
                ->execute([$rolNuevo['id'], $actor['id'], $solicitante['id']]);
            // Igual que al cambiar el rol desde Usuarios: sus sesiones se cierran.
            sesiones_revocar_todas((int) $solicitante['id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    auditoria_registrar('motoclub_aprobado', 'motoclubs', $id, motoclub_para_auditoria($club), motoclub_para_auditoria(motoclub_obtener($id)));
    if ($rolNuevo !== null) {
        auditoria_registrar('rol_cambiado', 'usuarios', (int) $solicitante['id'], ['rol' => $solicitante['rol_clave']], ['rol' => $rolNuevo['clave'], 'motivo' => 'motoclub_aprobado']);
    }
    $correoEnviado = correo_enviar_plantilla('motoclub_aprobado', (string) $solicitante['email'], [
        'nombre' => (string) $solicitante['nombre'],
        'club' => (string) $club['nombre'],
        'enlace' => url_absoluta('login.php'),
    ]);
    return null;
}

/** Rechaza una solicitud en revisión con su motivo (se envía al solicitante). */
function motoclub_rechazar(int $id, array $actor, string $motivo, ?bool &$correoEnviado = null): ?string
{
    $correoEnviado = false;
    $antes = motoclub_obtener($id);
    if ($antes === null || $antes['estatus'] !== 'revision') {
        return 'La solicitud ya no está en revisión.';
    }
    // Rechazada: libera la liga para que el club pueda volver a solicitarla.
    $st = db()->prepare("UPDATE motoclubs SET estatus = 'rechazado', slug = NULL, revision_nota = ?, revisado_por = ?, fecha_revision = NOW(),
            usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND estatus = 'revision' AND eliminado = 0");
    $st->execute([$motivo, $actor['id'], $actor['id'], $id]);
    if ($st->rowCount() !== 1) {
        return 'La solicitud ya no está en revisión.';
    }
    auditoria_registrar('motoclub_rechazado', 'motoclubs', $id, motoclub_para_auditoria($antes), motoclub_para_auditoria(motoclub_obtener($id)));
    $correoEnviado = correo_enviar_plantilla('motoclub_rechazado', (string) $antes['solicitante_email'], [
        'nombre' => (string) $antes['solicitante_nombre'],
        'club' => (string) $antes['nombre'],
        'motivo' => $motivo,
        'enlace' => url_absoluta('app/motoclub.php'),
    ]);
    return null;
}

/** Suspende (activo → suspendido, con motivo) o reactiva (suspendido → activo) un club. */
function motoclub_cambiar_estatus(int $id, array $actor, string $nuevo, string $nota = ''): ?string
{
    $desde = match ($nuevo) {
        'suspendido' => 'activo',
        'activo' => 'suspendido',
        default => null,
    };
    $antes = motoclub_obtener($id);
    if ($desde === null || $antes === null || $antes['estatus'] !== $desde) {
        return 'Ese cambio de estatus no aplica al club.';
    }
    $st = db()->prepare('UPDATE motoclubs SET estatus = ?, revision_nota = ?, usuario_modificacion = ?, fecha_modificacion = NOW()
            WHERE id = ? AND estatus = ? AND eliminado = 0');
    $st->execute([$nuevo, $nota !== '' ? $nota : $antes['revision_nota'], $actor['id'], $id, $desde]);
    if ($st->rowCount() !== 1) {
        return 'El club cambió mientras tanto. Vuelve a intentarlo.';
    }
    auditoria_registrar($nuevo === 'suspendido' ? 'motoclub_suspendido' : 'motoclub_reactivado', 'motoclubs', $id,
        motoclub_para_auditoria($antes), motoclub_para_auditoria(motoclub_obtener($id)));
    return null;
}

/** Lo que se pierde al eliminar un club (para avisarlo antes). */
function motoclub_impacto_eliminar(int $id): array
{
    $st = db()->prepare("SELECT
            (SELECT COUNT(*) FROM integrantes WHERE motoclub_id = ? AND eliminado = 0 AND estatus = 'activo') AS integrantes,
            (SELECT COUNT(*) FROM integrantes WHERE motoclub_id = ? AND eliminado = 0 AND estatus = 'activo' AND usuario_id IS NOT NULL) AS cuentas,
            (SELECT COUNT(*) FROM insignias_otorgadas WHERE motoclub_id = ? AND eliminado = 0) AS parches");
    $st->execute([$id, $id, $id]);
    return array_map('intval', $st->fetch());
}

/**
 * Elimina un motoclub (solo superadmin; borrado lógico, en cualquier estatus).
 * Sus integrantes se dan de baja y se eliminan: las cuentas quedan libres para otro
 * club y, si eran del club (Administrador, Oficial de Ruta, Miembro), vuelven a
 * Prospecto con sus sesiones cerradas. La liga se libera, la ficha, el directorio,
 * la vitrina y los QR de emergencia dejan de mostrarse. Expedientes, motos y
 * participaciones quedan en la BD (borrado lógico) pero ya no son accesibles.
 */
function motoclub_eliminar(int $id, array $actor): ?string
{
    if (!reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede eliminar motoclubs.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $club = motoclub_obtener($id, true);
        if ($club === null) {
            $pdo->rollBack();
            return 'El motoclub no existe.';
        }
        $st = $pdo->prepare("SELECT i.id, i.usuario_id, i.estatus, r.clave AS rol_clave, r.es_admin
                FROM integrantes i LEFT JOIN usuarios u ON u.id = i.usuario_id AND u.eliminado = 0 LEFT JOIN roles r ON r.id = u.rol_id
                WHERE i.motoclub_id = ? AND i.eliminado = 0 FOR UPDATE");
        $st->execute([$id]);
        $integrantes = $st->fetchAll();
        foreach ($integrantes as $i) {
            if ($i['estatus'] === 'activo' && $i['usuario_id'] !== null && (int) $i['es_admin'] !== 1
                && in_array((string) $i['rol_clave'], [...INTEGRANTE_ROLES_GESTIONABLES, MOTOCLUB_ROL_ADMINISTRADOR], true)) {
                integrante_cambiar_rol((int) $i['usuario_id'], INTEGRANTE_ROL_BAJA, $actor);
            }
            if ($i['estatus'] === 'activo') {
                expediente_historial_registrar((int) $i['id'], $id, 'baja', 'Baja: el motoclub se eliminó del portal', (int) $actor['id']);
            }
        }
        $pdo->prepare("UPDATE integrantes SET estatus = 'inactivo', eliminado = 1, correo_invitacion = '', invitacion_hash = NULL, invitacion_vence = NULL,
                usuario_modificacion = ?, fecha_modificacion = NOW() WHERE motoclub_id = ? AND eliminado = 0")
            ->execute([$actor['id'], $id]);
        $pdo->prepare('UPDATE motoclubs SET eliminado = 1, slug = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')
            ->execute([$actor['id'], $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    auditoria_registrar('motoclub_eliminado', 'motoclubs', $id, motoclub_para_auditoria($club), ['eliminado' => true, 'integrantes' => count($integrantes)]);
    return null;
}

/**
 * Edita los datos generales de un club (la administración del portal).
 *
 * @param array<string,mixed> $datos  de motoclub_validar(..., false)
 */
function motoclub_editar(int $id, array $actor, array $datos, ?array $logo = null, bool $quitarLogo = false): ?string
{
    $antes = motoclub_obtener($id);
    if ($antes === null) {
        return 'El motoclub no existe.';
    }
    if ($antes['estatus'] !== 'rechazado' && motoclub_nombre_ocupado($datos['nombre'], $id)) {
        return 'Ya existe otro motoclub vigente con ese nombre.';
    }
    $nombreLogo = (string) $antes['logo'];
    $logoNuevo = '';
    if ($logo !== null && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $subida = archivo_guardar_subida($logo, ARCHIVOS_IMAGENES, ARCHIVOS_MAX_BYTES, ['lado_maximo' => MOTOCLUB_LOGO_LADO]);
        if (!$subida['ok']) {
            return 'Logo: ' . $subida['error'];
        }
        $logoNuevo = $nombreLogo = $subida['nombre'];
    } elseif ($quitarLogo) {
        $nombreLogo = '';
    }
    try {
        db()->prepare('UPDATE motoclubs SET nombre = ?, siglas = ?, lema = ?, descripcion = ?, ciudad = ?, estado = ?, pais = ?, anio_fundacion = ?, logo = ?,
                usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
            ->execute([$datos['nombre'], $datos['siglas'], $datos['lema'], $datos['descripcion'], $datos['ciudad'], $datos['estado'], $datos['pais'],
                $datos['anio_fundacion'], $nombreLogo, $actor['id'], $id]);
    } catch (Throwable $e) {
        if ($logoNuevo !== '') {
            archivo_borrar($logoNuevo);
        }
        throw $e;
    }
    if ($antes['logo'] !== '' && $antes['logo'] !== $nombreLogo) {
        archivo_borrar((string) $antes['logo']);
    }
    auditoria_registrar('motoclub_editado', 'motoclubs', $id, motoclub_para_auditoria($antes), motoclub_para_auditoria(motoclub_obtener($id)));
    return null;
}

/**
 * Lista paginada para la administración.
 *
 * @param array{q?:string,estatus?:string,estado?:string} $filtros
 * @return array{filas:list<array>,total:int}
 */
function motoclub_listar(array $filtros, int $pagina = 1, int $porPagina = 20): array
{
    $where = ['m.eliminado = 0'];
    $params = [];
    if (($filtros['q'] ?? '') !== '') {
        $where[] = '(m.nombre LIKE ? OR m.siglas LIKE ? OR m.ciudad LIKE ? OR u.nombre LIKE ? OR u.email LIKE ?)';
        $like = '%' . addcslashes((string) $filtros['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if (isset(MOTOCLUB_ESTATUS[$filtros['estatus'] ?? ''])) {
        $where[] = 'm.estatus = ?';
        $params[] = $filtros['estatus'];
    }
    if (in_array($filtros['estado'] ?? '', MOTOCLUB_ESTADOS, true)) {
        $where[] = 'm.estado = ?';
        $params[] = $filtros['estado'];
    }
    $condicion = ' WHERE ' . implode(' AND ', $where);
    $total = db()->prepare('SELECT COUNT(*) FROM motoclubs m JOIN usuarios u ON u.id = m.solicitante_id' . $condicion);
    $total->execute($params);
    $desde = max(0, ($pagina - 1) * $porPagina);
    // En revisión primero (lo que hay que atender), luego lo más reciente.
    $st = db()->prepare(MOTOCLUB_SELECT . $condicion . " ORDER BY m.estatus = 'revision' DESC, m.fecha_creacion DESC LIMIT {$porPagina} OFFSET {$desde}");
    $st->execute($params);
    return ['filas' => $st->fetchAll(), 'total' => (int) $total->fetchColumn()];
}

/** @return array<string,int> estatus => cantidad */
function motoclub_conteo(): array
{
    $conteo = array_fill_keys(array_keys(MOTOCLUB_ESTATUS), 0);
    foreach (db()->query('SELECT estatus, COUNT(*) c FROM motoclubs WHERE eliminado = 0 GROUP BY estatus')->fetchAll() as $f) {
        $conteo[$f['estatus']] = (int) $f['c'];
    }
    return $conteo;
}

/** @return list<array> integrantes vigentes del club */
function motoclub_integrantes(int $motoclubId): array
{
    $st = db()->prepare('SELECT i.*, u.email FROM integrantes i LEFT JOIN usuarios u ON u.id = i.usuario_id
        WHERE i.motoclub_id = ? AND i.eliminado = 0 ORDER BY i.cargo = \'\', i.nombre');
    $st->execute([$motoclubId]);
    return $st->fetchAll();
}

function motoclub_logo_url(array $club): string
{
    return $club['logo'] !== '' && archivo_ruta((string) $club['logo']) !== null ? archivo_url((string) $club['logo']) : '';
}

function motoclub_etiqueta(string $estatus): string
{
    return '<span class="etiqueta etiqueta-' . e(MOTOCLUB_ETIQUETAS[$estatus] ?? 'pendiente') . '">' . e(MOTOCLUB_ESTATUS[$estatus] ?? $estatus) . '</span>';
}

/** Datos para la auditoría (sin el teléfono de contacto). */
function motoclub_para_auditoria(?array $club): ?array
{
    if ($club === null) {
        return null;
    }
    return array_intersect_key($club, array_flip(['nombre', 'slug', 'siglas', 'lema', 'ciudad', 'estado', 'pais', 'anio_fundacion', 'logo', 'estatus', 'solicitante_id', 'cargo_solicitante', 'revision_nota']));
}

/**
 * Campos del formulario del club (solicitud en app/ y edición en admin/).
 *
 * @param array<string,mixed> $v  valores actuales
 * @param bool $conNombre  false en la ficha del club: el nombre solo lo cambia la administración del portal
 */
function motoclub_campos_html(array $v, bool $conSolicitante, bool $conNombre = true): string
{
    $valor = static fn (string $c): string => (string) ($v[$c] ?? '');
    $pais = $valor('pais') !== '' ? $valor('pais') : MOTOCLUB_PAIS_LOCAL;
    $estado = $pais !== MOTOCLUB_PAIS_LOCAL && $valor('estado_otro') !== '' ? $valor('estado_otro') : $valor('estado');
    $html = ($conNombre ? campo('nombre', 'Nombre del motoclub', 'text', $valor('nombre'), ['required' => true, 'minlength' => 3, 'maxlength' => 120]) : '')
        . campo('siglas', 'Siglas (opcional)', 'text', $valor('siglas'), ['maxlength' => 20])
        . campo('ciudad', 'Ciudad o municipio de la sede', 'text', $valor('ciudad'), ['required' => true, 'maxlength' => 80])
        . motoclub_ubicacion_html($pais, $estado)
        . campo('anio_fundacion', 'Año de fundación (opcional)', 'number', $valor('anio_fundacion'), ['min' => 1900, 'max' => (int) date('Y'), 'inputmode' => 'numeric'])
        . campo('lema', 'Lema (opcional)', 'text', $valor('lema'), ['maxlength' => 160]);
    if ($conSolicitante) {
        $html .= campo('cargo', 'Tu cargo en el club', 'text', $valor('cargo') !== '' ? $valor('cargo') : 'Presidente', ['required' => true, 'maxlength' => 60, 'list' => 'cargos_club'])
            . '<datalist id="cargos_club"><option value="Presidente"><option value="Vicepresidente"><option value="Secretario"><option value="Tesorero"></datalist>'
            . campo('telefono', 'Teléfono de contacto (privado)', 'tel', $valor('telefono'), ['required' => true, 'maxlength' => 20, 'autocomplete' => 'tel',
                'title' => 'Solo lo ve la administración del portal, para confirmar la solicitud.']);
    }
    $html .= '<div class="campo campo-completo"><label for="campo_descripcion">Presentación del club (opcional)</label>'
        . '<textarea id="campo_descripcion" name="descripcion" rows="4" maxlength="1000">' . e($valor('descripcion')) . '</textarea></div>';
    $logoActual = isset($v['logo']) && is_string($v['logo']) ? motoclub_logo_url($v) : '';
    $html .= '<div class="campo campo-completo"><label for="campo_logo">Logo o escudo (PNG, JPG, WEBP o GIF; máx. 2 MB)</label>';
    if ($logoActual !== '') {
        $html .= '<img class="club-logo-previa" src="' . e($logoActual) . '" alt="Logo actual" width="96" height="96">'
            . '<label class="casilla"><input type="checkbox" name="quitar_logo" value="1"> Quitar logo</label>';
    }
    $html .= '<input id="campo_logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif"></div>';
    return $html;
}
