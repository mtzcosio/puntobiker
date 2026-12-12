<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Sintaxis del esquema SQL y de las migraciones.

prueba('schema.sql: solo CREATE TABLE IF NOT EXISTS, InnoDB y utf8mb4', function (): void {
    $sentencias = esquema_sentencias((string) file_get_contents(RAIZ . '/database/schema.sql'));
    afirmar(count($sentencias) >= 12, 'tablas mínimas');
    foreach ($sentencias as $s) {
        afirmar(str_starts_with($s, 'CREATE TABLE IF NOT EXISTS'), 'no idempotente: ' . substr($s, 0, 60));
        afirmar(str_contains($s, 'ENGINE=InnoDB') && str_contains($s, 'utf8mb4'), 'motor/charset: ' . substr($s, 0, 60));
        afirmar(substr_count($s, '(') === substr_count($s, ')'), 'paréntesis: ' . substr($s, 0, 60));
    }
});

prueba('Tablas maestras con columnas de control y borrado lógico', function (): void {
    $sql = (string) file_get_contents(RAIZ . '/database/schema.sql');
    foreach (['roles', 'permisos', 'usuarios', 'notas_usuario', 'plantillas_correo'] as $t) {
        afirmar((bool) preg_match('/CREATE TABLE IF NOT EXISTS ' . $t . ' \(([^;]+)\)/s', $sql, $m), $t);
        foreach (['usuario_creacion', 'fecha_creacion', 'usuario_modificacion', 'fecha_modificacion', 'eliminado'] as $c) {
            afirmar(str_contains($m[1], $c), "{$t}.{$c}");
        }
    }
});

prueba('Migraciones: sintaxis PHP válida y devuelven una función', function (): void {
    foreach (esquema_migraciones() as $f) {
        $salida = [];
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f) . ' 2>&1', $salida, $codigo);
        afirmar($codigo === 0, basename($f) . ': ' . implode(' ', $salida));
        afirmar(is_callable(require $f), basename($f) . ' no devuelve callable');
    }
});

prueba_bd('El esquema y las migraciones se aplican de nuevo sin duplicar (idempotentes)', function (): void {
    $antes = [(int) db()->query('SELECT COUNT(*) FROM roles')->fetchColumn(), (int) db()->query('SELECT COUNT(*) FROM rol_permiso')->fetchColumn()];
    esquema_aplicar(db(), false);
    esquema_aplicar(db(), false);
    $despues = [(int) db()->query('SELECT COUNT(*) FROM roles')->fetchColumn(), (int) db()->query('SELECT COUNT(*) FROM rol_permiso')->fetchColumn()];
    afirmar_igual($antes, $despues);
    afirmar_igual(7, $antes[0], 'siete roles');
    afirmar_igual(8, (int) db()->query('SELECT COUNT(*) FROM plantillas_correo')->fetchColumn(), 'ocho plantillas de sistema');
});

prueba_bd('Zona horaria: NOW() de MySQL coincide con PHP', function (): void {
    $bd = strtotime((string) db()->query('SELECT NOW()')->fetchColumn());
    afirmar(abs($bd - time()) < 5, 'diferencia de ' . ($bd - time()) . ' s');
});
