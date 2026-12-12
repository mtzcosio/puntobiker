<?php
declare(strict_types=1);

/*
 * Subidas seguras: tipo real con finfo, lista blanca de MIME, tamaño máximo,
 * nombre aleatorio (hash) y recodificación de imágenes con GD.
 * Documentos (repositorio): PDF, Office (validando su estructura ZIP) y CSV.
 */

define('ARCHIVOS_DIR', RAIZ . '/assets/uploads');

/** MIME permitido => extensión */
const ARCHIVOS_IMAGENES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

/** Documentos permitidos en el repositorio. MIME => extensión */
const ARCHIVOS_DOCUMENTOS = [
    'application/pdf' => 'pdf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    'text/csv' => 'csv',
];

/** Parte obligatoria dentro del ZIP de cada formato Office. */
const ARCHIVOS_OFFICE_PARTES = [
    'docx' => 'word/document.xml',
    'xlsx' => 'xl/workbook.xml',
    'pptx' => 'ppt/presentation.xml',
];

const ARCHIVOS_MAX_BYTES = 2 * 1024 * 1024;
const ARCHIVOS_MAX_PIXELES = 4000;

/** Tipo real del archivo (no el que dice el navegador). */
function archivo_mime_real(string $ruta): ?string
{
    if (!is_file($ruta)) {
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($ruta);
    return is_string($mime) ? $mime : null;
}

/** ¿Nombre generado por el sistema? 32 hex + extensión de la lista blanca. */
function archivo_nombre_valido(string $nombre): bool
{
    return (bool) preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|pdf|docx|xlsx|pptx|csv)$/', $nombre);
}

/** Extensión (minúsculas) del nombre que trae el usuario. Solo informativa. */
function archivo_extension_original(string $nombreOriginal): string
{
    return strtolower((string) pathinfo($nombreOriginal, PATHINFO_EXTENSION));
}

/** ¿Es un Office Open XML real del formato indicado? (ZIP con su estructura) */
function archivo_es_office(string $ruta, string $extension): bool
{
    if (!isset(ARCHIVOS_OFFICE_PARTES[$extension]) || !class_exists('ZipArchive')) {
        return false;
    }
    $zip = new ZipArchive();
    if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
        return false;
    }
    $ok = $zip->locateName('[Content_Types].xml') !== false
        && $zip->locateName(ARCHIVOS_OFFICE_PARTES[$extension]) !== false;
    // Sin macros ni binarios incrustados ejecutables.
    for ($i = 0; $ok && $i < $zip->numFiles; $i++) {
        $nombre = strtolower((string) $zip->getNameIndex($i));
        if (str_ends_with($nombre, 'vbaproject.bin') || str_contains($nombre, '..')) {
            $ok = false;
        }
    }
    $zip->close();
    return $ok;
}

/**
 * Corrige el MIME que da finfo para formatos que detecta de forma genérica.
 * Office: finfo puede decir application/zip u octet-stream; se acepta solo si
 * la extensión original es de Office y la estructura interna lo confirma.
 * CSV: finfo dice text/plain; se acepta solo con extensión .csv y sin binarios.
 */
function archivo_mime_ajustado(string $ruta, string $mime, string $nombreOriginal): string
{
    $extension = archivo_extension_original($nombreOriginal);
    $officePorExtension = array_search($extension, ARCHIVOS_DOCUMENTOS, true);
    if (isset(ARCHIVOS_OFFICE_PARTES[$extension]) && in_array($mime, ['application/zip', 'application/octet-stream', $officePorExtension], true)) {
        return archivo_es_office($ruta, $extension) ? (string) $officePorExtension : 'application/x-invalido';
    }
    if (in_array(ARCHIVOS_DOCUMENTOS[$mime] ?? '', ['docx', 'xlsx', 'pptx'], true)) {
        // finfo dice Office pero la extensión no coincide: se valida con la del MIME.
        return archivo_es_office($ruta, ARCHIVOS_DOCUMENTOS[$mime]) ? $mime : 'application/x-invalido';
    }
    if ($extension === 'csv' && in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true)) {
        $muestra = (string) file_get_contents($ruta, false, null, 0, 65536);
        // Texto sin bytes nulos (UTF-8 o Latin-1 de Excel; ambos se aceptan).
        return str_contains($muestra, "\0") ? 'application/x-invalido' : 'text/csv';
    }
    return $mime;
}

