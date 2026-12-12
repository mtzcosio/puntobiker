<?php
declare(strict_types=1);

/*
 * «Mi expediente»: cada integrante actualiza sus datos básicos y su ficha médica y
 * de emergencia, y obtiene un QR para el casco o la pulsera (tabla integrante_emergencias).
 *
 * - La captura el propio integrante (perfil.propio.editar, con el club activo). Si el
 *   integrante no tiene cuenta, la captura el Administrador de Club (expediente_puede_editar).
 * - Todo lo médico y los contactos se guardan cifrados con APP_CLAVE; la auditoría
 *   solo registra qué campos cambiaron.
 * - El QR lleva a /e/CODIGO (emergencia.php): una liga pública con un código aleatorio
 *   de 12 caracteres. Solo funciona si el integrante la activó (consentimiento), sigue
 *   activo en un club activo, y muestra solo las secciones que eligió. Regenerar el
 *   código invalida los QR impresos.
 * - Quien consulta expedientes ve la ficha médica dentro del expediente.
 */

const EMERGENCIA_SANGRE = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];
const EMERGENCIA_DONADOR = ['' => 'No indicado', 'si' => 'Sí', 'no' => 'No'];
const EMERGENCIA_CONTACTOS_MAX = 3;

/** Campos cifrados de la ficha: clave => columna. */
const EMERGENCIA_CIFRADOS = [
    'sangre' => 'sangre_cifrado', 'alergias' => 'alergias_cifrado', 'padecimientos' => 'padecimientos_cifrado',
    'medicamentos' => 'medicamentos_cifrado', 'indicaciones' => 'indicaciones_cifrado', 'seguro' => 'seguro_cifrado',
    'contactos' => 'contactos_cifrado',
];
/** Textos libres de la ficha y su largo máximo. */
const EMERGENCIA_TEXTOS = ['alergias' => 500, 'padecimientos' => 500, 'medicamentos' => 500, 'indicaciones' => 500, 'seguro' => 300];

/** Secciones que el integrante decide mostrar en el QR (columna => descripción). */
const EMERGENCIA_SECCIONES = [
    'qr_medica' => 'Datos médicos: tipo de sangre, alergias, padecimientos, medicamentos, indicaciones y si es donador',
    'qr_contactos' => 'Contactos de emergencia (nombre, parentesco y teléfono)',
    'qr_seguro' => 'Seguro de gastos médicos',
];

/** Datos básicos del expediente que el integrante puede actualizar por su cuenta. */
const EMERGENCIA_BASICOS = ['fecha_nacimiento', 'ciudad', 'telefono', 'domicilio', 'curp', 'licencia', 'licencia_vence'];

const EMERGENCIA_CODIGO_ALFABETO = 'abcdefghjkmnpqrstuvwxyz23456789';   // sin 0/o, 1/l/i
const EMERGENCIA_CODIGO_LARGO = 12;
const EMERGENCIA_CODIGO_PATRON = '/^[a-hjkmnp-z2-9]{12}$/D';

// ---------------------------------------------------------------- acceso

/** Integrante activo del usuario en su club, o null. */
function emergencia_integrante_de_usuario(int $usuarioId, int $motoclubId): ?array
{
    $st = db()->prepare(INTEGRANTE_SELECT . " WHERE i.usuario_id = ? AND i.motoclub_id = ? AND i.eliminado = 0 AND i.estatus = 'activo' LIMIT 1");
    $st->execute([$usuarioId, $motoclubId]);
    return $st->fetch() ?: null;
}

/**
 * ¿De quién es la ficha que se va a ver o editar?
 * $id = 0 → la del propio usuario; $id > 0 → la de un integrante SIN cuenta de su
 * club (solo quien edita expedientes). Las personas con cuenta capturan la suya.
 *
 * @return array{0:?array,1:?string}  [integrante, motivo si no se puede]
 */
