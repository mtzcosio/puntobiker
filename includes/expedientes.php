<?php
declare(strict_types=1);

/*
 * Expediente privado de cada integrante (tablas integrante_expedientes,
 * integrante_historial e integrante_documentos).
 *
 * - Lo consulta e imprime quien tiene club.expedientes.ver (Administrador de Club,
 *   Oficial de Ruta); lo edita quien además tiene club.integrantes.gestionar.
 * - SIEMPRE sobre el club de la sesión y con el club activo: el integrante se
 *   busca con integrante_obtener($id, $clubId) y los documentos por id Y club (IDOR).
 * - Teléfono, domicilio, CURP, licencia y notas se guardan cifrados con APP_CLAVE
 *   (cifrado_cifrar). Nunca van a la auditoría: solo los nombres de los campos.
 * - Los documentos se guardan cifrados en storage/expedientes (sin acceso web) y
 *   se entregan solo por app/expediente_documento.php.
 * - El historial es una bitácora: no se edita ni se borra. Altas, bajas,
 *   reactivaciones, cargos y etapas los registra el sistema.
 */

define('EXPEDIENTE_DIR', RAIZ . '/storage/expedientes');

const EXPEDIENTE_ETAPAS = [
    'simpatizante' => 'Simpatizante (hangaround)',
    'prospecto' => 'Prospecto',
    'miembro' => 'Miembro (parche completo)',
    'honorario' => 'Honorario',
    'veterano' => 'Veterano',
];
const EXPEDIENTE_ETAPA_INICIAL = 'miembro';

const EXPEDIENTE_HISTORIAL_TIPOS = [
    'alta' => 'Alta', 'baja' => 'Baja', 'reactivacion' => 'Reactivación', 'cargo' => 'Cargo', 'etapa' => 'Etapa',
    'reconocimiento' => 'Reconocimiento', 'sancion' => 'Sanción', 'nota' => 'Nota',
];
/** Los que captura el club a mano; los demás solo los registra el sistema. */
const EXPEDIENTE_HISTORIAL_MANUALES = ['reconocimiento', 'sancion', 'nota'];

const EXPEDIENTE_DOC_TIPOS = [
    'identificacion' => 'Identificación oficial',
    'licencia' => 'Licencia de conducir',
    'tarjeta_circulacion' => 'Tarjeta de circulación',
    'seguro' => 'Póliza de seguro',
    'responsiva' => 'Carta responsiva',
    'otro' => 'Otro',
];
const EXPEDIENTE_DOC_MIMES = [
    'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
];
const EXPEDIENTE_DOC_MAX_BYTES = 5 * 1024 * 1024;
const EXPEDIENTE_DOCS_MAX = 20;          // por integrante
const EXPEDIENTE_AVISO_DIAS = 30;         // avisar vencimientos con esta anticipación

/** Campos cifrados: clave en el formulario => columna. */
const EXPEDIENTE_CIFRADOS = [
    'telefono' => 'telefono_cifrado', 'domicilio' => 'domicilio_cifrado', 'curp' => 'curp_cifrado',
    'licencia' => 'licencia_cifrado', 'notas' => 'notas_cifrado',
];
/** Campos sin cifrar del expediente. */
const EXPEDIENTE_PLANOS = ['fecha_nacimiento', 'ciudad', 'licencia_vence', 'etapa', 'fecha_ingreso', 'fecha_parche'];

const EXPEDIENTE_CURP_PATRON = '/^[A-Z][AEIOUX][A-Z]{2}\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}[A-Z\d]\d$/D';

// ---------------------------------------------------------------- acceso

/** ¿Puede consultar expedientes? null = sí; si no, el motivo. */
function expediente_puede_ver(?array $club): ?string
{
    return match (true) {
        !Auth::tienePermiso('club.expedientes.ver') => 'Tu rol no permite consultar expedientes.',
        $club === null => 'No perteneces a ningún motoclub.',
        $club['estatus'] !== 'activo' => 'Tu motoclub no está activo: los expedientes no están disponibles.',
        default => null,
    };
}

/** ¿Puede editar expedientes? (consultar + gestionar integrantes) */
function expediente_puede_editar(?array $club): ?string
{
    return expediente_puede_ver($club)
        ?? (Auth::tienePermiso('club.integrantes.gestionar') ? null : 'Tu rol solo permite consultar los expedientes.');
}