/**
 * Valida y procesa un archivo ya en disco. Devuelve ['ok'=>true,'nombre'=>...,
 * 'mime','extension','tipo','tamano','ancho','alto','sha256'] o
 * ['ok'=>false,'error'=>...]. Se separa de la subida para poder probarlo.
 *
 * @param array<string,string> $mimesPermitidos  MIME => extensión
 * @param array{nombre_original?:string,max_entrada?:int,lado_maximo?:int,directorio?:string} $opciones
 *        max_entrada: px máximos por lado de la imagen original (defecto ARCHIVOS_MAX_PIXELES)
 *        lado_maximo: si > 0, la imagen se reduce para que su lado mayor no lo exceda
 *        directorio: carpeta de destino (defecto ARCHIVOS_DIR, la pública). Los expedientes
 *        usan una carpeta privada de storage/.
 */
function archivo_procesar(string $rutaOrigen, int $tamano, array $mimesPermitidos = ARCHIVOS_IMAGENES, int $maxBytes = ARCHIVOS_MAX_BYTES, array $opciones = []): array
{
    if ($tamano <= 0 || $tamano > $maxBytes || filesize($rutaOrigen) > $maxBytes) {
        return ['ok' => false, 'error' => 'El archivo supera el tamaño máximo de ' . round($maxBytes / 1048576, 1) . ' MB.'];
    }
    $mime = archivo_mime_real($rutaOrigen);
    if ($mime !== null) {
        $mime = archivo_mime_ajustado($rutaOrigen, $mime, (string) ($opciones['nombre_original'] ?? ''));
    }
    if ($mime === null || !isset($mimesPermitidos[$mime])) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];
    }
    $extension = $mimesPermitidos[$mime];
    $nombre = bin2hex(random_bytes(16)) . '.' . $extension;
    $directorio = (string) ($opciones['directorio'] ?? ARCHIVOS_DIR);
    $destino = $directorio . '/' . $nombre;
    if (!is_dir($directorio)) {
        mkdir($directorio, 0755, true);
    }

    $esImagen = isset(ARCHIVOS_IMAGENES[$mime]);
    if ($esImagen) {
        $error = archivo_recodificar_imagen(
            $rutaOrigen,
            $mime,
            $destino,
            (int) ($opciones['max_entrada'] ?? ARCHIVOS_MAX_PIXELES),
            (int) ($opciones['lado_maximo'] ?? 0)
        );
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }
    } elseif (!copy($rutaOrigen, $destino)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo.'];
    }
    @chmod($destino, 0644);
    clearstatcache(true, $destino);
    $dimensiones = $esImagen ? @getimagesize($destino) : false;
    return [
        'ok' => true,
        'nombre' => $nombre,
        'mime' => $mime,
        'extension' => $extension,
        'tipo' => $esImagen ? 'imagen' : 'documento',
        'tamano' => (int) filesize($destino),
        'ancho' => $dimensiones ? (int) $dimensiones[0] : null,
        'alto' => $dimensiones ? (int) $dimensiones[1] : null,
        'sha256' => (string) hash_file('sha256', $destino),
    ];
}

/**
 * Vuelve a codificar la imagen con GD: elimina metadatos y contenido incrustado.
 * Respeta la orientación EXIF de las fotos y, si $ladoMaximo > 0, la reduce.
 */