function emergencia_objetivo(array $actor, ?array $club, int $id = 0): array
{
    if ($club === null) {
        return [null, 'No perteneces a ningún motoclub.'];
    }
    if ($club['estatus'] !== 'activo') {
        return [null, 'Tu motoclub no está activo.'];
    }
    if ($id <= 0) {
        if (!Auth::tienePermiso('perfil.propio.editar')) {
            return [null, 'Tu rol no permite actualizar tu expediente.'];
        }
        $propio = emergencia_integrante_de_usuario((int) $actor['id'], (int) $club['id']);
        return $propio !== null ? [$propio, null] : [null, 'No apareces como integrante activo de tu club.'];
    }
    $integrante = integrante_obtener($id, (int) $club['id']);
    if ($integrante === null) {
        return [null, 'El integrante no existe en tu club.'];
    }
    if ((int) ($integrante['usuario_id'] ?? 0) === (int) $actor['id']) {
        return emergencia_objetivo($actor, $club);
    }
    return match (true) {
        expediente_puede_editar($club) !== null => [null, 'Tu rol no permite editar la ficha de otro integrante.'],
        $integrante['usuario_id'] !== null => [null, 'Este integrante tiene cuenta: captura sus propios datos desde su cuenta («Mi expediente» y «Mis motos»).'],
        $integrante['estatus'] !== 'activo' => [null, 'El integrante está dado de baja.'],
        default => [$integrante, null],
    };
}

// ---------------------------------------------------------------- datos

/**
 * Ficha con los campos ya descifrados (valores vacíos si aún no existe).
 *
 * @return array<string,mixed>
 */
function emergencia_obtener(int $integranteId): array
{
    $st = db()->prepare('SELECT * FROM integrante_emergencias WHERE integrante_id = ? AND eliminado = 0');
    $st->execute([$integranteId]);
    return emergencia_desde_fila($st->fetch() ?: null);
}

/** @return array<string,mixed> */
function emergencia_desde_fila(?array $fila): array
{
    $f = ['existe' => $fila !== null, 'error_cifrado' => false, 'id' => $fila !== null ? (int) $fila['id'] : 0];
    foreach (EMERGENCIA_CIFRADOS as $campo => $columna) {
        $paquete = $fila[$columna] ?? null;
        $texto = $paquete === null || $paquete === '' ? '' : cifrado_descifrar((string) $paquete);
        $f['error_cifrado'] = $f['error_cifrado'] || $texto === null;
        $f[$campo] = $texto ?? '';
    }
    $contactos = $f['contactos'] !== '' ? json_decode($f['contactos'], true) : [];
    $f['contactos'] = is_array($contactos) ? array_values(array_filter($contactos, 'is_array')) : [];
    $f['donador'] = (string) ($fila['donador'] ?? '');
    $f['qr_codigo'] = (string) ($fila['qr_codigo'] ?? '');
    $f['qr_activo'] = (int) ($fila['qr_activo'] ?? 0) === 1;
    foreach (array_keys(EMERGENCIA_SECCIONES) as $s) {
        $f[$s] = $fila !== null ? (int) $fila[$s] === 1 : $s !== 'qr_seguro';
    }
    foreach (['qr_autorizado_en', 'qr_ultima_consulta', 'fecha_creacion', 'fecha_modificacion'] as $c) {
        $f[$c] = (string) ($fila[$c] ?? '');
    }
    $f['qr_consultas'] = (int) ($fila['qr_consultas'] ?? 0);
    return $f;
}

/** ¿Tiene algo que valga la pena mostrar en el QR? */
function emergencia_tiene_datos(array $f): bool
{
    foreach (['sangre', 'alergias', 'padecimientos', 'medicamentos', 'indicaciones', 'seguro'] as $c) {
        if ($f[$c] !== '') {
            return true;
        }
    }
    return $f['contactos'] !== [];
}

/**
 * Valida la ficha. Los contactos llegan como arreglos paralelos
 * contacto_nombre[], contacto_parentesco[], contacto_telefono[].
 *
 * @return array{0:?array,1:?string}  [datos, error]
 */