// ---------------------------------------------------------------- datos

/**
 * Expediente del integrante con los campos cifrados ya descifrados. Si aún no
 * existe, devuelve los valores vacíos (existe = false).
 *
 * @return array<string,mixed>
 */
function expediente_obtener(int $integranteId): array
{
    $st = db()->prepare('SELECT * FROM integrante_expedientes WHERE integrante_id = ? AND eliminado = 0');
    $st->execute([$integranteId]);
    $fila = $st->fetch() ?: null;
    $exp = ['existe' => $fila !== null, 'error_cifrado' => false];
    foreach (EXPEDIENTE_PLANOS as $c) {
        $exp[$c] = $fila !== null ? (string) ($fila[$c] ?? '') : '';
    }
    if ($exp['etapa'] === '') {
        $exp['etapa'] = EXPEDIENTE_ETAPA_INICIAL;
    }
    foreach (EXPEDIENTE_CIFRADOS as $campo => $columna) {
        $paquete = $fila !== null ? $fila[$columna] : null;
        if ($paquete === null || $paquete === '') {
            $exp[$campo] = '';
            continue;
        }
        $texto = cifrado_descifrar((string) $paquete);
        $exp[$campo] = $texto ?? '';
        $exp['error_cifrado'] = $exp['error_cifrado'] || $texto === null;
    }
    $exp['fecha_modificacion'] = $fila !== null ? (string) ($fila['fecha_modificacion'] ?? $fila['fecha_creacion']) : '';
    return $exp;
}

/**
 * Valida lo capturado. Todo es opcional salvo la etapa.
 *
 * @return array{0:?array<string,string>,1:?string}  [datos, error]
 */
function expediente_validar(array $entrada): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $entrada[$c])) : '';
    $hoy = date('Y-m-d');
    $fecha = static function (string $valor, string $min, string $max): ?string {
        if ($valor === '') {
            return '';
        }
        $f = validar_fecha($valor);
        return $f !== null && $f >= $min && $f <= $max ? $f : null;
    };
    $d = [];
    $d['fecha_nacimiento'] = $fecha($texto('fecha_nacimiento'), date('Y-m-d', strtotime('-110 years')), date('Y-m-d', strtotime('-12 years')));
    $d['ciudad'] = validar_linea($texto('ciudad'), 0, 80);
    $d['telefono'] = $texto('telefono') === '' ? '' : contacto_normalizar_telefono($texto('telefono'));
    $d['domicilio'] = validar_texto($texto('domicilio'), 0, 300);
    $curp = strtoupper(preg_replace('/\s+/', '', $texto('curp')) ?? '');
    $d['curp'] = $curp === '' || preg_match(EXPEDIENTE_CURP_PATRON, $curp) ? $curp : null;
    $licencia = strtoupper($texto('licencia'));
    $d['licencia'] = $licencia === '' || preg_match('/^[A-Z0-9][A-Z0-9 -]{3,29}$/D', $licencia) ? $licencia : null;
    $d['licencia_vence'] = $fecha($texto('licencia_vence'), '2000-01-01', date('Y-m-d', strtotime('+15 years')));
    $d['etapa'] = validar_enum($entrada['etapa'] ?? null, array_keys(EXPEDIENTE_ETAPAS));
    $d['fecha_ingreso'] = $fecha($texto('fecha_ingreso'), '1950-01-01', $hoy);
    $d['fecha_parche'] = $fecha($texto('fecha_parche'), '1950-01-01', $hoy);
    $d['notas'] = validar_texto($texto('notas'), 0, 2000);

    $error = match (true) {
        $d['fecha_nacimiento'] === null => 'La fecha de nacimiento no es válida (de 12 a 110 años de edad).',
        $d['ciudad'] === null => 'La ciudad admite hasta 80 caracteres en una sola línea.',
        $d['telefono'] === null => 'El teléfono debe tener de 10 a 15 dígitos.',
        $d['domicilio'] === null => 'El domicilio admite hasta 300 caracteres.',
        $d['curp'] === null => 'La CURP no tiene el formato correcto (18 caracteres, por ejemplo GODE561231HDFRRN09).',
        $d['licencia'] === null => 'El número de licencia admite de 4 a 30 letras, números, espacios o guiones.',
        $d['licencia_vence'] === null => 'La fecha de vencimiento de la licencia no es válida.',
        $d['etapa'] === null => 'Elige la etapa del integrante en el club.',
        $d['fecha_ingreso'] === null => 'La fecha de ingreso no es válida (no puede ser futura).',
        $d['fecha_parche'] === null => 'La fecha del parche no es válida (no puede ser futura).',
        $d['fecha_ingreso'] !== '' && $d['fecha_parche'] !== '' && $d['fecha_parche'] < $d['fecha_ingreso'] => 'La fecha del parche no puede ser anterior a la de ingreso.',
        $d['notas'] === null => 'Las notas admiten hasta 2000 caracteres.',
        default => null,
    };
    return $error === null ? [$d, null] : [null, $error];
}

