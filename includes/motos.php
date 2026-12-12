<?php
declare(strict_types=1);

/*
 * Motocicletas de cada integrante (tabla integrante_motos).
 *
 * - Las captura el propio integrante en app/mis_motos.php (perfil.propio.editar); las de
 *   un integrante SIN cuenta, el Administrador de Club (mismo alcance que la ficha de
 *   emergencia: emergencia_objetivo()). Quien consulta expedientes las ve en el expediente.
 * - Nada es público. Número de serie, de motor y póliza van cifrados; la foto se guarda
 *   cifrada en storage/expedientes y se entrega solo por app/moto_foto.php.
 * - Siempre se buscan por id Y integrante (o id Y club): IDOR.
 */

const MOTO_MAX = 10;   // por integrante
const MOTO_TIPOS = [
    'custom' => 'Custom / crucero',
    'touring' => 'Touring / turismo',
    'deportiva' => 'Deportiva',
    'doble_proposito' => 'Doble propósito / adventure',
    'naked' => 'Naked / urbana',
    'cafe_racer' => 'Café racer / clásica',
    'scooter' => 'Scooter / motoneta',
    'trimoto' => 'Trimoto / sidecar',
    'otra' => 'Otra',
];
/** Sugerencias para el campo marca (texto libre). */
const MOTO_MARCAS = [
    'Harley-Davidson', 'Honda', 'Yamaha', 'Kawasaki', 'Suzuki', 'BMW', 'Ducati', 'KTM', 'Triumph', 'Indian',
    'Royal Enfield', 'Italika', 'Vento', 'Bajaj', 'TVS', 'Benelli', 'CFMoto', 'Hero', 'Moto Guzzi', 'Aprilia',
    'MV Agusta', 'Can-Am', 'Victory', 'Kymco', 'Dinamo', 'Carabela', 'Husqvarna', 'Keeway', 'Zontes', 'Voge',
];
const MOTO_CIFRADOS = ['serie' => 'serie_cifrado', 'motor' => 'motor_cifrado', 'poliza' => 'poliza_cifrado'];
const MOTO_FOTO_MAX_BYTES = 8 * 1024 * 1024;
const MOTO_FOTO_LADO = 1600;

// ---------------------------------------------------------------- datos

/** @return list<array> motos del integrante (la principal primero), con los cifrados ya descifrados */
function moto_listar(int $integranteId): array
{
    $st = db()->prepare('SELECT * FROM integrante_motos WHERE integrante_id = ? AND eliminado = 0 ORDER BY principal DESC, fecha_creacion');
    $st->execute([$integranteId]);
    return array_map('moto_descifrar', $st->fetchAll());
}

/** Moto por id Y integrante (IDOR). */
function moto_obtener(int $id, int $integranteId): ?array
{
    $st = db()->prepare('SELECT * FROM integrante_motos WHERE id = ? AND integrante_id = ? AND eliminado = 0');
    $st->execute([$id, $integranteId]);
    $fila = $st->fetch();
    return $fila ? moto_descifrar($fila) : null;
}