function emergencia_validar(array $entrada): array
{
    $texto = static fn (mixed $v): string => is_string($v) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $v)) : '';
    $d = [];
    $sangre = $texto($entrada['sangre'] ?? '');
    $d['sangre'] = $sangre === '' || in_array($sangre, EMERGENCIA_SANGRE, true) ? $sangre : null;
    if ($d['sangre'] === null) {
        return [null, 'Elige un tipo de sangre de la lista.'];
    }
    $d['donador'] = validar_enum($entrada['donador'] ?? '', array_keys(EMERGENCIA_DONADOR));
    if ($d['donador'] === null) {
        return [null, 'Indica si eres donador de órganos.'];
    }
    foreach (EMERGENCIA_TEXTOS as $campo => $max) {
        $d[$campo] = validar_texto($texto($entrada[$campo] ?? ''), 0, $max);
        if ($d[$campo] === null) {
            return [null, 'El campo «' . emergencia_etiqueta($campo) . '» admite hasta ' . $max . ' caracteres.'];
        }
    }

    $nombres = is_array($entrada['contacto_nombre'] ?? null) ? array_values($entrada['contacto_nombre']) : [];
    $parentescos = is_array($entrada['contacto_parentesco'] ?? null) ? array_values($entrada['contacto_parentesco']) : [];
    $telefonos = is_array($entrada['contacto_telefono'] ?? null) ? array_values($entrada['contacto_telefono']) : [];
    if (max(count($nombres), count($parentescos), count($telefonos)) > EMERGENCIA_CONTACTOS_MAX) {
        return [null, 'Puedes registrar hasta ' . EMERGENCIA_CONTACTOS_MAX . ' contactos de emergencia.'];
    }
    $d['contactos'] = [];
    for ($i = 0; $i < EMERGENCIA_CONTACTOS_MAX; $i++) {
        $nombre = $texto($nombres[$i] ?? '');
        $parentesco = $texto($parentescos[$i] ?? '');
        $telefono = $texto($telefonos[$i] ?? '');
        if ($nombre === '' && $parentesco === '' && $telefono === '') {
            continue;
        }
        $n = $i + 1;
        $nombreOk = validar_linea($nombre, 2, 80);
        $parentescoOk = validar_linea($parentesco, 0, 40);
        $telefonoOk = $telefono !== '' ? contacto_normalizar_telefono($telefono) : null;
        if ($nombreOk === null) {
            return [null, "Contacto {$n}: escribe su nombre (de 2 a 80 caracteres)."];
        }
        if ($parentescoOk === null) {
            return [null, "Contacto {$n}: el parentesco admite hasta 40 caracteres."];
        }
        if ($telefonoOk === null) {
            return [null, "Contacto {$n}: el teléfono debe tener de 10 a 15 dígitos."];
        }
        $d['contactos'][] = ['nombre' => $nombreOk, 'parentesco' => $parentescoOk, 'telefono' => $telefonoOk];
    }
    return [$d, null];
}

function emergencia_etiqueta(string $campo): string
{
    return [
        'sangre' => 'Tipo de sangre', 'alergias' => 'Alergias', 'padecimientos' => 'Padecimientos',
        'medicamentos' => 'Medicamentos', 'indicaciones' => 'Indicaciones para quien te atienda',
        'seguro' => 'Seguro médico', 'contactos' => 'Contactos de emergencia', 'donador' => 'Donador de órganos',
    ][$campo] ?? $campo;
}

/** Crea o actualiza la ficha. La auditoría guarda solo los nombres de los campos cambiados. */
function emergencia_guardar(array $actor, array $integrante, array $datos): ?string
{
    if (!cifrado_disponible()) {
        return 'El portal no tiene configurada la clave de cifrado (APP_CLAVE): no se pueden guardar datos médicos.';
    }
    $id = (int) $integrante['id'];
    $antes = emergencia_obtener($id);
    $cambios = [];
    foreach (array_merge(array_keys(EMERGENCIA_CIFRADOS), ['donador']) as $c) {
        if ($antes[$c] !== $datos[$c]) {
            $cambios[] = $c;
        }
    }
    if ($cambios === [] && $antes['existe']) {
        return null;
    }
    $valores = ['donador' => $datos['donador']];
    foreach (EMERGENCIA_CIFRADOS as $campo => $columna) {
        $valor = $campo === 'contactos'
            ? ($datos['contactos'] === [] ? '' : (string) json_encode($datos['contactos'], JSON_UNESCAPED_UNICODE))
            : (string) $datos[$campo];
        $valores[$columna] = $valor === '' ? null : cifrado_cifrar($valor);
    }
    $columnas = array_keys($valores);
    $sql = 'INSERT INTO integrante_emergencias (integrante_id, ' . implode(', ', $columnas) . ', usuario_creacion) VALUES (?'
        . str_repeat(', ?', count($columnas)) . ', ?) ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(static fn (string $c): string => "{$c} = VALUES({$c})", $columnas))
        . ', eliminado = 0, usuario_modificacion = ?, fecha_modificacion = NOW()';
    db()->prepare($sql)->execute([$id, ...array_values($valores), $actor['id'], $actor['id']]);
    auditoria_registrar('emergencia_editada', 'integrantes', $id, null, ['campos' => $cambios]);
    return null;
}