function archivo_recodificar_imagen(string $origen, string $mime, string $destino, int $maxEntrada = ARCHIVOS_MAX_PIXELES, int $ladoMaximo = 0): ?string
{
    if (!extension_loaded('gd')) {
        return 'El servidor no tiene la extensión GD; no se pueden procesar imágenes.';
    }
    $info = @getimagesize($origen);
    if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > $maxEntrada || $info[1] > $maxEntrada) {
        return 'La imagen no es válida o es demasiado grande (máx. ' . $maxEntrada . ' px por lado).';
    }
    $datos = file_get_contents($origen);
    $imagen = $datos === false ? false : @imagecreatefromstring($datos);
    unset($datos);
    if ($imagen === false) {
        return 'La imagen no es válida.';
    }

    // Orientación EXIF (fotos de celular).
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($origen);
        $rotacion = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($rotacion !== 0) {
            $girada = imagerotate($imagen, $rotacion, 0);
            if ($girada !== false) {
                $imagen = null; // imagedestroy() es innecesario desde PHP 8 y obsoleto en 8.5
                $imagen = $girada;
            }
        }
    }

    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    if ($ladoMaximo > 0 && max($ancho, $alto) > $ladoMaximo) {
        $factor = $ladoMaximo / max($ancho, $alto);
        $nuevoAncho = max(1, (int) round($ancho * $factor));
        $nuevoAlto = max(1, (int) round($alto * $factor));
        $reducida = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        if ($mime !== 'image/jpeg') {
            imagealphablending($reducida, false);
            imagesavealpha($reducida, true);
            imagefill($reducida, 0, 0, imagecolorallocatealpha($reducida, 0, 0, 0, 127));
        }
        imagecopyresampled($reducida, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
        $imagen = null; // imagedestroy() es innecesario desde PHP 8 y obsoleto en 8.5
        $imagen = $reducida;
    }

    $ok = match ($mime) {
        'image/jpeg' => imagejpeg($imagen, $destino, 88),
        'image/png' => (imagesavealpha($imagen, true) && imagepng($imagen, $destino, 6)),
        'image/webp' => function_exists('imagewebp') && imagewebp($imagen, $destino, 85),
        'image/gif' => imagegif($imagen, $destino),
        default => false,
    };
    $imagen = null; // imagedestroy() es innecesario desde PHP 8 y obsoleto en 8.5
    if (!$ok) {
        @unlink($destino);
        return 'No se pudo procesar la imagen.';
    }
    return null;
}

/** Mensaje para un código de error de $_FILES (null si no hubo error). */
function archivo_error_subida(mixed $error): ?string
{
    if ($error === UPLOAD_ERR_OK) {
        return null;
    }
    return match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo es demasiado grande.',
        UPLOAD_ERR_NO_FILE => 'No se recibió ningún archivo.',
        UPLOAD_ERR_PARTIAL => 'El archivo llegó incompleto.',
        default => 'Error al subir el archivo.',
    };
}

/**
 * Procesa un elemento de $_FILES.
 *
 * @param array<string,mixed> $opciones  ver archivo_procesar(); nombre_original se toma de $archivo['name']
 */
function archivo_guardar_subida(array $archivo, array $mimesPermitidos = ARCHIVOS_IMAGENES, int $maxBytes = ARCHIVOS_MAX_BYTES, array $opciones = []): array
{
    $error = archivo_error_subida($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== null) {
        return ['ok' => false, 'error' => $error];
    }
    $tmp = (string) ($archivo['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Subida no válida.'];
    }
    $opciones['nombre_original'] ??= is_string($archivo['name'] ?? null) ? $archivo['name'] : '';
    return archivo_procesar($tmp, (int) ($archivo['size'] ?? 0), $mimesPermitidos, $maxBytes, $opciones);
}

/** Borra un archivo subido. Solo acepta nombres hash dentro de assets/uploads/. */
function archivo_borrar(string $nombre): bool
{
    if (!archivo_nombre_valido($nombre)) {
        return false;
    }
    $dir = realpath(ARCHIVOS_DIR);
    $ruta = realpath(ARCHIVOS_DIR . '/' . $nombre);
    if ($dir === false || $ruta === false || dirname($ruta) !== $dir || !is_file($ruta)) {
        return false;
    }
    return unlink($ruta);
}

/** Ruta en disco de un archivo subido válido, o null. */
function archivo_ruta(string $nombre): ?string
{
    if (!archivo_nombre_valido($nombre)) {
        return null;
    }
    $dir = realpath(ARCHIVOS_DIR);
    $ruta = realpath(ARCHIVOS_DIR . '/' . $nombre);
    return ($dir !== false && $ruta !== false && dirname($ruta) === $dir && is_file($ruta)) ? $ruta : null;
}