/**
 * Crea o actualiza el expediente. Si cambia la etapa, queda en el historial.
 * La auditoría guarda solo QUÉ campos cambiaron, nunca sus valores.
 */
function expediente_guardar(array $club, array $actor, array $integrante, array $datos): ?string
{
    if ((int) $integrante['motoclub_id'] !== (int) $club['id']) {
        return 'El integrante no existe en tu club.';
    }
    if (!cifrado_disponible()) {
        return 'El portal no tiene configurada la clave de cifrado (APP_CLAVE): no se pueden guardar datos personales.';
    }
    $id = (int) $integrante['id'];
    $antes = expediente_obtener($id);
    $cambios = [];
    foreach (array_merge(EXPEDIENTE_PLANOS, array_keys(EXPEDIENTE_CIFRADOS)) as $c) {
        if ((string) $antes[$c] !== (string) $datos[$c]) {
            $cambios[] = $c;
        }
    }
    if ($cambios === [] && $antes['existe']) {
        return null;
    }
    $valores = [];
    foreach (EXPEDIENTE_PLANOS as $c) {
        $valores[$c] = $datos[$c] === '' && $c !== 'ciudad' ? null : $datos[$c];
    }
    foreach (EXPEDIENTE_CIFRADOS as $campo => $columna) {
        $valores[$columna] = $datos[$campo] === '' ? null : cifrado_cifrar($datos[$campo]);
    }
    $columnas = array_keys($valores);
    $sql = 'INSERT INTO integrante_expedientes (integrante_id, ' . implode(', ', $columnas) . ', usuario_creacion) VALUES (?'
        . str_repeat(', ?', count($columnas)) . ', ?) ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(static fn (string $c): string => "{$c} = VALUES({$c})", $columnas))
        . ', eliminado = 0, usuario_modificacion = ?, fecha_modificacion = NOW()';
    db()->prepare($sql)->execute([$id, ...array_values($valores), $actor['id'], $actor['id']]);

    if ($antes['etapa'] !== $datos['etapa']) {
        expediente_historial_registrar($id, (int) $club['id'], 'etapa',
            'Etapa: ' . EXPEDIENTE_ETAPAS[$antes['etapa']] . ' → ' . EXPEDIENTE_ETAPAS[$datos['etapa']], (int) $actor['id']);
    }
    auditoria_registrar('expediente_editado', 'integrantes', $id, null, ['campos' => $cambios]);
    return null;
}

// ---------------------------------------------------------------- historial

