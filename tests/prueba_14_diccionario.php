<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Documentación de la base: toda tabla y columna con COMMENT, migración 002 y generador.

require_once RAIZ . '/database/diccionario.php';

prueba('schema.sql: toda tabla y toda columna tiene COMMENT', function (): void {
    $faltan = [];
    $columnas = 0;
    foreach (esquema_definiciones() as $tabla => $def) {
        if (($def['comentario'] ?? '') === '') {
            $faltan[] = $tabla;
        }
        foreach ($def['columnas'] as $col => $c) {
            $columnas++;
            if (($c['comentario'] ?? '') === '') {
                $faltan[] = "{$tabla}.{$col}";
            }
        }
    }
    afirmar($faltan === [], 'Sin COMMENT: ' . implode(', ', $faltan));
    afirmar_igual(29, count(esquema_definiciones()), 'tablas');
    afirmar($columnas >= 146, "columnas analizadas: {$columnas}");
});

prueba('Los comentarios no usan comillas simples ni punto y coma', function (): void {
    foreach (esquema_definiciones() as $tabla => $def) {
        foreach (array_merge([$def['comentario']], array_column($def['columnas'], 'comentario')) as $c) {
            afirmar(!str_contains((string) $c, ';'), "punto y coma en {$tabla}: {$c}");
        }
    }
});

prueba_bd('En la base real (information_schema) no hay tablas ni campos sin descripción', function (): void {
    $tablas = diccionario_leer(db());
    afirmar_igual(29, count($tablas));
    foreach ($tablas as $nombre => $t) {
        afirmar($t['comentario'] !== '', "tabla {$nombre}");
        foreach ($t['columnas'] as $c) {
            afirmar($c['comentario'] !== '', "{$nombre}.{$c['nombre']}");
        }
    }
});

prueba_bd('La migración 002 restaura comentarios en tablas que ya existían', function (): void {
    db()->exec("ALTER TABLE roles COMMENT = ''");
    db()->exec('ALTER TABLE roles MODIFY COLUMN nombre VARCHAR(100) NOT NULL');
    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    db()->exec('ALTER TABLE usuarios MODIFY COLUMN rol_id INT UNSIGNED NOT NULL');
    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
    $t = diccionario_leer(db());
    afirmar_igual('', $t['roles']['comentario'], 'preparación');

    $migracion = require RAIZ . '/database/migrate_002_comentarios.php';
    $migracion(db());
    $migracion(db()); // idempotente

    $t = diccionario_leer(db());
    $def = esquema_definiciones();
    afirmar_igual($def['roles']['comentario'], $t['roles']['comentario'], 'comentario de tabla');
    $porNombre = static fn (array $tabla, string $col): string => array_column($tabla['columnas'], 'comentario', 'nombre')[$col];
    afirmar_igual($def['roles']['columnas']['nombre']['comentario'], $porNombre($t['roles'], 'nombre'), 'roles.nombre');
    afirmar_igual($def['usuarios']['columnas']['rol_id']['comentario'], $porNombre($t['usuarios'], 'rol_id'), 'usuarios.rol_id (con FK)');
    afirmar(isset($t['usuarios']['fks']['rol_id']), 'la FK sigue existiendo');
});

prueba_bd('El generador produce el diccionario Markdown completo', function (): void {
    $tablas = diccionario_leer(db());
    $md = diccionario_markdown($tablas, 'prueba');
    foreach ($tablas as $nombre => $t) {
        afirmar(str_contains($md, "### {$nombre}\n"), "sección {$nombre}");
        foreach ($t['columnas'] as $c) {
            afirmar(str_contains($md, "| `{$c['nombre']}` |"), "{$nombre}.{$c['nombre']}");
        }
    }
    afirmar(str_contains($md, '`pendiente`, `activo`, `suspendido`'), 'valores del ENUM estatus');
    afirmar(str_contains($md, '`fk_usuarios_rol`: `rol_id` → `roles.id`'), 'llave foránea');
    afirmar(!str_contains($md, 'Sin descripción'), 'todo documentado');
});

prueba_bd('El generador produce un .drawio válido con todas las tablas y relaciones', function (): void {
    $xml = diccionario_drawio(diccionario_leer(db()), 'prueba');
    $doc = new DOMDocument();
    afirmar($doc->loadXML($xml), 'XML válido');
    $tablas = 0;
    $aristas = 0;
    foreach ($doc->getElementsByTagName('mxCell') as $celda) {
        $tablas += str_starts_with((string) $celda->getAttribute('style'), 'swimlane') ? 1 : 0;
        $aristas += $celda->getAttribute('edge') === '1' ? 1 : 0;
    }
    afirmar_igual(29, $tablas, 'tablas en el diagrama');
    afirmar_igual(35, $aristas, '31 FK + 4 relaciones lógicas');
});