/** Moto por id Y club, con su integrante activo o no (para la foto desde el expediente). */
function moto_obtener_de_club(int $id, int $motoclubId): ?array
{
    $st = db()->prepare('SELECT m.* FROM integrante_motos m JOIN integrantes i ON i.id = m.integrante_id AND i.eliminado = 0
        WHERE m.id = ? AND m.motoclub_id = ? AND m.eliminado = 0');
    $st->execute([$id, $motoclubId]);
    $fila = $st->fetch();
    return $fila ? moto_descifrar($fila) : null;
}

function moto_descifrar(array $fila): array
{
    $fila['error_cifrado'] = false;
    foreach (MOTO_CIFRADOS as $campo => $columna) {
        $paquete = $fila[$columna] ?? null;
        $texto = $paquete === null || $paquete === '' ? '' : cifrado_descifrar((string) $paquete);
        $fila['error_cifrado'] = $fila['error_cifrado'] || $texto === null;
        $fila[$campo] = $texto ?? '';
    }
    return $fila;
}

/** «Harley-Davidson Fat Boy 2019». */
function moto_nombre(array $m): string
{
    return trim($m['marca'] . ' ' . $m['modelo'] . ($m['anio'] ? ' ' . $m['anio'] : ''));
}

/**
 * Valida lo capturado.
 *
 * @return array{0:?array,1:?string}  [datos, error]
 */
function moto_validar(array $entrada): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $entrada[$c])) : '';
    $entero = static function (string $c, int $min, int $max) use ($texto): int|false|null {
        $v = str_replace([',', ' ', '.'], '', $texto($c));
        return $v === '' ? null : (validar_entero($v, $min, $max) ?? false);
    };
    $fecha = static function (string $c) use ($texto): string|false {
        $v = $texto($c);
        if ($v === '') {
            return '';
        }
        $f = validar_fecha($v);
        return $f !== null && $f >= '2000-01-01' && $f <= date('Y-m-d', strtotime('+10 years')) ? $f : false;
    };
    $d = [
        'marca' => validar_linea($texto('marca'), 2, 40),
        'modelo' => validar_linea($texto('modelo'), 1, 60),
        'anio' => $entero('anio', 1900, (int) date('Y') + 1),
        'cilindrada' => $entero('cilindrada', 49, 3000),
        'tipo' => validar_enum($entrada['tipo'] ?? 'otra', array_keys(MOTO_TIPOS)),
        'color' => validar_linea($texto('color'), 0, 40),
        'apodo' => validar_linea($texto('apodo'), 0, 40),
        'placa' => strtoupper(preg_replace('/\s+/', '', $texto('placa')) ?? ''),
        'placa_estado' => validar_linea($texto('placa_estado'), 0, 40),
        'serie' => strtoupper(preg_replace('/[\s-]+/', '', $texto('serie')) ?? ''),
        'motor' => strtoupper(preg_replace('/\s+/', '', $texto('motor')) ?? ''),
        'kilometraje' => $entero('kilometraje', 0, 2000000),
        'seguro_aseguradora' => validar_linea($texto('seguro_aseguradora'), 0, 60),
        'poliza' => validar_linea($texto('poliza'), 0, 40),
        'seguro_vence' => $fecha('seguro_vence'),
        'tarjeta_vence' => $fecha('tarjeta_vence'),
        'notas' => validar_texto($texto('notas'), 0, 1000),
        'principal' => ($entrada['principal'] ?? '') === '1',
    ];
    $error = match (true) {
        $d['marca'] === null => 'Escribe la marca (de 2 a 40 caracteres).',
        $d['modelo'] === null => 'Escribe el modelo (hasta 60 caracteres).',
        $d['anio'] === false => 'El año debe estar entre 1900 y ' . ((int) date('Y') + 1) . '.',
        $d['cilindrada'] === false => 'La cilindrada debe estar entre 49 y 3000 cc.',
        $d['tipo'] === null => 'Elige el tipo de moto.',
        $d['color'] === null || $d['apodo'] === null => 'El color y el apodo admiten hasta 40 caracteres en una línea.',
        $d['placa'] !== '' && !preg_match('/^[A-Z0-9-]{3,12}$/D', $d['placa']) => 'La placa admite de 3 a 12 letras, números o guiones.',
        $d['placa_estado'] === null => 'La entidad de la placa admite hasta 40 caracteres.',
        $d['serie'] !== '' && !preg_match('/^[A-Z0-9]{5,20}$/D', $d['serie']) => 'El número de serie (NIV) admite de 5 a 20 letras y números (normalmente 17).',
        $d['motor'] !== '' && !preg_match('/^[A-Z0-9-]{3,25}$/D', $d['motor']) => 'El número de motor admite de 3 a 25 letras, números o guiones.',
        $d['kilometraje'] === false => 'El kilometraje no es válido.',
        $d['seguro_aseguradora'] === null || $d['poliza'] === null => 'La aseguradora (60) y la póliza (40) admiten texto en una línea.',
        $d['seguro_vence'] === false => 'La vigencia del seguro no es válida.',
        $d['tarjeta_vence'] === false => 'La vigencia de la tarjeta de circulación no es válida.',
        $d['notas'] === null => 'Las notas admiten hasta 1000 caracteres.',
        default => null,
    };
    return $error === null ? [$d, null] : [null, $error];
}

