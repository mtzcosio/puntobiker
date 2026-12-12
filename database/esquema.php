<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Utilidades CLI para aplicar schema.sql y las migraciones migrate_*.php.
 * Lo usan setup_schema.php y las pruebas.
 */

/**
 * Divide un archivo SQL en sentencias (separadas por ";" al final de línea).
 *
 * @return list<string>
 */
function esquema_sentencias(string $sql): array
{
    $sinComentarios = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
    $partes = preg_split('/;\s*(\r?\n|$)/', $sinComentarios) ?: [];
    return array_values(array_filter(array_map('trim', $partes), static fn (string $s): bool => $s !== ''));
}

/**
 * Lee schema.sql y devuelve, por tabla, su comentario y la definición y el
 * comentario de cada columna (para la migración de comentarios y las pruebas).
 *
 * @return array<string,array{comentario:?string,columnas:array<string,array{definicion:string,comentario:?string}>}>
 */
function esquema_definiciones(?string $sql = null): array
{
    $sql ??= (string) file_get_contents(__DIR__ . '/schema.sql');
    $tablas = [];
    foreach (esquema_sentencias($sql) as $sentencia) {
        if (!preg_match('/^CREATE TABLE IF NOT EXISTS (\w+) \((.*)\n\)([^\n]*)$/s', $sentencia, $m)) {
            continue;
        }
        $comentarioTabla = preg_match("/COMMENT='([^']*)'/", $m[3], $c) ? $c[1] : null;
        $columnas = [];
        foreach (preg_split('/\R/', $m[2]) ?: [] as $linea) {
            $linea = rtrim(trim($linea), ',');
            if ($linea === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|CONSTRAINT|INDEX|FOREIGN)\b/', $linea)) {
                continue;
            }
            if (preg_match('/^(\w+)\s+(.+)$/', $linea, $col)) {
                $columnas[$col[1]] = [
                    'definicion' => $col[2],
                    'comentario' => preg_match("/\\sCOMMENT '([^']*)'$/", $col[2], $cc) ? $cc[1] : null,
                ];
            }
        }
        $tablas[$m[1]] = ['comentario' => $comentarioTabla, 'columnas' => $columnas];
    }
    return $tablas;
}

/** @return list<string> rutas de migraciones ordenadas */
function esquema_migraciones(): array
{
    $archivos = glob(__DIR__ . '/migrate_*.php') ?: [];
    sort($archivos, SORT_STRING);
    return $archivos;
}

function esquema_aplicar(PDO $pdo, bool $verboso = true): void
{
    $sql = (string) file_get_contents(__DIR__ . '/schema.sql');
    foreach (esquema_sentencias($sql) as $sentencia) {
        $pdo->exec($sentencia);
    }
    if ($verboso) {
        echo "Esquema aplicado.\n";
    }
    foreach (esquema_migraciones() as $archivo) {
        $migracion = require $archivo;
        if (!is_callable($migracion)) {
            throw new RuntimeException('La migración no devuelve una función: ' . basename($archivo));
        }
        $migracion($pdo);
        if ($verboso) {
            echo 'Migración aplicada: ' . basename($archivo) . "\n";
        }
    }
}