function archivo_url(string $nombre): string
{
    return archivo_nombre_valido($nombre) ? url('assets/uploads/' . $nombre) : '';
}

// ---------------------------------------------------------------------------
// Favicon
// ---------------------------------------------------------------------------

const ARCHIVOS_FAVICON_LADO = 192;   // px: sirve para la pestaña y como ícono de inicio en celulares

/**
 * Genera el favicon a partir de una imagen: recorta al centro en cuadrado,
 * la ajusta a 192×192 y la guarda como PNG (conserva transparencia).
 * Devuelve ['ok'=>true,'nombre'=>hash.png] o ['ok'=>false,'error'=>...].
 */
function archivo_favicon(string $rutaOrigen, int $tamano): array
{
    if ($tamano <= 0 || $tamano > ARCHIVOS_MAX_BYTES || filesize($rutaOrigen) > ARCHIVOS_MAX_BYTES) {
        return ['ok' => false, 'error' => 'La imagen supera el tamaño máximo de ' . round(ARCHIVOS_MAX_BYTES / 1048576, 1) . ' MB.'];
    }
    if (!extension_loaded('gd')) {
        return ['ok' => false, 'error' => 'El servidor no tiene la extensión GD; no se pueden procesar imágenes.'];
    }
    $mime = archivo_mime_real($rutaOrigen);
    if ($mime === null || !isset(ARCHIVOS_IMAGENES[$mime])) {
        return ['ok' => false, 'error' => 'Usa una imagen PNG, JPG, WEBP o GIF.'];
    }
    $info = @getimagesize($rutaOrigen);
    if ($info === false || $info[0] < 16 || $info[1] < 16 || $info[0] > ARCHIVOS_MAX_PIXELES || $info[1] > ARCHIVOS_MAX_PIXELES) {
        return ['ok' => false, 'error' => 'La imagen debe medir entre 16 y ' . ARCHIVOS_MAX_PIXELES . ' px por lado.'];
    }
    $datos = file_get_contents($rutaOrigen);
    $imagen = $datos === false ? false : @imagecreatefromstring($datos);
    unset($datos);
    if ($imagen === false) {
        return ['ok' => false, 'error' => 'La imagen no es válida.'];
    }
    // Recorte cuadrado centrado.
    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $lado = min($ancho, $alto);
    $x = intdiv($ancho - $lado, 2);
    $y = intdiv($alto - $lado, 2);

    $icono = imagecreatetruecolor(ARCHIVOS_FAVICON_LADO, ARCHIVOS_FAVICON_LADO);
    imagealphablending($icono, false);
    imagesavealpha($icono, true);
    imagefill($icono, 0, 0, imagecolorallocatealpha($icono, 0, 0, 0, 127));
    imagecopyresampled($icono, $imagen, 0, 0, $x, $y, ARCHIVOS_FAVICON_LADO, ARCHIVOS_FAVICON_LADO, $lado, $lado);
    $imagen = null;

    if (!is_dir(ARCHIVOS_DIR)) {
        mkdir(ARCHIVOS_DIR, 0755, true);
    }
    $nombre = bin2hex(random_bytes(16)) . '.png';
    $destino = ARCHIVOS_DIR . '/' . $nombre;
    if (!imagepng($icono, $destino, 9)) {
        @unlink($destino);
        return ['ok' => false, 'error' => 'No se pudo guardar el favicon.'];
    }
    @chmod($destino, 0644);
    return ['ok' => true, 'nombre' => $nombre];
}

/** Procesa el favicon desde $_FILES. */
function archivo_guardar_favicon(array $archivo): array
{
    $error = archivo_error_subida($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== null) {
        return ['ok' => false, 'error' => $error];
    }
    $tmp = (string) ($archivo['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Subida no válida.'];
    }
    return archivo_favicon($tmp, (int) ($archivo['size'] ?? 0));
}