/**
 * Crea ($id = 0) o actualiza una moto del integrante. La primera queda como principal.
 * $foto: arreglo de $_FILES (opcional); $quitarFoto borra la actual.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function moto_guardar(array $actor, array $integrante, int $id, array $datos, mixed $foto = null, bool $quitarFoto = false): array
{
    if (!cifrado_disponible()) {
        return ['ok' => false, 'error' => 'El portal no tiene configurada la clave de cifrado (APP_CLAVE): no se pueden guardar datos de la moto.'];
    }
    $integranteId = (int) $integrante['id'];
    $antes = $id > 0 ? moto_obtener($id, $integranteId) : null;
    if ($id > 0 && $antes === null) {
        return ['ok' => false, 'error' => 'La moto no existe.'];
    }
    $motos = moto_listar($integranteId);
    if ($id === 0 && count($motos) >= MOTO_MAX) {
        return ['ok' => false, 'error' => 'Puedes registrar hasta ' . MOTO_MAX . ' motos.'];
    }

    // La foto se procesa primero: si falla no se guarda nada.
    $fotoNueva = null;
    if (is_array($foto) && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $tmp = (string) ($foto['tmp_name'] ?? '');
        $error = archivo_error_subida($foto['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === null && ($tmp === '' || !is_uploaded_file($tmp))) {
            $error = 'Subida no válida.';
        }
        $r = $error === null ? moto_foto_cifrar($tmp, (int) ($foto['size'] ?? 0)) : ['ok' => false, 'error' => $error];
        if (!$r['ok']) {
            return ['ok' => false, 'error' => 'Foto: ' . $r['error']];
        }
        $fotoNueva = $r['archivo'];
    }

    $valores = [
        'marca' => $datos['marca'], 'modelo' => $datos['modelo'], 'anio' => $datos['anio'], 'cilindrada' => $datos['cilindrada'],
        'tipo' => $datos['tipo'], 'color' => $datos['color'], 'apodo' => $datos['apodo'], 'placa' => $datos['placa'],
        'placa_estado' => $datos['placa_estado'], 'kilometraje' => $datos['kilometraje'], 'seguro_aseguradora' => $datos['seguro_aseguradora'],
        'seguro_vence' => $datos['seguro_vence'] === '' ? null : $datos['seguro_vence'],
        'tarjeta_vence' => $datos['tarjeta_vence'] === '' ? null : $datos['tarjeta_vence'],
        'notas' => $datos['notas'] === '' ? null : $datos['notas'],
    ];
    foreach (MOTO_CIFRADOS as $campo => $columna) {
        $valores[$columna] = $datos[$campo] === '' ? null : cifrado_cifrar($datos[$campo]);
    }
    $fotoAnterior = $antes['foto'] ?? null;
    if ($fotoNueva !== null || $quitarFoto) {
        $valores['foto'] = $fotoNueva;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($antes === null) {
            $valores['integrante_id'] = $integranteId;
            $valores['motoclub_id'] = (int) $integrante['motoclub_id'];
            $valores['usuario_creacion'] = (int) $actor['id'];
            $valores['principal'] = $motos === [] ? 1 : 0;
            $columnas = array_keys($valores);
            $pdo->prepare('INSERT INTO integrante_motos (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', array_fill(0, count($columnas), '?')) . ')')
                ->execute(array_values($valores));
            $id = (int) $pdo->lastInsertId();
        } else {
            $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($valores)));
            $pdo->prepare("UPDATE integrante_motos SET {$sets}, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND integrante_id = ? AND eliminado = 0")
                ->execute([...array_values($valores), $actor['id'], $id, $integranteId]);
        }
        if ($datos['principal']) {
            moto_marcar_principal($integranteId, $id);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($fotoNueva !== null) {
            moto_foto_borrar($fotoNueva);
        }
        throw $e;
    }
    if (($fotoNueva !== null || $quitarFoto) && $fotoAnterior) {
        moto_foto_borrar((string) $fotoAnterior);
    }
    // Auditoría: qué campos cambiaron, nunca sus valores.
    $cambios = [];
    foreach (['marca', 'modelo', 'anio', 'cilindrada', 'tipo', 'color', 'apodo', 'placa', 'placa_estado', 'serie', 'motor', 'kilometraje',
        'seguro_aseguradora', 'poliza', 'seguro_vence', 'tarjeta_vence', 'notas'] as $c) {
        if ($antes === null || (string) ($antes[$c] ?? '') !== (string) ($datos[$c] ?? '')) {
            $cambios[] = $c;
        }
    }
    if ($fotoNueva !== null || $quitarFoto) {
        $cambios[] = 'foto';
    }
    auditoria_registrar($antes === null ? 'moto_creada' : 'moto_editada', 'integrantes', $integranteId, null, ['moto_id' => $id, 'campos' => $cambios]);
    return ['ok' => true, 'id' => $id];
}

function moto_marcar_principal(int $integranteId, int $motoId): void
{
    db()->prepare('UPDATE integrante_motos SET principal = (id = ?) WHERE integrante_id = ? AND eliminado = 0')->execute([$motoId, $integranteId]);
}

function moto_principal(array $actor, array $integrante, int $id): ?string
{
    if (moto_obtener($id, (int) $integrante['id']) === null) {
        return 'La moto no existe.';
    }
    moto_marcar_principal((int) $integrante['id'], $id);
    auditoria_registrar('moto_principal', 'integrantes', (int) $integrante['id'], null, ['moto_id' => $id]);
    return null;
}

/** Borrado lógico; la foto cifrada se borra del disco. Si era la principal, pasa a la siguiente. */
function moto_eliminar(array $actor, array $integrante, int $id): ?string
{
    $integranteId = (int) $integrante['id'];
    $moto = moto_obtener($id, $integranteId);
    if ($moto === null) {
        return 'La moto no existe.';
    }
    db()->prepare('UPDATE integrante_motos SET eliminado = 1, principal = 0, foto = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND integrante_id = ?')
        ->execute([$actor['id'], $id, $integranteId]);
    if ($moto['foto']) {
        moto_foto_borrar((string) $moto['foto']);
    }
    if ((int) $moto['principal'] === 1 && ($siguiente = moto_listar($integranteId)) !== []) {
        moto_marcar_principal($integranteId, (int) $siguiente[0]['id']);
    }
    auditoria_registrar('moto_eliminada', 'integrantes', $integranteId, null, ['moto_id' => $id]);
    return null;
}