/**
 * Datos básicos del expediente capturados por el propio integrante (no toca la
 * etapa, las fechas del club ni las notas internas).
 */
function emergencia_guardar_basicos(array $club, array $actor, array $integrante, array $entrada): ?string
{
    $actual = expediente_obtener((int) $integrante['id']);
    $base = [];
    foreach (array_merge(EXPEDIENTE_PLANOS, array_keys(EXPEDIENTE_CIFRADOS)) as $c) {
        $base[$c] = (string) $actual[$c];
    }
    foreach (EMERGENCIA_BASICOS as $c) {
        $base[$c] = is_string($entrada[$c] ?? null) ? $entrada[$c] : '';
    }
    [$datos, $error] = expediente_validar($base);
    return $error ?? expediente_guardar($club, $actor, $integrante, $datos);
}

// ---------------------------------------------------------------- QR

function emergencia_codigo_nuevo(): string
{
    $alfabeto = EMERGENCIA_CODIGO_ALFABETO;
    $codigo = '';
    for ($i = 0; $i < EMERGENCIA_CODIGO_LARGO; $i++) {
        $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }
    return $codigo;
}

/** Liga absoluta del QR (sale de APP_URL). */
function emergencia_url(string $codigo): string
{
    return preg_match(EMERGENCIA_CODIGO_PATRON, $codigo) ? url_absoluta('e/' . $codigo) : '';
}

/** Secciones elegidas en el formulario. @return array<string,int> */
function emergencia_secciones_de(array $entrada): array
{
    $marcadas = is_array($entrada['secciones'] ?? null) ? $entrada['secciones'] : [];
    $r = [];
    foreach (array_keys(EMERGENCIA_SECCIONES) as $s) {
        $r[$s] = in_array($s, $marcadas, true) ? 1 : 0;
    }
    return $r;
}

/**
 * Activa la liga del QR con las secciones elegidas. Exige la autorización expresa
 * (casilla) y que la ficha tenga algo que mostrar. Conserva el código si ya existía.
 */
