<?php
declare(strict_types=1);

/*
 * Repositorio de imágenes y documentos PÚBLICOS del portal (tabla `archivos`).
 * Los archivos viven en assets/uploads/ con nombre hash; aquí se guardan sus
 * metadatos. Nada de datos personales ni médicos: todo lo que se sube es público.
 */

const REPOSITORIO_MAX_BYTES = 10 * 1024 * 1024;
const REPOSITORIO_MAX_ARCHIVOS = 10;        // por envío
const REPOSITORIO_MAX_ENTRADA = 8000;       // px por lado de la imagen original
const REPOSITORIO_LADO_MAXIMO = 2560;       // px del lado mayor tras recodificar
const REPOSITORIO_MIMES = ARCHIVOS_IMAGENES + ARCHIVOS_DOCUMENTOS;
const REPOSITORIO_TIPOS = ['imagen', 'documento'];

/** Extensiones para el atributo accept del formulario. */
function repositorio_accept(): string
{
    return implode(',', array_map(static fn (string $x): string => '.' . $x, array_unique(array_merge(['jpeg'], array_values(REPOSITORIO_MIMES)))));
}

/** Nombre original seguro para mostrar y descargar (sin rutas ni caracteres raros). */
function repositorio_nombre_original_limpio(string $nombre): string
{
    // Algunos clientes envían el nombre en Windows-1252/Latin-1: se pasa a UTF-8 primero.
    if (!mb_check_encoding($nombre, 'UTF-8')) {
        $nombre = mb_convert_encoding($nombre, 'UTF-8', 'Windows-1252');
    }
    $nombre = str_replace('\\', '/', $nombre);
    $nombre = (string) substr($nombre, (int) strrpos('/' . $nombre, '/'));   // basename() sin depender del locale
    $nombre = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', $nombre) ?? '';
    $nombre = trim($nombre, " .\t");
    $nombre = mb_substr($nombre, -200);
    return $nombre === '' ? 'archivo' : $nombre;
}

/** Título por defecto a partir del nombre original. */
function repositorio_titulo_desde_nombre(string $nombreOriginal): string
{
    $titulo = (string) pathinfo($nombreOriginal, PATHINFO_FILENAME);
    $titulo = trim(preg_replace('/[\s_\-]+/u', ' ', $titulo) ?? '');
    return mb_substr($titulo === '' ? 'Archivo' : $titulo, 0, 150);
}

/** Tamaño legible: 734 B, 12.4 KB, 3.1 MB. */
function repositorio_formato_tamano(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / 1048576, 1) . ' MB';
}

/**
 * Registra en BD un archivo ya procesado por archivo_procesar(). Si ya existe
 * otro idéntico (mismo sha256) borra el nuevo del disco y avisa.
 *
 * @return array{ok:bool,id?:int,error?:string,duplicado?:int}
 */
