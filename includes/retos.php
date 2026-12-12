<?php
declare(strict_types=1);

/*
 * Eventos, retos de ruta y parches o insignias.
 *
 * - La administración del portal (retos.gestionar) crea el catálogo de parches e insignias
 *   (tabla insignias), publica eventos y retos (tabla retos) y valida las participaciones.
 * - Modalidad «integrante»: cada integrante (retos.participar) se inscribe y envía su
 *   evidencia; el parche es suyo. Modalidad «motoclub»: participa el club completo, lo
 *   inscribe quien gestiona integrantes y el parche es del club.
 * - Al aprobar se otorga el parche del reto (tabla insignias_otorgadas). Rechazar una
 *   participación aprobada lo revoca.
 * - Lo publicado (retos, parches, vitrina del club y tabla de clubes) es público; los
 *   nombres de los integrantes no: fuera del portal solo se cuentan. La foto de evidencia
 *   se guarda cifrada en storage/expedientes y se entrega por app/reto_evidencia.php.
 * - Las participaciones siempre se buscan por id Y club (IDOR) salvo en la administración.
 */

const RETO_TIPOS = ['ruta' => 'Reto de ruta', 'evento' => 'Evento'];
const RETO_MODALIDADES = ['integrante' => 'Por integrante', 'motoclub' => 'Por motoclub'];
const RETO_ESTATUS = ['borrador' => 'Borrador', 'publicado' => 'Publicado', 'cerrado' => 'Cerrado', 'cancelado' => 'Cancelado'];
/** Cambios de estatus permitidos (desde => [hacia]). */
const RETO_TRANSICIONES = [
    'borrador' => ['publicado'],
    'publicado' => ['cerrado', 'cancelado'],
    'cerrado' => ['publicado'],
    'cancelado' => ['publicado'],
];
const RETO_PARTICIPACION_ESTATUS = ['inscrito' => 'Inscrito', 'enviada' => 'En revisión', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada'];
const RETO_EVIDENCIA_MAX_BYTES = 8 * 1024 * 1024;

const INSIGNIA_CLASES = ['parche' => 'Parche', 'insignia' => 'Insignia'];
const INSIGNIA_FORMAS = ['circulo' => 'Círculo', 'escudo' => 'Escudo', 'hexagono' => 'Hexágono', 'rombo' => 'Rombo'];
/** Iconos permitidos para el dibujo generado (lista blanca: icono_trazo()). */
const INSIGNIA_ICONOS = [
    'moto' => 'Moto', 'ruta' => 'Ruta', 'montana' => 'Montaña', 'trofeo' => 'Trofeo', 'medalla' => 'Medalla',
    'estrella' => 'Estrella', 'llama' => 'Llama', 'casco' => 'Casco', 'bandera' => 'Bandera', 'ubicacion' => 'Ubicación',
    'globo' => 'Globo', 'sol' => 'Sol', 'luna' => 'Luna', 'corazon' => 'Corazón', 'escudo' => 'Escudo', 'calendario' => 'Calendario',
];
/** Siluetas en un lienzo de 100 × 100. */
const INSIGNIA_SILUETAS = [
    'circulo' => 'M50 4a46 46 0 110 92a46 46 0 110-92z',
    'escudo' => 'M50 4L91 17V49C91 73 74 89 50 96C26 89 9 73 9 49V17Z',
    'hexagono' => 'M50 4L90 27V73L50 96L10 73V27Z',
    'rombo' => 'M50 3L97 50L50 97L3 50Z',
];
const INSIGNIA_IMAGEN_MAX_BYTES = 2 * 1024 * 1024;

// ================================================================ insignias (catálogo)

/** @return list<array> catálogo con cuántas veces se ha otorgado cada una */
function insignia_listar(): array
{
    return db()->query('SELECT i.*,
            (SELECT COUNT(*) FROM insignias_otorgadas o WHERE o.insignia_id = i.id AND o.eliminado = 0) AS otorgadas,
            (SELECT COUNT(*) FROM retos r WHERE r.insignia_id = i.id AND r.eliminado = 0) AS retos
        FROM insignias i WHERE i.eliminado = 0 ORDER BY i.nombre')->fetchAll();
}

/** Veces otorgado (vigente) y eventos o retos que lo usan. */
function insignia_uso(int $id): array
{
    $st = db()->prepare('SELECT (SELECT COUNT(*) FROM insignias_otorgadas WHERE insignia_id = ? AND eliminado = 0) AS otorgadas,
        (SELECT COUNT(*) FROM retos WHERE insignia_id = ? AND eliminado = 0) AS retos');
    $st->execute([$id, $id]);
    return array_map('intval', $st->fetch());
}

function insignia_obtener(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM insignias WHERE id = ? AND eliminado = 0');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** @return array{0:?array,1:?string} [datos, error] */
function insignia_validar(array $entrada): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace("\0", '', $entrada[$c])) : '';
    $d = [
        'nombre' => validar_linea($texto('nombre'), 2, 80),
        'descripcion' => validar_linea(preg_replace('/\s+/u', ' ', $texto('descripcion')) ?? '', 0, 300),
        'clase' => validar_enum($entrada['clase'] ?? 'parche', array_keys(INSIGNIA_CLASES)),
        'forma' => validar_enum($entrada['forma'] ?? 'circulo', array_keys(INSIGNIA_FORMAS)),
        'color' => validar_color($texto('color')),
        'icono' => validar_enum($entrada['icono'] ?? 'moto', array_keys(INSIGNIA_ICONOS)),
    ];
    $error = match (true) {
        $d['nombre'] === null => 'Escribe el nombre (de 2 a 80 caracteres).',
        $d['descripcion'] === null => 'La descripción admite hasta 300 caracteres.',
        $d['clase'] === null => 'Elige si es parche o insignia.',
        $d['forma'] === null => 'Elige la forma.',
        $d['color'] === null => 'El color debe ser hexadecimal (#rrggbb).',
        $d['icono'] === null => 'Elige un icono de la lista.',
        default => null,
    };
    return $error === null ? [$d, null] : [null, $error];
}

/**
 * Crea ($id = 0) o actualiza un parche. $imagen: elemento de $_FILES (opcional, pública:
 * va a assets/uploads recodificada); $quitarImagen vuelve al dibujo generado.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function insignia_guardar(array $actor, int $id, array $datos, mixed $imagen = null, bool $quitarImagen = false): array
{
    $antes = $id > 0 ? insignia_obtener($id) : null;
    if ($id > 0 && $antes === null) {
        return ['ok' => false, 'error' => 'El parche no existe.'];
    }
    $nueva = null;
    if (is_array($imagen) && ($imagen['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $r = archivo_guardar_subida($imagen, ARCHIVOS_IMAGENES, INSIGNIA_IMAGEN_MAX_BYTES, ['lado_maximo' => 512]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => 'Imagen: ' . $r['error']];
        }
        $nueva = $r['nombre'];
    }
    $valores = $datos;
    if ($nueva !== null || $quitarImagen) {
        $valores['imagen'] = $nueva;
    }
    try {
        if ($antes === null) {
            $valores['usuario_creacion'] = (int) $actor['id'];
            $columnas = array_keys($valores);
            db()->prepare('INSERT INTO insignias (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', array_fill(0, count($columnas), '?')) . ')')
                ->execute(array_values($valores));
            $id = (int) db()->lastInsertId();
        } else {
            $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($valores)));
            db()->prepare("UPDATE insignias SET {$sets}, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0")
                ->execute([...array_values($valores), $actor['id'], $id]);
        }
    } catch (Throwable $e) {
        if ($nueva !== null) {
            archivo_borrar($nueva);
        }
        throw $e;
    }
    if (($nueva !== null || $quitarImagen) && !empty($antes['imagen'])) {
        archivo_borrar((string) $antes['imagen']);
    }
    auditoria_registrar($antes === null ? 'insignia_creada' : 'insignia_editada', 'insignias', $id, $antes, insignia_obtener($id));
    return ['ok' => true, 'id' => $id];
}

/**
 * Elimina un parche (solo superadmin). Si ya se otorgó, se retira de todas las
 * vitrinas; los eventos y retos que lo usaban quedan sin parche.
 */
function insignia_eliminar(array $actor, int $id): ?string
{
    if (!reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede eliminar parches.';
    }
    $insignia = insignia_obtener($id);
    if ($insignia === null) {
        return 'El parche no existe.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $revocados = $pdo->prepare('UPDATE insignias_otorgadas SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE insignia_id = ? AND eliminado = 0');
        $revocados->execute([$actor['id'], $id]);
        $retos = $pdo->prepare('UPDATE retos SET insignia_id = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE insignia_id = ? AND eliminado = 0');
        $retos->execute([$actor['id'], $id]);
        $pdo->prepare('UPDATE insignias SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actor['id'], $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    if (!empty($insignia['imagen'])) {
        archivo_borrar((string) $insignia['imagen']);
    }
    auditoria_registrar('insignia_eliminada', 'insignias', $id, $insignia, ['eliminado' => true, 'retirados' => $revocados->rowCount(), 'retos_sin_parche' => $retos->rowCount()]);
    return null;
}

/**
 * Dibujo del parche: su imagen o un SVG con forma, color e icono. Para parches se
 * agrega una costura punteada. Solo atributos de presentación (la CSP no admite style).
 */
function insignia_html(array $insignia, int $tamano = 96, string $clase = ''): string
{
    $nombre = (string) ($insignia['nombre'] ?? 'Parche');
    $clases = trim('insignia-dibujo ' . $clase);
    if (!empty($insignia['imagen'])) {
        return '<img class="' . e($clases) . '" src="' . e(archivo_url((string) $insignia['imagen'])) . '" alt="' . e($nombre)
            . '" width="' . $tamano . '" height="' . $tamano . '" loading="lazy">';
    }
    $color = validar_color((string) ($insignia['color'] ?? '')) ?? TEMA_PRIMARIO_DEFECTO;
    $tinta = tema_texto_sobre($color);
    $forma = INSIGNIA_SILUETAS[$insignia['forma'] ?? ''] ?? INSIGNIA_SILUETAS['circulo'];
    $icono = isset(INSIGNIA_ICONOS[$insignia['icono'] ?? '']) ? (string) $insignia['icono'] : 'moto';
    $parche = ($insignia['clase'] ?? 'parche') === 'parche';
    $lado = ($insignia['forma'] ?? '') === 'rombo' ? 38 : 46;
    $origen = (100 - $lado) / 2;
    return '<svg class="' . e($clases) . '" viewBox="0 0 100 100" width="' . $tamano . '" height="' . $tamano . '" role="img" aria-label="' . e($nombre) . '">'
        . '<path d="' . $forma . '" fill="' . $color . '" stroke="' . $tinta . '" stroke-opacity=".35" stroke-width="2"/>'
        . '<path d="' . $forma . '" fill="none" stroke="' . $tinta . '" stroke-opacity=".75" stroke-width="1.6"'
        . ($parche ? ' stroke-dasharray="3.2 2.6"' : '') . ' transform="translate(50 50) scale(.84) translate(-50 -50)"/>'
        . '<svg x="' . $origen . '" y="' . $origen . '" width="' . $lado . '" height="' . $lado . '" viewBox="0 0 24 24" fill="none" color="' . $tinta
        . '" stroke="' . $tinta . '" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . icono_trazo($icono) . '</svg>'
        . '</svg>';
}

/**
 * Parche que se ve en grande al darle clic: app.js abre el visor (<dialog>) con el dibujo,
 * nombre, clase, descripción y $detalle (renglones de texto). Pasa de uno a otro dentro del
 * contenedor [data-parches-grupo] más cercano. No va dentro de un <a> (sería un botón en un enlace).
 *
 * @param list<string> $detalle
 */
function insignia_ampliable_html(array $insignia, int $tamano = 96, array $detalle = []): string
{
    $nombre = (string) ($insignia['nombre'] ?? 'Parche');
    $detalle = array_values(array_filter(array_map('strval', $detalle), static fn (string $t): bool => trim($t) !== ''));
    return '<button type="button" class="insignia-ampliar" data-parche aria-haspopup="dialog" title="Ver en grande"'
        . ' data-parche-nombre="' . e($nombre) . '"'
        . ' data-parche-clase="' . e(INSIGNIA_CLASES[$insignia['clase'] ?? 'parche'] ?? 'Parche') . '"'
        . ' data-parche-descripcion="' . e((string) ($insignia['descripcion'] ?? '')) . '"'
        . ' data-parche-detalle="' . e(implode("\n", $detalle)) . '"'
        . ' aria-label="Ver en grande: ' . e($nombre) . '">'
        . insignia_html($insignia, $tamano) . '</button>';
}

// ================================================================ retos

const RETO_SELECT = 'SELECT r.*, i.nombre AS insignia_nombre, i.descripcion AS insignia_descripcion, i.clase AS insignia_clase, i.forma AS insignia_forma,
        i.color AS insignia_color, i.icono AS insignia_icono, i.imagen AS insignia_imagen
    FROM retos r LEFT JOIN insignias i ON i.id = r.insignia_id AND i.eliminado = 0';

function reto_obtener(int $id): ?array
{
    $st = db()->prepare(RETO_SELECT . ' WHERE r.id = ? AND r.eliminado = 0');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Reto visible fuera de la administración (publicado o cerrado), o null. */
function reto_obtener_publico(int $id): ?array
{
    $reto = reto_obtener($id);
    return $reto !== null && in_array($reto['estatus'], ['publicado', 'cerrado'], true) ? $reto : null;
}

/** Parche del reto como arreglo de insignia (para insignia_html), o null. */
function reto_insignia(array $reto): ?array
{
    if (empty($reto['insignia_id']) || $reto['insignia_nombre'] === null) {
        return null;
    }
    return ['id' => (int) $reto['insignia_id'], 'nombre' => $reto['insignia_nombre'], 'descripcion' => (string) ($reto['insignia_descripcion'] ?? ''), 'clase' => $reto['insignia_clase'],
        'forma' => $reto['insignia_forma'], 'color' => $reto['insignia_color'], 'icono' => $reto['insignia_icono'], 'imagen' => $reto['insignia_imagen']];
}

/**
 * Lista para la administración, con conteos de participaciones.
 *
 * @return list<array>
 */
function reto_listar_admin(string $estatus = '', string $estado = ''): array
{
    $sql = RETO_SELECT . ' ';
    $sql = str_replace('SELECT r.*,', 'SELECT r.*,
        (SELECT COUNT(*) FROM reto_participaciones p WHERE p.reto_id = r.id AND p.eliminado = 0) AS participaciones,
        (SELECT COUNT(*) FROM reto_participaciones p WHERE p.reto_id = r.id AND p.eliminado = 0 AND p.estatus = \'enviada\') AS pendientes,
        (SELECT COUNT(*) FROM reto_participaciones p WHERE p.reto_id = r.id AND p.eliminado = 0 AND p.estatus = \'aprobada\') AS aprobadas,', $sql);
    $parametros = [];
    $sql .= ' WHERE r.eliminado = 0';
    if (isset(RETO_ESTATUS[$estatus])) {
        $sql .= ' AND r.estatus = ?';
        $parametros[] = $estatus;
    }
    [$condicion, $valores] = reto_condicion_estado($estado);
    $sql .= $condicion;
    $parametros = [...$parametros, ...$valores];
    $st = db()->prepare($sql . " ORDER BY FIELD(r.estatus, 'publicado', 'borrador', 'cerrado', 'cancelado'), r.inicio DESC");
    $st->execute($parametros);
    return $st->fetchAll();
}

/** @return array<string,int> retos por estatus + 'pendientes' (evidencias por revisar) */
function reto_conteo(): array
{
    $conteo = array_fill_keys(array_keys(RETO_ESTATUS), 0);
    foreach (db()->query('SELECT estatus, COUNT(*) FROM retos WHERE eliminado = 0 GROUP BY estatus')->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $n) {
        $conteo[$k] = (int) $n;
    }
    $conteo['pendientes'] = (int) db()->query("SELECT COUNT(*) FROM reto_participaciones p JOIN retos r ON r.id = p.reto_id AND r.eliminado = 0
        WHERE p.eliminado = 0 AND p.estatus = 'enviada'")->fetchColumn();
    return $conteo;
}

/**
 * Retos publicados o cerrados, para el portal y el panel. $fase: '' | vigentes | terminados.
 * Vigentes = publicados que no han terminado (próximos y en curso).
 *
 * @return list<array>
 */
function reto_listar_publicos(string $fase = '', int $limite = 60, string $estado = ''): array
{
    $sql = str_replace('SELECT r.*,', 'SELECT r.*,
        (SELECT COUNT(*) FROM reto_participaciones p WHERE p.reto_id = r.id AND p.eliminado = 0) AS participaciones,
        (SELECT COUNT(*) FROM reto_participaciones p WHERE p.reto_id = r.id AND p.eliminado = 0 AND p.estatus = \'aprobada\') AS aprobadas,', RETO_SELECT)
        . " WHERE r.eliminado = 0 AND r.estatus IN ('publicado', 'cerrado')";
    [$condicion, $parametros] = reto_condicion_estado($estado);
    $sql .= $condicion;
    if ($fase === 'vigentes') {
        $sql .= " AND r.estatus = 'publicado' AND r.fin >= NOW() ORDER BY r.inicio";
    } elseif ($fase === 'terminados') {
        $sql .= " AND (r.estatus = 'cerrado' OR r.fin < NOW()) ORDER BY r.fin DESC";
    } else {
        $sql .= ' ORDER BY r.inicio DESC';
    }
    $st = db()->prepare($sql . ' LIMIT ' . max(1, min(200, $limite)));
    $st->execute($parametros);
    return $st->fetchAll();
}

/** proximo | en_curso | terminado | cancelado | borrador */
function reto_fase(array $reto, ?string $ahora = null): string
{
    $ahora ??= date('Y-m-d H:i:s');
    return match (true) {
        $reto['estatus'] === 'borrador' => 'borrador',
        $reto['estatus'] === 'cancelado' => 'cancelado',
        $reto['estatus'] === 'cerrado' || (string) $reto['fin'] < $ahora => 'terminado',
        (string) $reto['inicio'] > $ahora => 'proximo',
        default => 'en_curso',
    };
}

function reto_fase_html(array $reto): string
{
    return match (reto_fase($reto)) {
        'proximo' => '<span class="etiqueta etiqueta-pendiente">Próximo</span>',
        'en_curso' => '<span class="etiqueta etiqueta-activo">En curso</span>',
        'terminado' => '<span class="etiqueta">Terminado</span>',
        'cancelado' => '<span class="etiqueta etiqueta-suspendido">Cancelado</span>',
        default => '<span class="etiqueta">Borrador</span>',
    };
}

/** «12 al 14 de marzo de 2027» o «sáb 12 mar 2027, 9:00». */
function reto_periodo(array $reto): string
{
    $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $i = strtotime((string) $reto['inicio']);
    $f = strtotime((string) $reto['fin']);
    $dia = static fn (int $t): string => date('j', $t) . ' ' . $meses[(int) date('n', $t)] . ' ' . date('Y', $t);
    if (date('Y-m-d', $i) === date('Y-m-d', $f)) {
        return $dia($i) . ', ' . date('G:i', $i) . ' a ' . date('G:i', $f);
    }
    return $dia($i) . ' – ' . $dia($f);
}

/** Convierte «2027-03-12T09:00» (datetime-local) en «2027-03-12 09:00:00», o null. */
function reto_fecha_hora(string $valor): ?string
{
    $valor = trim($valor);
    foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i', '!Y-m-d H:i:s'] as $formato) {
        $f = DateTimeImmutable::createFromFormat($formato, $valor);
        if ($f !== false && DateTimeImmutable::getLastErrors() === false) {
            return $f->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/**
 * $gpx: resultado de reto_gpx_desde_subida() (null = no se subió). Con $entrada['quitar_trazo'] = '1'
 * se borra el trazo; si no hay GPX nuevo ni se quita, el trazo guardado no se toca (no va en los datos).
 *
 * @return array{0:?array,1:?string} [datos, error]
 */
function reto_validar(array $entrada, ?array $gpx = null): array
{
    $texto = static fn (string $c): string => is_string($entrada[$c] ?? null) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $entrada[$c])) : '';
    $distancia = str_replace([',', ' ', '.'], '', $texto('distancia_km'));
    $mapa = $texto('mapa_url');
    $insignia = validar_entero($entrada['insignia_id'] ?? '0', 0) ?? -1;
    $d = [
        'tipo' => validar_enum($entrada['tipo'] ?? 'ruta', array_keys(RETO_TIPOS)),
        'titulo' => validar_linea($texto('titulo'), 3, 120),
        'descripcion' => validar_texto($texto('descripcion'), 0, 5000),
        'modalidad' => validar_enum($entrada['modalidad'] ?? 'integrante', array_keys(RETO_MODALIDADES)),
        'inicio' => reto_fecha_hora($texto('inicio')),
        'fin' => reto_fecha_hora($texto('fin')),
        'lugar' => validar_linea($texto('lugar'), 0, 160),
        'estado' => $texto('estado') === '' ? '' : validar_enum($texto('estado'), MOTOCLUB_ESTADOS),
        'punto_partida' => validar_linea($texto('punto_partida'), 0, 160),
        'punto_llegada' => validar_linea($texto('punto_llegada'), 0, 160),
        'paradas' => reto_paradas_validar($texto('paradas')),
        'estados_extra' => '',
        'distancia_km' => $distancia === '' ? null : (validar_entero($distancia, 1, 20000) ?? false),
        'mapa_url' => $mapa === '' ? '' : motoclub_normalizar_https($mapa),
        'requisitos' => validar_texto($texto('requisitos'), 0, 2000),
        'requiere_foto' => ($entrada['requiere_foto'] ?? '') === '1' ? 1 : 0,
        'insignia_id' => $insignia > 0 ? $insignia : null,
    ];
    $d['estados_extra'] = reto_estados_validar($entrada['estados_extra'] ?? null, (string) $d['estado']);
    $error = match (true) {
        $d['tipo'] === null => 'Elige si es evento o reto de ruta.',
        $d['titulo'] === null => 'Escribe el título (de 3 a 120 caracteres).',
        $d['descripcion'] === null => 'La descripción admite hasta 5000 caracteres.',
        $d['modalidad'] === null => 'Elige la modalidad.',
        $d['inicio'] === null => 'Indica la fecha y hora de inicio.',
        $d['fin'] === null => 'Indica la fecha y hora límite.',
        $d['fin'] <= $d['inicio'] => 'La fecha límite debe ser posterior al inicio.',
        $d['inicio'] < '2020-01-01 00:00:00' || $d['fin'] > date('Y-m-d H:i:s', strtotime('+3 years')) => 'Las fechas están fuera de rango.',
        $d['lugar'] === null || $d['punto_partida'] === null || $d['punto_llegada'] === null => 'Lugar, partida y llegada admiten hasta 160 caracteres en una línea.',
        $d['paradas'] === null => 'Paradas: hasta ' . RETO_PARADAS_MAX . ', una por renglón y de hasta 160 caracteres.',
        $gpx !== null && !$gpx['ok'] => $gpx['error'],
        $d['estado'] === null || $d['estados_extra'] === null => 'Elige los estados de la lista.',
        $d['distancia_km'] === false => 'La distancia debe estar entre 1 y 20,000 km.',
        $d['mapa_url'] === null => 'El mapa debe ser una liga https válida.',
        $d['requisitos'] === null => 'Los requisitos admiten hasta 2000 caracteres.',
        $insignia < 0 || ($d['insignia_id'] !== null && insignia_obtener($d['insignia_id']) === null) => 'El parche elegido no existe.',
        default => null,
    };
    if ($error === null) {
        $d['descripcion'] = $d['descripcion'] === '' ? null : $d['descripcion'];
        $d['requisitos'] = $d['requisitos'] === '' ? null : $d['requisitos'];
        if (($entrada['quitar_trazo'] ?? '') === '1' && $gpx === null) {
            $d['ruta_trazo'] = null;
        } elseif ($gpx !== null) {
            $d['ruta_trazo'] = json_encode($gpx['trazo']);
            if ($d['paradas'] === '' && $gpx['paradas'] !== []) {
                $d['paradas'] = implode("\n", $gpx['paradas']);
            }
            if ($d['distancia_km'] === null && $gpx['km'] >= 1) {
                $d['distancia_km'] = min(20000, (int) round($gpx['km']));
            }
            // Estados que recorre: se detectan del trazo si no se eligieron.
            $detectados = reto_estados_de_trazo($gpx['trazo']);
            if ($detectados !== [] && $d['estados_extra'] === '') {
                if ($d['estado'] === '') {
                    $d['estado'] = array_shift($detectados);
                }
                $d['estados_extra'] = (string) reto_estados_validar($detectados, $d['estado']);
            }
        }
        $d['paradas'] = $d['paradas'] === '' ? null : $d['paradas'];
    }
    return $error === null ? [$d, null] : [null, $error];
}

/** @return array{ok:bool,error?:string,id?:int} */
function reto_guardar(array $actor, int $id, array $datos): array
{
    $antes = $id > 0 ? reto_obtener($id) : null;
    if ($id > 0 && $antes === null) {
        return ['ok' => false, 'error' => 'El evento o reto no existe.'];
    }
    if ($antes !== null && $antes['modalidad'] !== $datos['modalidad'] && reto_numero_participaciones($id) > 0) {
        return ['ok' => false, 'error' => 'Ya hay participaciones: la modalidad no se puede cambiar.'];
    }
    if ($antes === null) {
        $datos['usuario_creacion'] = (int) $actor['id'];
        $columnas = array_keys($datos);
        db()->prepare('INSERT INTO retos (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', array_fill(0, count($columnas), '?')) . ')')
            ->execute(array_values($datos));
        $id = (int) db()->lastInsertId();
    } else {
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($datos)));
        db()->prepare("UPDATE retos SET {$sets}, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0")
            ->execute([...array_values($datos), $actor['id'], $id]);
    }
    $limpiar = static fn (?array $r): ?array => $r === null ? null : array_diff_key($r, array_flip(['descripcion', 'requisitos', 'ruta_trazo'])) + ($r['ruta_trazo'] !== null ? ['ruta_trazo' => count(reto_trazo($r)) . ' puntos'] : []);
    auditoria_registrar($antes === null ? 'reto_creado' : 'reto_editado', 'retos', $id, $limpiar($antes), $limpiar(reto_obtener($id)));
    return ['ok' => true, 'id' => $id];
}

function reto_numero_participaciones(int $retoId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM reto_participaciones WHERE reto_id = ? AND eliminado = 0');
    $st->execute([$retoId]);
    return (int) $st->fetchColumn();
}

function reto_cambiar_estatus(array $actor, int $id, string $nuevo): ?string
{
    $reto = reto_obtener($id);
    if ($reto === null) {
        return 'El evento o reto no existe.';
    }
    if (!in_array($nuevo, RETO_TRANSICIONES[$reto['estatus']] ?? [], true)) {
        return 'No se puede pasar de «' . RETO_ESTATUS[$reto['estatus']] . '» a «' . (RETO_ESTATUS[$nuevo] ?? $nuevo) . '».';
    }
    db()->prepare('UPDATE retos SET estatus = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
        ->execute([$nuevo, $actor['id'], $id]);
    auditoria_registrar('reto_estatus', 'retos', $id, ['estatus' => $reto['estatus']], ['estatus' => $nuevo]);
    return null;
}

/** Parches otorgados vigentes de un evento o reto. */
function reto_numero_otorgadas(int $retoId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM insignias_otorgadas WHERE reto_id = ? AND eliminado = 0');
    $st->execute([$retoId]);
    return (int) $st->fetchColumn();
}

/**
 * Elimina un evento o reto (solo superadmin, en cualquier estatus). Si tiene
 * participaciones también se eliminan, sus fotos de evidencia se borran del disco
 * y los parches que otorgó se retiran de las vitrinas.
 */
function reto_eliminar(array $actor, int $id): ?string
{
    if (!reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede eliminar eventos y retos.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id, titulo, estatus FROM retos WHERE id = ? AND eliminado = 0 FOR UPDATE');
        $st->execute([$id]);
        $reto = $st->fetch();
        if (!$reto) {
            $pdo->rollBack();
            return 'El evento o reto no existe.';
        }
        $st = $pdo->prepare('SELECT evidencia FROM reto_participaciones WHERE reto_id = ? AND eliminado = 0 AND evidencia IS NOT NULL');
        $st->execute([$id]);
        $evidencias = $st->fetchAll(PDO::FETCH_COLUMN);
        $revocados = $pdo->prepare('UPDATE insignias_otorgadas SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE reto_id = ? AND eliminado = 0');
        $revocados->execute([$actor['id'], $id]);
        $retiradas = $pdo->prepare('UPDATE reto_participaciones SET eliminado = 1, evidencia = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE reto_id = ? AND eliminado = 0');
        $retiradas->execute([$actor['id'], $id]);
        $pdo->prepare('UPDATE retos SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')->execute([$actor['id'], $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    foreach ($evidencias as $archivo) {
        moto_foto_borrar((string) $archivo);
    }
    auditoria_registrar('reto_eliminado', 'retos', $id, ['titulo' => $reto['titulo'], 'estatus' => $reto['estatus']],
        ['eliminado' => true, 'participaciones' => $retiradas->rowCount(), 'parches_retirados' => $revocados->rowCount()]);
    return null;
}

// ================================================================ clasificación por estado

/** Filtro de los retos sin estado (libres, nacionales o fuera de México). */
const RETO_SIN_ESTADO = 'ninguno';
const RETO_SIN_ESTADO_ETIQUETA = 'Libre o fuera de México';
/**
 * Proyección de includes/datos/mexico_estados.php (equirrectangular corregida a 23.5°),
 * recalculada del mismo Natural Earth: x = (lng·cos 23.5° − minX)·escala, y = (−lat − minY)·escala.
 */
const RETO_PROYECCION = ['min_x' => -107.4107721766, 'min_y' => -32.7128360000, 'escala' => 35.8408540707];

/** Otros estados elegidos (lista de nombres) → texto «A|B» en el orden recibido (el del recorrido si vienen del trazo), sin repetir ni el principal. null = inválido. */
function reto_estados_validar(mixed $lista, string $principal): ?string
{
    if ($lista === null || $lista === '' || $lista === []) {
        return '';
    }
    if (!is_array($lista) || count($lista) > count(MOTOCLUB_ESTADOS)) {
        return null;
    }
    foreach ($lista as $estado) {
        if (!is_string($estado) || !in_array($estado, MOTOCLUB_ESTADOS, true)) {
            return null;
        }
    }
    return implode('|', array_values(array_diff(array_unique($lista), [$principal])));
}

/** @return list<string> estado principal (si hay) y después los demás que recorre. */
function reto_estados(array $reto): array
{
    $extra = trim((string) ($reto['estados_extra'] ?? ''));
    $estados = $reto['estado'] !== '' ? [$reto['estado']] : [];
    foreach ($extra === '' ? [] : explode('|', $extra) as $e) {
        if (!in_array($e, $estados, true)) {
            $estados[] = $e;
        }
    }
    return $estados;
}

/** «Puebla», «Sinaloa, Durango y Coahuila», o la etiqueta de sin estado. $maximo nombra a lo más N y resume el resto. */
function reto_estados_texto(array $reto, int $maximo = 0): string
{
    $estados = reto_estados($reto);
    if ($estados === []) {
        return RETO_SIN_ESTADO_ETIQUETA;
    }
    if ($maximo > 0 && count($estados) > $maximo) {
        $resto = count($estados) - $maximo;
        return implode(', ', array_slice($estados, 0, $maximo)) . ' y ' . $resto . ($resto === 1 ? ' estado más' : ' estados más');
    }
    return count($estados) === 1 ? $estados[0] : implode(', ', array_slice($estados, 0, -1)) . ' y ' . end($estados);
}

/** «Paso de Cortés · Puebla» para la cabecera del reto. */
function reto_ubicacion_texto(array $reto): string
{
    $estados = reto_estados($reto);
    return implode(' · ', array_filter([(string) $reto['lugar'], $estados === [] ? '' : reto_estados_texto($reto)], static fn (string $t): bool => $t !== ''));
}

/** Estado de México que contiene el punto (punto en polígono sobre los contornos del mapa), o null. */
function reto_estado_de_punto(float $lat, float $lng): ?string
{
    static $poligonos = null;
    if ($poligonos === null) {
        $mapa = require RAIZ . '/includes/datos/mexico_estados.php';
        $poligonos = [];
        foreach ($mapa['estados'] as $estado => $d) {
            foreach (preg_split('/(?=M)/', $d, -1, PREG_SPLIT_NO_EMPTY) as $sub) {
                preg_match_all('/(-?[\d.]+)\s+(-?[\d.]+)/', $sub, $m, PREG_SET_ORDER);
                $anillo = array_map(static fn (array $p): array => [(float) $p[1], (float) $p[2]], $m);
                if (count($anillo) < 3) {
                    continue;
                }
                $xs = array_column($anillo, 0);
                $ys = array_column($anillo, 1);
                $poligonos[] = [$estado, min($xs), max($xs), min($ys), max($ys), $anillo];
            }
        }
    }
    $p = RETO_PROYECCION;
    $x = ($lng * cos(deg2rad(23.5)) - $p['min_x']) * $p['escala'];
    $y = (-$lat - $p['min_y']) * $p['escala'];
    foreach ($poligonos as [$estado, $x0, $x1, $y0, $y1, $anillo]) {
        if ($x < $x0 || $x > $x1 || $y < $y0 || $y > $y1) {
            continue;
        }
        $dentro = false;
        for ($i = 0, $j = count($anillo) - 1, $n = count($anillo); $i < $n; $j = $i++) {
            [$xi, $yi] = $anillo[$i];
            [$xj, $yj] = $anillo[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
                $dentro = !$dentro;
            }
        }
        if ($dentro) {
            return $estado;
        }
    }
    return null;
}

/**
 * Estados que recorre un trazo, en el orden en que se entra a cada uno. Un estado cuenta con
 * al menos $minimo puntos (evita contar un roce con la frontera del contorno simplificado).
 *
 * @param list<array{0:float,1:float}> $trazo
 * @return list<string>
 */
function reto_estados_de_trazo(array $trazo, int $minimo = 3): array
{
    $conteo = [];
    $orden = [];
    foreach ($trazo as [$lat, $lng]) {
        $estado = reto_estado_de_punto((float) $lat, (float) $lng);
        if ($estado === null) {
            continue;
        }
        $conteo[$estado] = ($conteo[$estado] ?? 0) + 1;
        if (!in_array($estado, $orden, true)) {
            $orden[] = $estado;
        }
    }
    $total = count($trazo);
    return array_values(array_filter($orden, static fn (string $e): bool => $conteo[$e] >= min($minimo, $total)));
}

/** Filtro ?estado= de las listas: un estado de MOTOCLUB_ESTADOS, RETO_SIN_ESTADO o ''. */
function reto_filtro_estado(mixed $valor): string
{
    return is_string($valor) && ($valor === RETO_SIN_ESTADO || in_array($valor, MOTOCLUB_ESTADOS, true)) ? $valor : '';
}

/** Condición SQL del filtro por estado (el principal o cualquiera de los que recorre). @return array{0:string,1:list<string>} */
function reto_condicion_estado(string $estado): array
{
    if ($estado === RETO_SIN_ESTADO) {
        return [" AND r.estado = '' AND r.estados_extra = ''", []];
    }
    if ($estado === '') {
        return ['', []];
    }
    return [" AND (r.estado = ? OR CONCAT('|', r.estados_extra, '|') LIKE ?)", [$estado, '%|' . addcslashes($estado, '%_\\') . '|%']];
}

/**
 * Retos publicados o cerrados por estado (un reto cuenta en cada estado que recorre).
 *
 * @return array<string,int> estado => retos (solo los que tienen) + RETO_SIN_ESTADO
 */
function reto_conteo_por_estado(string $fase = ''): array
{
    $sql = "SELECT estado, estados_extra FROM retos r WHERE r.eliminado = 0 AND r.estatus IN ('publicado', 'cerrado')";
    if ($fase === 'vigentes') {
        $sql .= " AND r.estatus = 'publicado' AND r.fin >= NOW()";
    }
    $conteo = [];
    foreach (db()->query($sql)->fetchAll() as $r) {
        foreach (reto_estados($r) ?: [RETO_SIN_ESTADO] as $e) {
            $conteo[$e] = ($conteo[$e] ?? 0) + 1;
        }
    }
    return $conteo;
}

/** Retos publicados o cerrados (los que ve el portal). */
function reto_numero_publicos(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM retos WHERE eliminado = 0 AND estatus IN ('publicado', 'cerrado')")->fetchColumn();
}

/** Nombre para mostrar de una clave del filtro. */
function reto_estado_nombre(string $clave): string
{
    return $clave === RETO_SIN_ESTADO ? RETO_SIN_ESTADO_ETIQUETA : $clave;
}

/**
 * Chips para filtrar por estado: «Todos» + cada estado con retos (con su número) + sin estado.
 *
 * @param array<string,int> $conteo  de reto_conteo_por_estado()
 * @param callable(string):string $enlace  clave del filtro ('' = todos) => URL
 */
function reto_estados_chips_html(array $conteo, string $actual, callable $enlace, int $total): string
{
    $html = '<nav class="chips reto-filtros" aria-label="Filtrar por estado"><a class="' . ($actual === '' ? 'activo' : '') . '" href="' . e($enlace('')) . '"'
        . ($actual === '' ? ' aria-current="true"' : '') . '>Todos (' . $total . ')</a>';
    $estados = [];
    foreach (MOTOCLUB_ESTADOS as $e) {
        if (isset($conteo[$e])) {
            $estados[$e] = $conteo[$e];
        }
    }
    if (isset($conteo[RETO_SIN_ESTADO])) {
        $estados[RETO_SIN_ESTADO] = $conteo[RETO_SIN_ESTADO];
    }
    foreach ($estados as $clave => $n) {
        $clave = (string) $clave;
        $html .= '<a class="' . ($actual === $clave ? 'activo' : '') . '" href="' . e($enlace($clave)) . '"' . ($actual === $clave ? ' aria-current="true"' : '') . '>'
            . e(reto_estado_nombre($clave)) . ' (' . (int) $n . ')</a>';
    }
    return $html . '</nav>';
}

// ================================================================ mapa de la ruta

/** Paradas intermedias como máximo (Google Maps admite hasta 9 puntos intermedios). */
const RETO_PARADAS_MAX = 8;
/** Puntos del trazo guardado tras simplificar (se dibuja en el navegador). */
const RETO_RUTA_MAX_PUNTOS = 1500;
const RETO_GPX_MAX_BYTES = 5 * 1024 * 1024;
const RETO_GPX_MAX_PUNTOS = 200000;
/** «19.4326, -99.1332» al final del texto (al menos 3 decimales para no confundir números de una dirección). */
const RETO_COORDENADAS_PATRON = '/^(.*?)[\s,;:(\[]*(-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,3}\.\d{3,})[)\]]?\s*$/u';

/**
 * «Mirador (19.4326, -99.1332)», «19.4326,-99.1332» o solo «Monumento a la Revolución, CDMX».
 *
 * @return array{nombre:string,lat:?float,lng:?float}
 */
function reto_punto_parsear(string $texto): array
{
    $texto = trim($texto);
    if (preg_match(RETO_COORDENADAS_PATRON, $texto, $m)) {
        $lat = (float) $m[2];
        $lng = (float) $m[3];
        if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
            $nombre = trim($m[1], " \t,;:-–(");
            return ['nombre' => $nombre, 'lat' => round($lat, 6), 'lng' => round($lng, 6)];
        }
    }
    return ['nombre' => $texto, 'lat' => null, 'lng' => null];
}

/** Nombre para mostrar de un punto: su nombre o, si solo trae coordenadas, las coordenadas. */
function reto_punto_nombre(array $punto): string
{
    if ($punto['nombre'] !== '') {
        return $punto['nombre'];
    }
    return $punto['lat'] !== null ? sprintf('%.5f, %.5f', $punto['lat'], $punto['lng']) : '';
}

/** Normaliza las paradas capturadas (una por renglón). null = inválidas. */
function reto_paradas_validar(string $texto): ?string
{
    $lineas = array_values(array_filter(array_map('trim', explode("\n", str_replace(["\r\n", "\r"], "\n", $texto))), static fn (string $l): bool => $l !== ''));
    if (count($lineas) > RETO_PARADAS_MAX) {
        return null;
    }
    foreach ($lineas as $linea) {
        if (validar_linea($linea, 1, 160) === null) {
            return null;
        }
    }
    return implode("\n", $lineas);
}

/** @return list<array{nombre:string,lat:?float,lng:?float}> */
function reto_paradas(array $reto): array
{
    $texto = trim((string) ($reto['paradas'] ?? ''));
    return $texto === '' ? [] : array_map('reto_punto_parsear', explode("\n", $texto));
}

/** @return list<array{0:float,1:float}> trazo guardado (vacío si no hay o está dañado). */
function reto_trazo(array $reto): array
{
    $json = (string) ($reto['ruta_trazo'] ?? '');
    if ($json === '') {
        return [];
    }
    $datos = json_decode($json, true);
    if (!is_array($datos)) {
        return [];
    }
    $trazo = [];
    foreach ($datos as $p) {
        if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
            $trazo[] = [(float) $p[0], (float) $p[1]];
        }
    }
    return count($trazo) >= 2 ? $trazo : [];
}

/** Distancia en km de una lista de pares [lat, lng] (fórmula del semiverseno). */
function reto_distancia_km(array $puntos): float
{
    $total = 0.0;
    for ($i = 1, $n = count($puntos); $i < $n; $i++) {
        [$la1, $lo1] = $puntos[$i - 1];
        [$la2, $lo2] = $puntos[$i];
        $dLat = deg2rad($la2 - $la1);
        $dLng = deg2rad($lo2 - $lo1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin($dLng / 2) ** 2;
        $total += 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
    return $total;
}

/**
 * Reduce el trazo a lo más $maximo puntos conservando la forma (Douglas-Peucker iterativo,
 * con tolerancia creciente). Redondea a 5 decimales (~1 m).
 *
 * @param list<array{0:float,1:float}> $puntos
 * @return list<array{0:float,1:float}>
 */
function reto_ruta_simplificar(array $puntos, int $maximo = RETO_RUTA_MAX_PUNTOS): array
{
    $redondear = static fn (array $lista): array => array_map(static fn (array $p): array => [round($p[0], 5), round($p[1], 5)], $lista);
    $n = count($puntos);
    if ($n <= $maximo) {
        return $redondear($puntos);
    }
    $coseno = cos(deg2rad($puntos[intdiv($n, 2)][0]));
    $xy = array_map(static fn (array $p): array => [$p[1] * $coseno, $p[0]], $puntos);
    $tolerancia = 0.00002; // grados (~2 m)
    do {
        $conservar = array_fill(0, $n, false);
        $conservar[0] = $conservar[$n - 1] = true;
        $pila = [[0, $n - 1]];
        while ($pila !== []) {
            [$a, $b] = array_pop($pila);
            [$ax, $ay] = $xy[$a];
            [$bx, $by] = $xy[$b];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $largo = sqrt($dx * $dx + $dy * $dy);
            $mayor = 0.0;
            $indice = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                [$px, $py] = $xy[$i];
                $d = $largo > 0 ? abs($dy * $px - $dx * $py + $bx * $ay - $by * $ax) / $largo : sqrt(($px - $ax) ** 2 + ($py - $ay) ** 2);
                if ($d > $mayor) {
                    $mayor = $d;
                    $indice = $i;
                }
            }
            if ($indice > 0 && $mayor > $tolerancia) {
                $conservar[$indice] = true;
                $pila[] = [$a, $indice];
                $pila[] = [$indice, $b];
            }
        }
        $resultado = [];
        foreach ($conservar as $i => $si) {
            if ($si) {
                $resultado[] = $puntos[$i];
            }
        }
        $tolerancia *= 2;
    } while (count($resultado) > $maximo);
    return $redondear($resultado);
}

/**
 * Lee un GPX (trk/trkpt o rte/rtept; wpt como paradas). Sin DTD ni entidades ni red.
 *
 * @return array{ok:bool,error?:string,trazo?:list<array{0:float,1:float}>,paradas?:list<string>,km?:float}
 */
function reto_gpx_leer(string $xml): array
{
    $error = static fn (string $m): array => ['ok' => false, 'error' => $m];
    if ($xml === '' || strlen($xml) > RETO_GPX_MAX_BYTES) {
        return $error('El GPX está vacío o pesa más de 5 MB.');
    }
    if (preg_match('/<!(DOCTYPE|ENTITY)/i', $xml)) {
        return $error('El GPX no puede traer declaraciones DOCTYPE ni entidades.');
    }
    $dom = new DOMDocument();
    $previo = libxml_use_internal_errors(true);
    $leido = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    if (!$leido || $dom->documentElement === null || $dom->documentElement->localName !== 'gpx') {
        return $error('El archivo no es un GPX válido.');
    }
    $leer = static function (DOMNodeList $nodos) use (&$excedido): array {
        $puntos = [];
        foreach ($nodos as $nodo) {
            if (count($puntos) >= RETO_GPX_MAX_PUNTOS) {
                $excedido = true;
                break;
            }
            $lat = $nodo->getAttribute('lat');
            $lng = $nodo->getAttribute('lon');
            if (!is_numeric($lat) || !is_numeric($lng)) {
                continue;
            }
            $lat = (float) $lat;
            $lng = (float) $lng;
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                continue;
            }
            $ultimo = end($puntos);
            if ($ultimo === false || abs($ultimo[0] - $lat) > 0.000005 || abs($ultimo[1] - $lng) > 0.000005) {
                $puntos[] = [$lat, $lng];
            }
        }
        return $puntos;
    };
    $excedido = false;
    $trazo = $leer($dom->getElementsByTagNameNS('*', 'trkpt'));
    if (count($trazo) < 2) {
        $trazo = $leer($dom->getElementsByTagNameNS('*', 'rtept'));
    }
    if ($excedido) {
        return $error('El GPX trae más de ' . number_format(RETO_GPX_MAX_PUNTOS) . ' puntos.');
    }
    if (count($trazo) < 2) {
        return $error('El GPX no trae un trazo (trk o rte con al menos dos puntos).');
    }
    $paradas = [];
    foreach ($dom->getElementsByTagNameNS('*', 'wpt') as $wpt) {
        if (count($paradas) >= RETO_PARADAS_MAX) {
            break;
        }
        $lat = $wpt->getAttribute('lat');
        $lng = $wpt->getAttribute('lon');
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            continue;
        }
        $nombre = '';
        foreach ($wpt->childNodes as $hijo) {
            if ($hijo instanceof DOMElement && $hijo->localName === 'name') {
                $nombre = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $hijo->textContent) ?? '');
                break;
            }
        }
        $nombre = mb_substr(str_replace(['(', ')'], '', $nombre), 0, 120);
        $paradas[] = trim($nombre . ' (' . sprintf('%.5f, %.5f', (float) $lat, (float) $lng) . ')');
    }
    return ['ok' => true, 'trazo' => reto_ruta_simplificar($trazo), 'paradas' => $paradas, 'km' => reto_distancia_km($trazo)];
}

/**
 * GPX subido en el formulario. null = no se subió nada.
 *
 * @return array{ok:bool,error?:string,trazo?:array,paradas?:array,km?:float}|null
 */
function reto_gpx_desde_subida(mixed $archivo): ?array
{
    if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($archivo['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])) {
        return ['ok' => false, 'error' => 'No se pudo recibir el archivo GPX.'];
    }
    if ((int) ($archivo['size'] ?? 0) > RETO_GPX_MAX_BYTES) {
        return ['ok' => false, 'error' => 'El GPX pesa más de 5 MB.'];
    }
    $contenido = file_get_contents($archivo['tmp_name'], false, null, 0, RETO_GPX_MAX_BYTES + 1);
    return reto_gpx_leer($contenido === false ? '' : $contenido);
}

/** Punto de partida o llegada: coordenadas del texto, si no las del trazo, si no solo el texto. */
function reto_extremo(array $reto, string $campo): array
{
    $punto = reto_punto_parsear((string) $reto[$campo]);
    if ($punto['lat'] === null) {
        $trazo = reto_trazo($reto);
        if ($trazo !== []) {
            [$punto['lat'], $punto['lng']] = $campo === 'punto_partida' ? $trazo[0] : $trazo[count($trazo) - 1];
        }
    }
    return $punto;
}

/**
 * Liga de indicaciones de Google Maps (sin clave de API): abre la web o la app del celular.
 * Origen y destino de la partida y la llegada (o del trazo); intermedios de las paradas o,
 * si no hay, tres puntos del trazo para que siga el mismo camino.
 */
function reto_google_maps_url(array $reto): ?string
{
    $valor = static fn (array $p): string => $p['lat'] !== null ? sprintf('%.6f,%.6f', $p['lat'], $p['lng']) : $p['nombre'];
    $origen = $valor(reto_extremo($reto, 'punto_partida'));
    $destino = $valor(reto_extremo($reto, 'punto_llegada'));
    if ($destino === '') {
        [$origen, $destino] = ['', $origen];
    }
    if ($destino === '') {
        return null;
    }
    $intermedios = array_values(array_filter(array_map($valor, reto_paradas($reto)), static fn (string $v): bool => $v !== ''));
    $trazo = reto_trazo($reto);
    if ($intermedios === [] && count($trazo) > 4) {
        foreach ([1, 2, 3] as $cuarto) {
            [$lat, $lng] = $trazo[intdiv((count($trazo) - 1) * $cuarto, 4)];
            $intermedios[] = sprintf('%.6f,%.6f', $lat, $lng);
        }
    }
    $parametros = ['api' => '1'];
    if ($origen !== '') {
        $parametros['origin'] = $origen;
    }
    $parametros['destination'] = $destino;
    if ($intermedios !== []) {
        $parametros['waypoints'] = implode('|', array_slice($intermedios, 0, RETO_PARADAS_MAX));
    }
    $parametros['travelmode'] = 'driving';
    return 'https://www.google.com/maps/dir/?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Lo que dibuja app.js en el mapa: trazo y puntos con coordenadas. null = nada que dibujar.
 *
 * @return array{trazo:list<array{0:float,1:float}>,puntos:list<array{n:string,t:string,lat:float,lng:float}>}|null
 */
function reto_ruta_datos_mapa(array $reto): ?array
{
    $puntos = [];
    $agregar = static function (array $p, string $tipo, string $defecto) use (&$puntos): void {
        if ($p['lat'] !== null) {
            $puntos[] = ['n' => $p['nombre'] !== '' ? $p['nombre'] : $defecto, 't' => $tipo, 'lat' => $p['lat'], 'lng' => $p['lng']];
        }
    };
    $agregar(reto_extremo($reto, 'punto_partida'), 'partida', 'Partida');
    foreach (reto_paradas($reto) as $i => $p) {
        $agregar($p, 'parada', 'Parada ' . ($i + 1));
    }
    $agregar(reto_extremo($reto, 'punto_llegada'), 'llegada', 'Llegada');
    $trazo = reto_trazo($reto);
    return $trazo === [] && $puntos === [] ? null : ['trazo' => $trazo, 'puntos' => $puntos];
}

/** ¿La página debe cargar Leaflet? */
function reto_ruta_tiene_mapa(array $reto): bool
{
    return reto_ruta_datos_mapa($reto) !== null;
}

/** Sección «La ruta»: mapa libre, partida, paradas, llegada, distancia y botones. '' si no hay datos. */
function reto_ruta_html(array $reto): string
{
    $partida = reto_punto_parsear((string) $reto['punto_partida']);
    $llegada = reto_punto_parsear((string) $reto['punto_llegada']);
    $paradas = reto_paradas($reto);
    $mapa = reto_ruta_datos_mapa($reto);
    $google = reto_google_maps_url($reto);
    if ($mapa === null && $google === null && $paradas === [] && $reto['distancia_km'] === null && $reto['mapa_url'] === '') {
        return '';
    }
    $html = '<section class="bloque reto-ruta" aria-labelledby="t-ruta"><h2 id="t-ruta">La ruta</h2>';
    if ($mapa !== null) {
        $json = json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $html .= '<div class="reto-mapa" data-ruta-mapa="' . e((string) $json) . '" role="region" aria-label="Mapa de la ruta">'
            . '<p class="reto-mapa-sin-js texto-suave">El mapa necesita JavaScript. Usa el botón de Google Maps o la lista de puntos.</p></div>';
    }
    $html .= '<dl class="moto-datos reto-ruta-datos">';
    if (reto_punto_nombre($partida) !== '') {
        $html .= '<div><dt>Partida</dt><dd>' . e(reto_punto_nombre($partida)) . '</dd></div>';
    }
    if ($paradas !== []) {
        $html .= '<div class="reto-ruta-paradas"><dt>Paradas</dt><dd><ol>';
        foreach ($paradas as $p) {
            $html .= '<li>' . e(reto_punto_nombre($p)) . '</li>';
        }
        $html .= '</ol></dd></div>';
    }
    if (reto_punto_nombre($llegada) !== '') {
        $html .= '<div><dt>Llegada</dt><dd>' . e(reto_punto_nombre($llegada)) . '</dd></div>';
    }
    if ($reto['distancia_km'] !== null) {
        $html .= '<div><dt>Distancia</dt><dd>' . e(number_format((int) $reto['distancia_km'])) . ' km</dd></div>';
    }
    $html .= '</dl>';
    if ($google !== null || $reto['mapa_url'] !== '') {
        $html .= '<p class="reto-ruta-acciones">';
        if ($google !== null) {
            $html .= '<a class="boton boton-chico" href="' . e($google) . '" target="_blank" rel="noopener noreferrer nofollow">' . icono('ruta') . ' Navegar en Google Maps</a> ';
        }
        if ($reto['mapa_url'] !== '') {
            $html .= '<a class="boton boton-secundario boton-chico" href="' . e($reto['mapa_url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . icono('ubicacion') . ' Mapa del organizador</a>';
        }
        $html .= '</p>';
        if ($google !== null) {
            $html .= '<p class="ayuda">Google Maps abre la ruta en su app o en la web. Revisa el recorrido antes de salir: puede elegir otro camino entre los puntos.</p>';
        }
    }
    return $html . '</section>';
}

// ================================================================ participaciones

const RETO_PARTICIPACION_SELECT = 'SELECT p.*, m.nombre AS club_nombre, m.slug AS club_slug, m.logo AS club_logo,
        i.nombre AS integrante_nombre, i.apodo AS integrante_apodo, i.usuario_id AS integrante_usuario
    FROM reto_participaciones p
    JOIN motoclubs m ON m.id = p.motoclub_id AND m.eliminado = 0
    LEFT JOIN integrantes i ON i.id = p.integrante_id AND i.eliminado = 0';

/** Participación por id (administración: sin acotar al club). */
function reto_participacion_obtener(int $id): ?array
{
    $st = db()->prepare(RETO_PARTICIPACION_SELECT . ' WHERE p.id = ? AND p.eliminado = 0');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Participación por id Y club (IDOR). */
function reto_participacion_de_club(int $id, int $motoclubId): ?array
{
    $st = db()->prepare(RETO_PARTICIPACION_SELECT . ' WHERE p.id = ? AND p.motoclub_id = ? AND p.eliminado = 0');
    $st->execute([$id, $motoclubId]);
    return $st->fetch() ?: null;
}

/** Participación vigente en un reto: del integrante o, con $integranteId null, del club. */
function reto_participacion_en(int $retoId, int $motoclubId, ?int $integranteId): ?array
{
    $sql = RETO_PARTICIPACION_SELECT . ' WHERE p.reto_id = ? AND p.motoclub_id = ? AND p.eliminado = 0 AND p.integrante_id ' . ($integranteId === null ? 'IS NULL' : '= ?');
    $st = db()->prepare($sql);
    $st->execute($integranteId === null ? [$retoId, $motoclubId] : [$retoId, $motoclubId, $integranteId]);
    return $st->fetch() ?: null;
}

/** @return list<array> participaciones de un reto (administración), pendientes primero */
function reto_participaciones_de_reto(int $retoId, string $estatus = ''): array
{
    $sql = RETO_PARTICIPACION_SELECT . ' WHERE p.reto_id = ? AND p.eliminado = 0';
    $parametros = [$retoId];
    if (isset(RETO_PARTICIPACION_ESTATUS[$estatus])) {
        $sql .= ' AND p.estatus = ?';
        $parametros[] = $estatus;
    }
    $st = db()->prepare($sql . " ORDER BY FIELD(p.estatus, 'enviada', 'inscrito', 'rechazada', 'aprobada'), p.enviada_en, p.id");
    $st->execute($parametros);
    return $st->fetchAll();
}

/** @return list<array> participaciones del club en un reto (las de sus integrantes y la del club) */
function reto_participaciones_del_club(int $retoId, int $motoclubId): array
{
    $st = db()->prepare(RETO_PARTICIPACION_SELECT . ' WHERE p.reto_id = ? AND p.motoclub_id = ? AND p.eliminado = 0 ORDER BY p.estatus, i.nombre');
    $st->execute([$retoId, $motoclubId]);
    return $st->fetchAll();
}

/** «Inscrito», «En revisión»… como etiqueta. */
function reto_participacion_etiqueta(string $estatus): string
{
    $clase = ['inscrito' => '', 'enviada' => ' etiqueta-pendiente', 'aprobada' => ' etiqueta-activo', 'rechazada' => ' etiqueta-suspendido'][$estatus] ?? '';
    return '<span class="etiqueta' . $clase . '">' . e(RETO_PARTICIPACION_ESTATUS[$estatus] ?? $estatus) . '</span>';
}

/** Nombre a mostrar del participante (apodo o nombre; o el club). */
function reto_participante_nombre(array $p): string
{
    if ($p['integrante_id'] === null) {
        return (string) $p['club_nombre'];
    }
    return (string) (($p['integrante_apodo'] ?? '') !== '' ? $p['integrante_nombre'] . ' «' . $p['integrante_apodo'] . '»' : $p['integrante_nombre']);
}

/**
 * ¿Quién participa? Integrante: el propio (activo). Motoclub: el club, solo quien
 * gestiona integrantes. Club activo siempre.
 *
 * @return array{0:?array,1:?string} [integrante o null para el club, error]
 */
function reto_participante_de(array $actor, ?array $club, array $reto): array
{
    if (!Auth::tienePermiso('retos.participar')) {
        return [null, 'Tu rol no permite participar en eventos y retos.'];
    }
    if ($club === null) {
        return [null, 'Para participar debes pertenecer a un motoclub.'];
    }
    if ($club['estatus'] !== 'activo') {
        return [null, 'Tu motoclub no está activo.'];
    }
    if ($reto['modalidad'] === 'motoclub') {
        return Auth::tienePermiso('club.integrantes.gestionar') ? [null, null] : [null, 'En este reto participa el club: lo inscribe su administrador.'];
    }
    $integrante = emergencia_integrante_de_usuario((int) $actor['id'], (int) $club['id']);
    return $integrante !== null ? [$integrante, null] : [null, 'No apareces como integrante activo de tu club.'];
}

/** @return array{ok:bool,error?:string,id?:int} */
function reto_inscribir(array $actor, array $club, array $reto): array
{
    [$integrante, $error] = reto_participante_de($actor, $club, $reto);
    if ($error !== null) {
        return ['ok' => false, 'error' => $error];
    }
    if ($reto['estatus'] !== 'publicado' || (string) $reto['fin'] < date('Y-m-d H:i:s')) {
        return ['ok' => false, 'error' => 'Este evento o reto ya no admite inscripciones.'];
    }
    $integranteId = $integrante !== null ? (int) $integrante['id'] : null;
    if (reto_participacion_en((int) $reto['id'], (int) $club['id'], $integranteId) !== null) {
        return ['ok' => false, 'error' => $integranteId === null ? 'Tu club ya está inscrito.' : 'Ya estás inscrito.'];
    }
    try {
        db()->prepare('INSERT INTO reto_participaciones (reto_id, motoclub_id, integrante_id, usuario_creacion) VALUES (?, ?, ?, ?)')
            ->execute([$reto['id'], $club['id'], $integranteId, $actor['id']]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['ok' => false, 'error' => 'Ya hay una inscripción.'];
        }
        throw $e;
    }
    $id = (int) db()->lastInsertId();
    auditoria_registrar('reto_inscripcion', 'retos', (int) $reto['id'], null, ['participacion_id' => $id, 'motoclub_id' => (int) $club['id'], 'integrante_id' => $integranteId]);
    return ['ok' => true, 'id' => $id];
}

/** ¿Puede el actor actuar sobre esta participación de su club? null = sí. */
function reto_puede_actuar(array $actor, array $participacion): ?string
{
    if ($participacion['integrante_id'] === null) {
        return Auth::tienePermiso('club.integrantes.gestionar') ? null : 'Solo el administrador del club gestiona la participación del club.';
    }
    return (int) ($participacion['integrante_usuario'] ?? 0) === (int) $actor['id'] ? null : 'Esta participación no es tuya.';
}

/** @return array{0:?array,1:?string} */
function reto_evidencia_validar(array $entrada): array
{
    $comentario = is_string($entrada['comentario'] ?? null) ? trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], $entrada['comentario'])) : '';
    $km = is_string($entrada['kilometros'] ?? null) ? str_replace([',', ' ', '.'], '', trim($entrada['kilometros'])) : '';
    $d = [
        'comentario' => validar_texto($comentario, 0, 2000),
        'kilometros' => $km === '' ? null : (validar_entero($km, 1, 20000) ?? false),
    ];
    $error = match (true) {
        $d['comentario'] === null => 'El relato admite hasta 2000 caracteres.',
        $d['kilometros'] === false => 'Los kilómetros deben estar entre 1 y 20,000.',
        default => null,
    };
    return $error === null ? [$d, null] : [null, $error];
}

/**
 * Envía (o corrige) la evidencia. Solo dentro del periodo del reto y mientras no esté
 * aprobada. $foto: elemento de $_FILES o una ruta (pruebas) con ['ruta' => …, 'size' => …].
 */
function reto_enviar_evidencia(array $actor, array $club, array $participacion, array $datos, mixed $foto = null): ?string
{
    $reto = reto_obtener((int) $participacion['reto_id']);
    if ($reto === null) {
        return 'El evento o reto no existe.';
    }
    if (($error = reto_puede_actuar($actor, $participacion)) !== null) {
        return $error;
    }
    $ahora = date('Y-m-d H:i:s');
    if ($reto['estatus'] !== 'publicado' || (string) $reto['fin'] < $ahora) {
        return 'El periodo para enviar evidencias ya terminó.';
    }
    if ((string) $reto['inicio'] > $ahora) {
        return 'Podrás enviar tu evidencia a partir del ' . reto_periodo(['inicio' => $reto['inicio'], 'fin' => $reto['inicio']]) . '.';
    }
    if ($participacion['estatus'] === 'aprobada') {
        return 'Esta participación ya fue aprobada.';
    }
    $esRuta = is_array($foto) && isset($foto['ruta']);
    $haySubida = is_array($foto) && !$esRuta && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (($esRuta || $haySubida) && !cifrado_disponible()) {
        return 'El portal no tiene configurada la clave de cifrado (APP_CLAVE): no se pueden guardar fotos.';
    }
    if ($datos['comentario'] === '' && $datos['kilometros'] === null && !$esRuta && !$haySubida && !$participacion['evidencia']) {
        return 'Agrega tu evidencia: foto, relato o kilómetros.';
    }

    $nueva = null;
    $r = null;
    if ($esRuta) {
        $r = moto_foto_cifrar((string) $foto['ruta'], (int) $foto['size']);
    } elseif ($haySubida) {
        $tmp = (string) ($foto['tmp_name'] ?? '');
        $errorSubida = archivo_error_subida($foto['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorSubida === null && ($tmp === '' || !is_uploaded_file($tmp))) {
            $errorSubida = 'Subida no válida.';
        }
        $r = $errorSubida === null ? moto_foto_cifrar($tmp, (int) ($foto['size'] ?? 0)) : ['ok' => false, 'error' => $errorSubida];
    }
    if ($r !== null) {
        if (!$r['ok']) {
            return 'Foto: ' . $r['error'];
        }
        $nueva = $r['archivo'];
    }
    if ((int) $reto['requiere_foto'] === 1 && $nueva === null && !$participacion['evidencia']) {
        return 'Este reto pide una foto como evidencia.';
    }

    $sql = "UPDATE reto_participaciones SET estatus = 'enviada', comentario = ?, kilometros = ?, enviada_en = NOW(), revision_nota = '',"
        . ($nueva !== null ? ' evidencia = ?,' : '') . ' usuario_modificacion = ?, fecha_modificacion = NOW()
        WHERE id = ? AND motoclub_id = ? AND eliminado = 0 AND estatus <> \'aprobada\'';
    $parametros = [$datos['comentario'] === '' ? null : $datos['comentario'], $datos['kilometros']];
    if ($nueva !== null) {
        $parametros[] = $nueva;
    }
    array_push($parametros, $actor['id'], $participacion['id'], $club['id']);
    db()->prepare($sql)->execute($parametros);
    if ($nueva !== null && $participacion['evidencia']) {
        moto_foto_borrar((string) $participacion['evidencia']);
    }
    auditoria_registrar('reto_evidencia', 'retos', (int) $reto['id'], null, ['participacion_id' => (int) $participacion['id'], 'foto' => $nueva !== null]);
    return null;
}

/** Retirarse (borrado lógico) mientras no esté aprobada. La foto se borra del disco. */
function reto_retirar(array $actor, array $club, array $participacion): ?string
{
    if (($error = reto_puede_actuar($actor, $participacion)) !== null) {
        return $error;
    }
    if ($participacion['estatus'] === 'aprobada') {
        return 'La participación ya fue aprobada: no se puede retirar.';
    }
    db()->prepare('UPDATE reto_participaciones SET eliminado = 1, evidencia = NULL, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND motoclub_id = ?')
        ->execute([$actor['id'], $participacion['id'], $club['id']]);
    if ($participacion['evidencia']) {
        moto_foto_borrar((string) $participacion['evidencia']);
    }
    auditoria_registrar('reto_retiro', 'retos', (int) $participacion['reto_id'], null, ['participacion_id' => (int) $participacion['id']]);
    return null;
}

/**
 * La administración aprueba (desde inscrito, enviada o rechazada: también sirve para
 * pasar lista en un evento) o rechaza (desde enviada o aprobada: si estaba aprobada se
 * revoca el parche). Todo en una transacción.
 */
function reto_revisar(array $actor, int $participacionId, bool $aprobar, string $nota): ?string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM reto_participaciones WHERE id = ? AND eliminado = 0 FOR UPDATE');
        $st->execute([$participacionId]);
        $p = $st->fetch();
        $reto = $p ? reto_obtener((int) $p['reto_id']) : null;
        $error = match (true) {
            !$p || $reto === null => 'La participación no existe.',
            $aprobar && !in_array($p['estatus'], ['inscrito', 'enviada', 'rechazada'], true) => 'La participación ya está aprobada.',
            !$aprobar && !in_array($p['estatus'], ['enviada', 'aprobada'], true) => 'Solo se rechazan evidencias enviadas o participaciones aprobadas.',
            !$aprobar && $nota === '' => 'Escribe el motivo del rechazo.',
            default => null,
        };
        if ($error !== null) {
            $pdo->rollBack();
            return $error;
        }
        $pdo->prepare('UPDATE reto_participaciones SET estatus = ?, revision_nota = ?, revisada_por = ?, revisada_en = NOW(), usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ?')
            ->execute([$aprobar ? 'aprobada' : 'rechazada', $nota, $actor['id'], $actor['id'], $participacionId]);
        $otorgada = false;
        if ($aprobar && $reto['insignia_id'] !== null) {
            // Una por participación: si se había revocado, se reactiva.
            $pdo->prepare('INSERT INTO insignias_otorgadas (insignia_id, motoclub_id, integrante_id, reto_id, participacion_id, usuario_creacion)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE eliminado = 0, insignia_id = VALUES(insignia_id), otorgada_en = NOW(), usuario_creacion = VALUES(usuario_creacion),
                    usuario_modificacion = NULL, fecha_modificacion = NULL')
                ->execute([$reto['insignia_id'], $p['motoclub_id'], $p['integrante_id'], $p['reto_id'], $participacionId, $actor['id']]);
            $otorgada = true;
        } elseif (!$aprobar && $p['estatus'] === 'aprobada') {
            $pdo->prepare('UPDATE insignias_otorgadas SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE participacion_id = ? AND eliminado = 0')
                ->execute([$actor['id'], $participacionId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    auditoria_registrar($aprobar ? 'reto_aprobado' : 'reto_rechazado', 'retos', (int) $p['reto_id'], ['estatus' => $p['estatus']],
        ['participacion_id' => $participacionId, 'estatus' => $aprobar ? 'aprobada' : 'rechazada', 'insignia' => $otorgada, 'nota' => $nota]);
    return null;
}

/** Contenido descifrado de la foto de evidencia, o null. */
function reto_evidencia_contenido(array $participacion): ?string
{
    $ruta = $participacion['evidencia'] ? expediente_archivo_ruta((string) $participacion['evidencia']) : null;
    return $ruta !== null ? cifrado_descifrar((string) file_get_contents($ruta)) : null;
}

// ================================================================ vitrina

const INSIGNIA_OTORGADA_SELECT = 'SELECT o.id, o.otorgada_en, o.integrante_id, o.motoclub_id, o.reto_id,
        i.id AS insignia_id, i.nombre, i.descripcion, i.clase, i.forma, i.color, i.icono, i.imagen,
        r.titulo AS reto_titulo, r.tipo AS reto_tipo
    FROM insignias_otorgadas o
    JOIN insignias i ON i.id = o.insignia_id
    LEFT JOIN retos r ON r.id = o.reto_id AND r.eliminado = 0';

/** @return list<array> parches del integrante */
function insignia_de_integrante(int $integranteId): array
{
    $st = db()->prepare(INSIGNIA_OTORGADA_SELECT . ' WHERE o.integrante_id = ? AND o.eliminado = 0 ORDER BY o.otorgada_en DESC');
    $st->execute([$integranteId]);
    return $st->fetchAll();
}

/** @return list<array> parches que ganó el club como club (modalidad motoclub) */
function insignia_de_club(int $motoclubId): array
{
    $st = db()->prepare(INSIGNIA_OTORGADA_SELECT . ' WHERE o.motoclub_id = ? AND o.integrante_id IS NULL AND o.eliminado = 0 ORDER BY o.otorgada_en DESC');
    $st->execute([$motoclubId]);
    return $st->fetchAll();
}

/**
 * Parches que ganaron los integrantes del club, agrupados por parche (sin nombres).
 *
 * @return list<array> fila de insignia + 'veces'
 */
function insignia_de_integrantes_del_club(int $motoclubId): array
{
    $st = db()->prepare('SELECT i.id AS insignia_id, i.nombre, i.descripcion, i.clase, i.forma, i.color, i.icono, i.imagen, COUNT(*) AS veces, MAX(o.otorgada_en) AS ultima
        FROM insignias_otorgadas o JOIN insignias i ON i.id = o.insignia_id
        WHERE o.motoclub_id = ? AND o.integrante_id IS NOT NULL AND o.eliminado = 0
        GROUP BY i.id, i.nombre, i.descripcion, i.clase, i.forma, i.color, i.icono, i.imagen ORDER BY ultima DESC');
    $st->execute([$motoclubId]);
    return $st->fetchAll();
}

/**
 * Integrantes activos del club con cuántos parches tienen (tabla interna del club).
 *
 * @return list<array{id:int,nombre:string,apodo:string,parches:int}>
 */
function insignia_tabla_integrantes(int $motoclubId, int $limite = 10): array
{
    $st = db()->prepare("SELECT n.id, n.nombre, n.apodo, COUNT(o.id) AS parches
        FROM integrantes n JOIN insignias_otorgadas o ON o.integrante_id = n.id AND o.eliminado = 0
        WHERE n.motoclub_id = ? AND n.eliminado = 0 AND n.estatus = 'activo'
        GROUP BY n.id, n.nombre, n.apodo ORDER BY parches DESC, n.nombre LIMIT " . max(1, min(50, $limite)));
    $st->execute([$motoclubId]);
    return $st->fetchAll();
}

/**
 * Tabla pública de clubes activos: parches del club + de sus integrantes.
 *
 * @return list<array{id:int,nombre:string,slug:string,logo:?string,del_club:int,de_integrantes:int,total:int}>
 */
function insignia_tabla_clubes(int $limite = 10): array
{
    $st = db()->query("SELECT m.id, m.nombre, m.slug, m.logo,
            SUM(o.integrante_id IS NULL) AS del_club, SUM(o.integrante_id IS NOT NULL) AS de_integrantes, COUNT(*) AS total
        FROM insignias_otorgadas o JOIN motoclubs m ON m.id = o.motoclub_id AND m.eliminado = 0 AND m.estatus = 'activo'
        WHERE o.eliminado = 0
        GROUP BY m.id, m.nombre, m.slug, m.logo ORDER BY total DESC, del_club DESC, m.nombre LIMIT " . max(1, min(100, $limite)));
    return $st->fetchAll();
}

/** @return list<array> clubes cuyos integrantes o el propio club ganaron el parche de un reto (público, sin nombres de personas) */
function reto_ganadores_por_club(int $retoId): array
{
    $st = db()->prepare("SELECT m.id, m.nombre, m.slug, m.logo, SUM(p.integrante_id IS NULL) AS como_club, SUM(p.integrante_id IS NOT NULL) AS integrantes
        FROM reto_participaciones p JOIN motoclubs m ON m.id = p.motoclub_id AND m.eliminado = 0 AND m.estatus = 'activo'
        WHERE p.reto_id = ? AND p.eliminado = 0 AND p.estatus = 'aprobada'
        GROUP BY m.id, m.nombre, m.slug, m.logo ORDER BY integrantes DESC, m.nombre");
    $st->execute([$retoId]);
    return $st->fetchAll();
}

/**
 * Participaciones que ve el usuario en su club: la suya y las del club (una por reto,
 * porque cada reto tiene una sola modalidad).
 *
 * @return array<int,array> reto_id => participación
 */
function reto_participaciones_vistas(int $motoclubId, ?int $integranteId): array
{
    $st = db()->prepare('SELECT * FROM reto_participaciones WHERE motoclub_id = ? AND eliminado = 0 AND (integrante_id IS NULL OR integrante_id = ?)');
    $st->execute([$motoclubId, $integranteId ?? 0]);
    $mapa = [];
    foreach ($st->fetchAll() as $p) {
        $mapa[(int) $p['reto_id']] = $p;
    }
    return $mapa;
}