function emergencia_qr_activar(array $actor, array $integrante, array $entrada): ?string
{
    $id = (int) $integrante['id'];
    $ficha = emergencia_obtener($id);
    $secciones = emergencia_secciones_de($entrada);
    $error = match (true) {
        ($entrada['autorizo'] ?? '') !== '1' => 'Para activar el QR marca la casilla de autorización.',
        !$ficha['existe'] || !emergencia_tiene_datos($ficha) => 'Primero captura y guarda tu ficha de emergencia.',
        array_sum($secciones) === 0 => 'Elige al menos una sección para mostrar en el QR.',
        default => null,
    };
    if ($error !== null) {
        return $error;
    }
    $codigo = $ficha['qr_codigo'] !== '' ? $ficha['qr_codigo'] : emergencia_codigo_unico();
    db()->prepare('UPDATE integrante_emergencias SET qr_codigo = ?, qr_activo = 1, qr_medica = ?, qr_contactos = ?, qr_seguro = ?,
            qr_autorizado_en = NOW(), qr_autorizado_por = ?, usuario_modificacion = ?, fecha_modificacion = NOW()
        WHERE integrante_id = ? AND eliminado = 0')
        ->execute([$codigo, $secciones['qr_medica'], $secciones['qr_contactos'], $secciones['qr_seguro'], $actor['id'], $actor['id'], $id]);
    auditoria_registrar('emergencia_qr_activado', 'integrantes', $id, null, ['secciones' => array_keys(array_filter($secciones))]);
    return null;
}

/** Cambia las secciones visibles de un QR activo. */
function emergencia_qr_opciones(array $actor, array $integrante, array $entrada): ?string
{
    $id = (int) $integrante['id'];
    $secciones = emergencia_secciones_de($entrada);
    if (array_sum($secciones) === 0) {
        return 'Elige al menos una sección. Si no quieres mostrar nada, desactiva el QR.';
    }
    if (!emergencia_obtener($id)['qr_activo']) {
        return 'El QR no está activo.';
    }
    db()->prepare('UPDATE integrante_emergencias SET qr_medica = ?, qr_contactos = ?, qr_seguro = ?, usuario_modificacion = ?, fecha_modificacion = NOW()
        WHERE integrante_id = ? AND eliminado = 0')
        ->execute([$secciones['qr_medica'], $secciones['qr_contactos'], $secciones['qr_seguro'], $actor['id'], $id]);
    auditoria_registrar('emergencia_qr_opciones', 'integrantes', $id, null, ['secciones' => array_keys(array_filter($secciones))]);
    return null;
}

/** Desactiva la liga (el código se conserva: al reactivarla los QR impresos vuelven a servir). */
function emergencia_qr_desactivar(array $actor, array $integrante): ?string
{
    $id = (int) $integrante['id'];
    db()->prepare('UPDATE integrante_emergencias SET qr_activo = 0, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE integrante_id = ? AND eliminado = 0')
        ->execute([$actor['id'], $id]);
    auditoria_registrar('emergencia_qr_desactivado', 'integrantes', $id, null, null);
    return null;
}

/** Código nuevo: los QR impresos con el anterior dejan de funcionar. */
function emergencia_qr_regenerar(array $actor, array $integrante): ?string
{
    $id = (int) $integrante['id'];
    if (emergencia_obtener($id)['qr_codigo'] === '') {
        return 'El QR aún no se ha activado.';
    }
    db()->prepare('UPDATE integrante_emergencias SET qr_codigo = ?, qr_consultas = 0, qr_ultima_consulta = NULL, usuario_modificacion = ?, fecha_modificacion = NOW()
        WHERE integrante_id = ? AND eliminado = 0')
        ->execute([emergencia_codigo_unico(), $actor['id'], $id]);
    auditoria_registrar('emergencia_qr_regenerado', 'integrantes', $id, null, null);
    return null;
}

function emergencia_codigo_unico(): string
{
    $st = db()->prepare('SELECT COUNT(*) FROM integrante_emergencias WHERE qr_codigo = ?');
    do {
        $codigo = emergencia_codigo_nuevo();
        $st->execute([$codigo]);
    } while ((int) $st->fetchColumn() > 0);
    return $codigo;
}

/**
 * Ficha pública del QR: solo si el código existe, está activo y el integrante sigue
 * activo en un club activo. Devuelve la ficha descifrada con nombre, apodo y club.
 */
function emergencia_por_codigo(string $codigo): ?array
{
    if (!preg_match(EMERGENCIA_CODIGO_PATRON, $codigo)) {
        return null;
    }
    $st = db()->prepare("SELECT e.*, i.nombre, i.apodo, m.nombre AS club_nombre, m.slug AS club_slug
        FROM integrante_emergencias e
        JOIN integrantes i ON i.id = e.integrante_id AND i.eliminado = 0 AND i.estatus = 'activo'
        JOIN motoclubs m ON m.id = i.motoclub_id AND m.eliminado = 0 AND m.estatus = 'activo'
        WHERE e.qr_codigo = ? AND e.qr_activo = 1 AND e.eliminado = 0");
    $st->execute([$codigo]);
    $fila = $st->fetch() ?: null;
    if ($fila === null || !hash_equals((string) $fila['qr_codigo'], $codigo)) {
        return null;
    }
    $ficha = emergencia_desde_fila($fila);
    $ficha['integrante_id'] = (int) $fila['integrante_id'];
    $ficha['nombre'] = (string) $fila['nombre'];
    $ficha['apodo'] = (string) $fila['apodo'];
    $ficha['club_nombre'] = (string) $fila['club_nombre'];
    $ficha['club_slug'] = (string) $fila['club_slug'];
    return $ficha;
}

function emergencia_registrar_consulta(int $fichaId): void
{
    db()->prepare('UPDATE integrante_emergencias SET qr_consultas = qr_consultas + 1, qr_ultima_consulta = NOW() WHERE id = ?')->execute([$fichaId]);
}

/** Lienzo del QR y botón de descarga (lo dibuja app.js; requiere QR_CDN en pagina_fin()). */
function emergencia_qr_html(string $codigo, string $nombre, int $lado = 220): string
{
    $url = emergencia_url($codigo);
    if ($url === '') {
        return '';
    }
    return '<div class="club-qr">'
        . '<div class="qr"><canvas id="qr_emergencia" data-qr="' . e($url) . '" width="' . $lado . '" height="' . $lado . '" role="img" aria-label="Código QR de la ficha de emergencia de ' . e($nombre) . '"></canvas></div>'
        . '<div class="club-qr-acciones">'
        . '<a class="boton boton-secundario" href="#" data-qr-descargar="qr_emergencia" download="QR_emergencia.png">' . icono('descargar') . ' Descargar QR</a>'
        . '</div></div>';
}