function repositorio_registrar(array $procesado, string $nombreOriginal, int $actorId, string $titulo = '', string $descripcion = ''): array
{
    if (!($procesado['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($procesado['error'] ?? 'Archivo no válido.')];
    }
    $nombreOriginal = repositorio_nombre_original_limpio($nombreOriginal);
    $existente = db()->prepare('SELECT id, titulo FROM archivos WHERE sha256 = ? AND eliminado = 0 LIMIT 1');
    $existente->execute([$procesado['sha256']]);
    $duplicado = $existente->fetch();
    if ($duplicado) {
        archivo_borrar((string) $procesado['nombre']);
        return ['ok' => false, 'duplicado' => (int) $duplicado['id'], 'error' => 'Ya existe en el repositorio como «' . $duplicado['titulo'] . '».'];
    }
    $titulo = $titulo !== '' ? mb_substr($titulo, 0, 150) : repositorio_titulo_desde_nombre($nombreOriginal);
    try {
        db()->prepare('INSERT INTO archivos (titulo, descripcion, tipo, nombre_archivo, nombre_original, mime, extension, tamano, ancho, alto, sha256, usuario_creacion)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $titulo,
                mb_substr($descripcion, 0, 500),
                $procesado['tipo'],
                $procesado['nombre'],
                $nombreOriginal,
                $procesado['mime'],
                $procesado['extension'],
                $procesado['tamano'],
                $procesado['ancho'],
                $procesado['alto'],
                $procesado['sha256'],
                $actorId ?: null,
            ]);
    } catch (Throwable $e) {
        archivo_borrar((string) $procesado['nombre']);
        throw $e;
    }
    return ['ok' => true, 'id' => (int) db()->lastInsertId()];
}

/** Procesa un elemento de $_FILES y lo registra. */
function repositorio_subir(array $archivo, int $actorId, string $titulo = '', string $descripcion = ''): array
{
    $procesado = archivo_guardar_subida($archivo, REPOSITORIO_MIMES, REPOSITORIO_MAX_BYTES, [
        'max_entrada' => REPOSITORIO_MAX_ENTRADA,
        'lado_maximo' => REPOSITORIO_LADO_MAXIMO,
    ]);
    $original = is_string($archivo['name'] ?? null) ? $archivo['name'] : 'archivo';
    return repositorio_registrar($procesado, $original, $actorId, $titulo, $descripcion);
}

/**
 * Convierte el $_FILES['campo'] de un input multiple en una lista de archivos.
 *
 * @return list<array{name:mixed,type:mixed,tmp_name:mixed,error:mixed,size:mixed}>
 */
function repositorio_normalizar_files(mixed $campo): array
{
    if (!is_array($campo) || !isset($campo['error'])) {
        return [];
    }
    if (!is_array($campo['error'])) {
        return [$campo];
    }
    $lista = [];
    foreach (array_keys($campo['error']) as $i) {
        $lista[] = [
            'name' => $campo['name'][$i] ?? '',
            'type' => $campo['type'][$i] ?? '',
            'tmp_name' => $campo['tmp_name'][$i] ?? '',
            'error' => $campo['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $campo['size'][$i] ?? 0,
        ];
    }
    return array_values(array_filter($lista, static fn (array $a): bool => $a['error'] !== UPLOAD_ERR_NO_FILE));
}

/**
 * @param array{q?:string,tipo?:string} $filtros
 * @return array{filas:list<array<string,mixed>>,total:int}
 */
function repositorio_listar(array $filtros, int $pagina = 1, int $porPagina = 24): array
{
    $donde = ['a.eliminado = 0'];
    $parametros = [];
    $q = trim((string) ($filtros['q'] ?? ''));
    if ($q !== '') {
        $donde[] = '(a.titulo LIKE ? OR a.nombre_original LIKE ? OR a.descripcion LIKE ?)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($parametros, $like, $like, $like);
    }
    $tipo = (string) ($filtros['tipo'] ?? '');
    if (in_array($tipo, REPOSITORIO_TIPOS, true)) {
        $donde[] = 'a.tipo = ?';
        $parametros[] = $tipo;
    }
    $where = implode(' AND ', $donde);
    $total = db()->prepare("SELECT COUNT(*) FROM archivos a WHERE {$where}");
    $total->execute($parametros);
    $desplazamiento = (max(1, $pagina) - 1) * $porPagina;
    $consulta = db()->prepare("SELECT a.*, u.nombre AS usuario_nombre
                                 FROM archivos a LEFT JOIN usuarios u ON u.id = a.usuario_creacion
                                WHERE {$where}
                                ORDER BY a.fecha_creacion DESC, a.id DESC
                                LIMIT " . (int) $porPagina . ' OFFSET ' . (int) $desplazamiento);
    $consulta->execute($parametros);
    return ['filas' => $consulta->fetchAll(), 'total' => (int) $total->fetchColumn()];
}

function repositorio_obtener(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    $consulta = db()->prepare('SELECT * FROM archivos WHERE id = ? AND eliminado = 0');
    $consulta->execute([$id]);
    $fila = $consulta->fetch();
    return $fila ?: null;
}

/** Totales para el encabezado del repositorio. */
function repositorio_resumen(): array
{
    $fila = db()->query("SELECT COUNT(*) AS total, COALESCE(SUM(tamano), 0) AS bytes,
                                SUM(tipo = 'imagen') AS imagenes, SUM(tipo = 'documento') AS documentos
                           FROM archivos WHERE eliminado = 0")->fetch();
    return [
        'total' => (int) ($fila['total'] ?? 0),
        'bytes' => (int) ($fila['bytes'] ?? 0),
        'imagenes' => (int) ($fila['imagenes'] ?? 0),
        'documentos' => (int) ($fila['documentos'] ?? 0),
    ];
}

function repositorio_editar(int $id, string $titulo, string $descripcion, int $actorId): bool
{
    $consulta = db()->prepare('UPDATE archivos SET titulo = ?, descripcion = ?, usuario_modificacion = ?, fecha_modificacion = NOW()
                                WHERE id = ? AND eliminado = 0');
    $consulta->execute([$titulo, $descripcion, $actorId, $id]);
    return $consulta->rowCount() === 1 || repositorio_obtener($id) !== null;
}

/** Borrado lógico del registro y borrado físico del archivo. */
function repositorio_eliminar(int $id, int $actorId): bool
{
    $fila = repositorio_obtener($id);
    if ($fila === null) {
        return false;
    }
    $consulta = db()->prepare('UPDATE archivos SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0');
    $consulta->execute([$actorId, $id]);
    if ($consulta->rowCount() !== 1) {
        return false;
    }
    archivo_borrar((string) $fila['nombre_archivo']);
    return true;
}

/**
 * URL pública relativa. Imágenes: directa en assets/uploads (para <img>).
 * Documentos: archivo.php?id=N, que entrega el nombre original al descargar.
 */
function repositorio_url(array $fila): string
{
    return $fila['tipo'] === 'imagen'
        ? archivo_url((string) $fila['nombre_archivo'])
        : url('archivo.php?id=' . (int) $fila['id']);
}

/** URL absoluta para copiar y usar fuera del portal (correos, redes, etc.). */
function repositorio_url_absoluta(array $fila): string
{
    return $fila['tipo'] === 'imagen'
        ? url_absoluta('assets/uploads/' . $fila['nombre_archivo'])
        : url_absoluta('archivo.php?id=' . (int) $fila['id']);
}

/** Datos de auditoría (sin rutas internas). */
function repositorio_para_auditoria(?array $fila): ?array
{
    if ($fila === null) {
        return null;
    }
    return array_intersect_key($fila, array_flip(['id', 'titulo', 'descripcion', 'tipo', 'nombre_original', 'mime', 'tamano', 'sha256']));
}

/**
 * Imagen de portada del inicio (configuración portal.portada = id de una imagen del repositorio).
 * null si no hay, si se eliminó o si no es imagen: la portada usa entonces su ilustración.
 */
function repositorio_portada(): ?array
{
    $id = (int) configuracion_valor_seguro('portal.portada');
    if ($id < 1) {
        return null;
    }
    try {
        $fila = repositorio_obtener($id);
    } catch (Throwable) {
        return null;
    }
    return ($fila !== null && $fila['tipo'] === 'imagen') ? $fila : null;
}