// ---------------------------------------------------------------- foto (cifrada, privada)

/**
 * Valida la imagen por contenido (recodificada sin EXIF, máx. MOTO_FOTO_LADO px), la cifra
 * y la deja en storage/expedientes. Acepta una ruta (también para pruebas).
 *
 * @return array{ok:bool,error?:string,archivo?:string}
 */
function moto_foto_cifrar(string $rutaOrigen, int $tamano): array
{
    $r = archivo_procesar($rutaOrigen, $tamano, ARCHIVOS_IMAGENES, MOTO_FOTO_MAX_BYTES, [
        'directorio' => EXPEDIENTE_DIR, 'max_entrada' => 8000, 'lado_maximo' => MOTO_FOTO_LADO,
    ]);
    if (!$r['ok']) {
        return ['ok' => false, 'error' => $r['error']];
    }
    $plano = EXPEDIENTE_DIR . '/' . $r['nombre'];
    $contenido = (string) file_get_contents($plano);
    @unlink($plano);
    $archivo = bin2hex(random_bytes(16)) . '.cif';
    if (file_put_contents(EXPEDIENTE_DIR . '/' . $archivo, cifrado_cifrar($contenido), LOCK_EX) === false) {
        return ['ok' => false, 'error' => 'No se pudo guardar la foto.'];
    }
    @chmod(EXPEDIENTE_DIR . '/' . $archivo, 0600);
    return ['ok' => true, 'archivo' => $archivo];
}

function moto_foto_borrar(string $archivo): void
{
    $ruta = expediente_archivo_ruta($archivo);
    if ($ruta !== null) {
        @unlink($ruta);
    }
}

/** Contenido descifrado de la foto, o null. */
function moto_foto_contenido(array $moto): ?string
{
    $ruta = $moto['foto'] ? expediente_archivo_ruta((string) $moto['foto']) : null;
    return $ruta !== null ? cifrado_descifrar((string) file_get_contents($ruta)) : null;
}

// ---------------------------------------------------------------- presentación

/**
 * Avisos de vencimiento de seguro y tarjeta de circulación.
 *
 * @return list<array{0:string,1:string}>
 */
function moto_avisos(array $motos): array
{
    $hoy = date('Y-m-d');
    $pronto = date('Y-m-d', strtotime('+' . EXPEDIENTE_AVISO_DIAS . ' days'));
    $avisos = [];
    foreach ($motos as $m) {
        foreach (['seguro_vence' => 'El seguro', 'tarjeta_vence' => 'La tarjeta de circulación'] as $campo => $que) {
            $vence = (string) ($m[$campo] ?? '');
            if ($vence === '') {
                continue;
            }
            $de = ' de la ' . moto_nombre($m);
            if ($vence < $hoy) {
                $avisos[] = ['error', $que . $de . ' venció el ' . expediente_fecha($vence) . '.'];
            } elseif ($vence <= $pronto) {
                $avisos[] = ['aviso', $que . $de . ' vence el ' . expediente_fecha($vence) . '.'];
            }
        }
    }
    return $avisos;
}

/** Etiqueta de vigencia: «Vigente hasta…», «Vence pronto», «Vencido». */
function moto_vigencia_html(?string $vence): string
{
    if ($vence === null || $vence === '') {
        return '<span class="texto-suave">Sin capturar</span>';
    }
    $hoy = date('Y-m-d');
    $estado = match (true) {
        $vence < $hoy => '<span class="etiqueta etiqueta-suspendido">Vencido</span>',
        $vence <= date('Y-m-d', strtotime('+' . EXPEDIENTE_AVISO_DIAS . ' days')) => '<span class="etiqueta etiqueta-pendiente">Vence pronto</span>',
        default => '',
    };
    return e(expediente_fecha($vence)) . ($estado !== '' ? ' ' . $estado : '');
}