/** Registra un suceso (lo usan integrantes.php, motoclubs.php y el expediente). */
function expediente_historial_registrar(int $integranteId, int $motoclubId, string $tipo, string $detalle, ?int $usuarioId, ?string $fecha = null): void
{
    if (!isset(EXPEDIENTE_HISTORIAL_TIPOS[$tipo])) {
        throw new InvalidArgumentException('Tipo de historial no válido: ' . $tipo);
    }
    db()->prepare('INSERT INTO integrante_historial (integrante_id, motoclub_id, tipo, detalle, fecha, usuario_id) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$integranteId, $motoclubId, $tipo, mb_substr($detalle, 0, 300), $fecha ?? date('Y-m-d'), $usuarioId]);
}

/** @return list<array> historial del integrante en ESTE club, lo más reciente primero */
function expediente_historial(int $integranteId, int $motoclubId): array
{
    $st = db()->prepare('SELECT h.*, u.nombre AS usuario_nombre FROM integrante_historial h
        LEFT JOIN usuarios u ON u.id = h.usuario_id
        WHERE h.integrante_id = ? AND h.motoclub_id = ? ORDER BY h.fecha DESC, h.id DESC');
    $st->execute([$integranteId, $motoclubId]);
    return $st->fetchAll();
}

/** Suceso capturado por el club: reconocimiento, sanción o nota. */
function expediente_historial_agregar(array $club, array $actor, array $integrante, array $entrada): ?string
{
    if ((int) $integrante['motoclub_id'] !== (int) $club['id']) {
        return 'El integrante no existe en tu club.';
    }
    $tipo = validar_enum($entrada['tipo'] ?? null, EXPEDIENTE_HISTORIAL_MANUALES);
    $fecha = validar_fecha(is_string($entrada['fecha'] ?? null) ? trim($entrada['fecha']) : '');
    $detalle = validar_linea(is_string($entrada['detalle'] ?? null) ? trim($entrada['detalle']) : '', 3, 300);
    $error = match (true) {
        $tipo === null => 'Elige el tipo: reconocimiento, sanción o nota.',
        $fecha === null || $fecha < '1950-01-01' || $fecha > date('Y-m-d') => 'La fecha no es válida (no puede ser futura).',
        $detalle === null => 'Describe el suceso en una línea (de 3 a 300 caracteres).',
        default => null,
    };
    if ($error !== null) {
        return $error;
    }
    expediente_historial_registrar((int) $integrante['id'], (int) $club['id'], $tipo, $detalle, (int) $actor['id'], $fecha);
    auditoria_registrar('expediente_historial', 'integrantes', (int) $integrante['id'], null, ['tipo' => $tipo, 'fecha' => $fecha]);
    return null;
}

// ---------------------------------------------------------------- documentos

/** @return list<array> documentos vigentes del integrante en ESTE club */
function expediente_documentos(int $integranteId, int $motoclubId): array
{
    $st = db()->prepare('SELECT * FROM integrante_documentos WHERE integrante_id = ? AND motoclub_id = ? AND eliminado = 0 ORDER BY tipo, fecha_creacion DESC');
    $st->execute([$integranteId, $motoclubId]);
    return $st->fetchAll();
}

/** Documento por id Y club (IDOR: un id de otro club se trata como inexistente). */
function expediente_documento_obtener(int $id, int $motoclubId): ?array
{
    $st = db()->prepare('SELECT d.* FROM integrante_documentos d JOIN integrantes i ON i.id = d.integrante_id AND i.eliminado = 0
        WHERE d.id = ? AND d.motoclub_id = ? AND d.eliminado = 0');
    $st->execute([$id, $motoclubId]);
    return $st->fetch() ?: null;
}

function expediente_archivo_ruta(string $archivo): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.cif$/D', $archivo)) {
        return null;
    }
    $ruta = EXPEDIENTE_DIR . '/' . $archivo;
    return is_file($ruta) ? $ruta : null;
}

/** Valida tipo, descripción y vigencia del documento. @return array{0:?array,1:?string} */
function expediente_documento_validar(array $entrada): array
{
    $tipo = validar_enum($entrada['tipo'] ?? null, array_keys(EXPEDIENTE_DOC_TIPOS));
    $descripcion = validar_linea(is_string($entrada['descripcion'] ?? null) ? trim($entrada['descripcion']) : '', 0, 150);
    $venceTexto = is_string($entrada['vence'] ?? null) ? trim($entrada['vence']) : '';
    $vence = $venceTexto === '' ? '' : validar_fecha($venceTexto);
    $error = match (true) {
        $tipo === null => 'Elige el tipo de documento.',
        $descripcion === null => 'La descripción admite hasta 150 caracteres en una sola línea.',
        $vence === null || ($vence !== '' && ($vence < '2000-01-01' || $vence > date('Y-m-d', strtotime('+20 years')))) => 'La fecha de vigencia no es válida.',
        default => null,
    };
    return $error === null ? [['tipo' => $tipo, 'descripcion' => $descripcion, 'vence' => $vence], null] : [null, $error];
}

/** Subida desde el formulario ($_FILES['documento']). */
function expediente_documento_subir(array $club, array $actor, array $integrante, mixed $archivo, array $entrada): ?string
{
    if (!is_array($archivo)) {
        return 'Elige el archivo.';
    }
    $error = archivo_error_subida($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== null) {
        return $error;
    }
    $tmp = (string) ($archivo['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return 'Subida no válida.';
    }
    return expediente_documento_guardar($club, $actor, $integrante, $tmp, (int) ($archivo['size'] ?? 0),
        is_string($archivo['name'] ?? null) ? $archivo['name'] : '', $entrada);
}

/**
 * Valida el archivo (tipo real por contenido; imágenes recodificadas sin metadatos),
 * lo cifra y lo guarda en storage/expedientes. El original sin cifrar no se conserva.
 */
function expediente_documento_guardar(array $club, array $actor, array $integrante, string $rutaOrigen, int $tamano, string $nombreOriginal, array $entrada): ?string
{
    if ((int) $integrante['motoclub_id'] !== (int) $club['id']) {
        return 'El integrante no existe en tu club.';
    }
    [$datos, $error] = expediente_documento_validar($entrada);
    if ($error !== null) {
        return $error;
    }
    if (!cifrado_disponible()) {
        return 'El portal no tiene configurada la clave de cifrado (APP_CLAVE): no se pueden guardar documentos.';
    }
    if (count(expediente_documentos((int) $integrante['id'], (int) $club['id'])) >= EXPEDIENTE_DOCS_MAX) {
        return 'El expediente ya tiene ' . EXPEDIENTE_DOCS_MAX . ' documentos: elimina alguno antes de subir otro.';
    }
    $r = archivo_procesar($rutaOrigen, $tamano, EXPEDIENTE_DOC_MIMES, EXPEDIENTE_DOC_MAX_BYTES, [
        'nombre_original' => $nombreOriginal, 'directorio' => EXPEDIENTE_DIR, 'max_entrada' => 8000, 'lado_maximo' => 2400,
    ]);
    if (!$r['ok']) {
        return $r['error'] === 'Tipo de archivo no permitido.' ? 'Tipo de archivo no permitido: sube un PDF o una imagen JPG, PNG o WEBP.' : $r['error'];
    }
    $plano = EXPEDIENTE_DIR . '/' . $r['nombre'];
    $contenido = (string) file_get_contents($plano);
    @unlink($plano);
    $archivo = bin2hex(random_bytes(16)) . '.cif';
    $destino = EXPEDIENTE_DIR . '/' . $archivo;
    if (file_put_contents($destino, cifrado_cifrar($contenido), LOCK_EX) === false) {
        return 'No se pudo guardar el documento.';
    }
    @chmod($destino, 0600);

    $nombre = repositorio_nombre_original_limpio($nombreOriginal !== '' ? $nombreOriginal : 'documento');
    if (strtolower((string) pathinfo($nombre, PATHINFO_EXTENSION)) !== $r['extension']) {
        $nombre = mb_substr($nombre, 0, 190) . '.' . $r['extension'];
    }
    try {
        db()->prepare('INSERT INTO integrante_documentos (integrante_id, motoclub_id, tipo, descripcion, vence, archivo, nombre_original, mime, tamano, usuario_creacion)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$integrante['id'], $club['id'], $datos['tipo'], $datos['descripcion'], $datos['vence'] === '' ? null : $datos['vence'],
                $archivo, mb_substr($nombre, 0, 200), $r['mime'], strlen($contenido), $actor['id']]);
    } catch (Throwable $e) {
        @unlink($destino);
        throw $e;
    }
    auditoria_registrar('expediente_documento_subido', 'integrantes', (int) $integrante['id'], null,
        ['documento_id' => (int) db()->lastInsertId(), 'tipo' => $datos['tipo']]);
    return null;
}

/** Borrado lógico del registro y borrado físico del archivo cifrado. */
function expediente_documento_eliminar(array $club, array $actor, int $id): ?string
{
    $doc = expediente_documento_obtener($id, (int) $club['id']);
    if ($doc === null) {
        return 'El documento no existe en tu club.';
    }
    db()->prepare('UPDATE integrante_documentos SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ?')
        ->execute([$actor['id'], $id, $club['id']]);
    $ruta = expediente_archivo_ruta((string) $doc['archivo']);
    if ($ruta !== null) {
        @unlink($ruta);
    }
    auditoria_registrar('expediente_documento_eliminado', 'integrantes', (int) $doc['integrante_id'], null, ['documento_id' => $id, 'tipo' => $doc['tipo']]);
    return null;
}

/** Contenido descifrado del documento, o null si el archivo falta o no se puede descifrar. */
function expediente_documento_contenido(array $doc): ?string
{
    $ruta = expediente_archivo_ruta((string) $doc['archivo']);
    if ($ruta === null) {
        return null;
    }
    return cifrado_descifrar((string) file_get_contents($ruta));
}

// ---------------------------------------------------------------- presentación

/** Años cumplidos a la fecha, o null. */
function expediente_anios(string $fecha): ?int
{
    if ($fecha === '' || validar_fecha($fecha) === null) {
        return null;
    }
    return (new DateTimeImmutable($fecha))->diff(new DateTimeImmutable('today'))->y;
}

/** «3 años», «8 meses», «menos de un mes». */
function expediente_antiguedad(string $fecha): string
{
    if ($fecha === '' || validar_fecha($fecha) === null) {
        return '';
    }
    $d = (new DateTimeImmutable($fecha))->diff(new DateTimeImmutable('today'));
    return match (true) {
        $d->y > 0 => $d->y . ($d->y === 1 ? ' año' : ' años'),
        $d->m > 0 => $d->m . ($d->m === 1 ? ' mes' : ' meses'),
        default => 'menos de un mes',
    };
}

/** dd/mm/aaaa o '—'. */
function expediente_fecha(?string $fecha): string
{
    return $fecha !== null && $fecha !== '' && validar_fecha(substr($fecha, 0, 10)) !== null ? date('d/m/Y', strtotime(substr($fecha, 0, 10))) : '—';
}

/**
 * Avisos de vencimiento (licencia del expediente y documentos con vigencia).
 *
 * @return list<array{0:string,1:string}>  [tipo de aviso (error|aviso), texto]
 */
function expediente_avisos(array $exp, array $documentos): array
{
    $hoy = date('Y-m-d');
    $pronto = date('Y-m-d', strtotime('+' . EXPEDIENTE_AVISO_DIAS . ' days'));
    $avisos = [];
    $revisar = static function (string $vence, string $que) use ($hoy, $pronto, &$avisos): void {
        if ($vence === '') {
            return;
        }
        if ($vence < $hoy) {
            $avisos[] = ['error', $que . ' venció el ' . expediente_fecha($vence) . '.'];
        } elseif ($vence <= $pronto) {
            $avisos[] = ['aviso', $que . ' vence el ' . expediente_fecha($vence) . '.'];
        }
    };
    $revisar((string) $exp['licencia_vence'], 'La licencia de conducir');
    foreach ($documentos as $d) {
        $revisar((string) ($d['vence'] ?? ''), 'El documento «' . (EXPEDIENTE_DOC_TIPOS[$d['tipo']] ?? $d['tipo'])
            . ($d['descripcion'] !== '' ? ': ' . $d['descripcion'] : '') . '»');
    }
    return $avisos;
}

/**
 * Para la lista de integrantes: etapa y número de vencimientos por integrante del club.
 *
 * @return array<int,array{etapa:string,vencidos:int}>
 */
function expediente_resumen_club(int $motoclubId): array
{
    $hoy = date('Y-m-d');
    $st = db()->prepare("SELECT i.id, COALESCE(e.etapa, ?) AS etapa,
            (e.licencia_vence IS NOT NULL AND e.licencia_vence < ?)
            + (SELECT COUNT(*) FROM integrante_documentos d WHERE d.integrante_id = i.id AND d.motoclub_id = i.motoclub_id AND d.eliminado = 0 AND d.vence IS NOT NULL AND d.vence < ?)
            + (SELECT COALESCE(SUM((m.seguro_vence IS NOT NULL AND m.seguro_vence < ?) + (m.tarjeta_vence IS NOT NULL AND m.tarjeta_vence < ?)), 0)
               FROM integrante_motos m WHERE m.integrante_id = i.id AND m.motoclub_id = i.motoclub_id AND m.eliminado = 0) AS vencidos
        FROM integrantes i LEFT JOIN integrante_expedientes e ON e.integrante_id = i.id AND e.eliminado = 0
        WHERE i.motoclub_id = ? AND i.eliminado = 0");
    $st->execute([EXPEDIENTE_ETAPA_INICIAL, $hoy, $hoy, $hoy, $hoy, $motoclubId]);
    $resumen = [];
    foreach ($st->fetchAll() as $f) {
        $resumen[(int) $f['id']] = ['etapa' => (string) $f['etapa'], 'vencidos' => (int) $f['vencidos']];
    }
    return $resumen;
}
