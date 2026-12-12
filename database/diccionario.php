<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Genera la documentación de la base de datos a partir de information_schema
 * (es decir, de la base REAL, con sus COMMENT):
 *   - database/diccionario_datos.md   diccionario de datos por tabla y campo
 *   - database/esquema_bd.drawio      diagrama entidad-relación (draw.io)
 *
 * Uso:  php database/diccionario.php            (los dos archivos)
 *       php database/diccionario.php --solo-md  (solo el diccionario)
 */

/** Área funcional de cada tabla (para agrupar y colorear). Las nuevas caen en "Negocio". */
const DICCIONARIO_AREAS = [
    'roles' => 'Roles y permisos', 'permisos' => 'Roles y permisos', 'rol_permiso' => 'Roles y permisos',
    'usuarios' => 'Cuentas y acceso', 'tokens_usuario' => 'Cuentas y acceso', 'codigos_respaldo_2fa' => 'Cuentas y acceso',
    'sesiones_usuario' => 'Cuentas y acceso', 'notas_usuario' => 'Cuentas y acceso',
    'configuracion' => 'Configuración', 'plantillas_correo' => 'Configuración',
    'auditoria' => 'Bitácoras', 'intentos_acceso' => 'Bitácoras',
    'archivos' => 'Repositorio',
    'pagos_eventos' => 'Bitácoras',
    'documentos_legales' => 'Configuración', 'legales_aceptaciones' => 'Cuentas y acceso',
];

/** Área => [relleno, borde] en el diagrama */
const DICCIONARIO_COLORES = [
    'Roles y permisos' => ['#d5e8d4', '#82b366'],
    'Cuentas y acceso' => ['#dae8fc', '#6c8ebf'],
    'Configuración' => ['#ffe6cc', '#d79b00'],
    'Bitácoras' => ['#f5f5f5', '#666666'],
    'Repositorio' => ['#fff2cc', '#d6b656'],
    'Negocio' => ['#e1d5e7', '#9673a6'],
];

const DICCIONARIO_BITACORAS = ['auditoria', 'intentos_acceso', 'pagos_eventos', 'documentos_legales', 'legales_aceptaciones'];

/** Posiciones fijas en el diagrama (las tablas nuevas se acomodan solas debajo). */
const DICCIONARIO_POSICIONES = [
    'roles' => [40, 40], 'rol_permiso' => [420, 40], 'permisos' => [800, 40],
    'tokens_usuario' => [40, 420], 'codigos_respaldo_2fa' => [40, 680], 'sesiones_usuario' => [40, 880],
    'usuarios' => [420, 420],
    'notas_usuario' => [800, 420], 'auditoria' => [800, 680],
    'configuracion' => [1200, 40], 'plantillas_correo' => [1200, 260], 'intentos_acceso' => [1200, 600],
    'archivos' => [1200, 1000],
    'pagos_eventos' => [800, 1000],
    'documentos_legales' => [420, 1100], 'legales_aceptaciones' => [40, 1200],
];

/** Relaciones lógicas (sin FK física) que conviene ver en el diagrama: [tabla, columna, tabla destino]. */
const DICCIONARIO_RELACIONES_LOGICAS = [
    ['auditoria', 'usuario_id', 'usuarios'],
    ['notas_usuario', 'usuario_creacion', 'usuarios'],
    ['archivos', 'usuario_creacion', 'usuarios'],
    ['documentos_legales', 'usuario_creacion', 'usuarios'],
];

function diccionario_area(string $tabla): string
{
    return DICCIONARIO_AREAS[$tabla] ?? 'Negocio';
}

/**
 * Lee la estructura completa de la base actual.
 *
 * @return array<string,array{comentario:string,motor:string,cotejamiento:string,filas:int,columnas:list<array>,indices:array<string,array>,fks:array<string,array>,tipo:string,area:string}>
 */
function diccionario_leer(PDO $pdo): array
{
    $bd = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $tablas = [];

    $st = $pdo->prepare("SELECT TABLE_NAME, TABLE_COMMENT, ENGINE, TABLE_COLLATION, TABLE_ROWS FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME");
    $st->execute([$bd]);
    foreach ($st->fetchAll() as $t) {
        $tablas[$t['TABLE_NAME']] = [
            'comentario' => (string) $t['TABLE_COMMENT'],
            'motor' => (string) $t['ENGINE'],
            'cotejamiento' => (string) $t['TABLE_COLLATION'],
            'filas' => (int) $t['TABLE_ROWS'],
            'columnas' => [],
            'indices' => [],
            'fks' => [],
            'area' => diccionario_area((string) $t['TABLE_NAME']),
        ];
    }

    $st = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_KEY, COLUMN_COMMENT
                         FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION');
    $st->execute([$bd]);
    foreach ($st->fetchAll() as $c) {
        if (isset($tablas[$c['TABLE_NAME']])) {
            $tablas[$c['TABLE_NAME']]['columnas'][] = [
                'nombre' => (string) $c['COLUMN_NAME'],
                'tipo' => (string) $c['COLUMN_TYPE'],
                'nulo' => $c['IS_NULLABLE'] === 'YES',
                'defecto' => diccionario_normalizar_defecto($c['COLUMN_DEFAULT']),
                'extra' => (string) $c['EXTRA'],
                'comentario' => (string) $c['COLUMN_COMMENT'],
            ];
        }
    }

    $st = $pdo->prepare('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME FROM information_schema.STATISTICS
                         WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');
    $st->execute([$bd]);
    foreach ($st->fetchAll() as $i) {
        if (isset($tablas[$i['TABLE_NAME']])) {
            $tablas[$i['TABLE_NAME']]['indices'][$i['INDEX_NAME']]['unico'] = (int) $i['NON_UNIQUE'] === 0;
            $tablas[$i['TABLE_NAME']]['indices'][$i['INDEX_NAME']]['columnas'][] = (string) $i['COLUMN_NAME'];
        }
    }

    $st = $pdo->prepare('SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE
                         FROM information_schema.KEY_COLUMN_USAGE k
                         JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                         WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME');
    $st->execute([$bd]);
    foreach ($st->fetchAll() as $f) {
        if (isset($tablas[$f['TABLE_NAME']])) {
            $tablas[$f['TABLE_NAME']]['fks'][$f['COLUMN_NAME']] = [
                'nombre' => (string) $f['CONSTRAINT_NAME'],
                'tabla' => (string) $f['REFERENCED_TABLE_NAME'],
                'columna' => (string) $f['REFERENCED_COLUMN_NAME'],
                'al_borrar' => (string) $f['DELETE_RULE'],
                'al_actualizar' => (string) $f['UPDATE_RULE'],
            ];
        }
    }

    foreach ($tablas as $nombre => &$t) {
        $nombresColumnas = array_column($t['columnas'], 'nombre');
        $t['tipo'] = in_array($nombre, DICCIONARIO_BITACORAS, true) ? 'Bitácora (solo inserciones)'
            : (in_array('eliminado', $nombresColumnas, true) ? 'Maestra (borrado lógico)' : 'Transaccional / relación');
    }
    unset($t);
    return $tablas;
}

/** MariaDB devuelve los literales entre comillas y "NULL" como texto; MySQL no. */
function diccionario_normalizar_defecto(mixed $valor): ?string
{
    if ($valor === null || $valor === 'NULL') {
        return null;
    }
    $valor = (string) $valor;
    if (strlen($valor) >= 2 && $valor[0] === "'" && str_ends_with($valor, "'")) {
        $valor = str_replace("''", "'", substr($valor, 1, -1));
    }
    return strtolower($valor) === 'current_timestamp()' ? 'CURRENT_TIMESTAMP' : $valor;
}

/** Escapa texto para una celda de tabla Markdown. */
function diccionario_md(string $texto): string
{
    return str_replace(['|', "\r", "\n"], ['\|', ' ', ' '], $texto);
}

/** Llaves de una columna: PK, FK, UQ. */
function diccionario_llaves(array $tabla, string $columna): array
{
    $llaves = [];
    foreach ($tabla['indices'] as $nombre => $indice) {
        if ($nombre === 'PRIMARY' && in_array($columna, $indice['columnas'], true)) {
            $llaves[] = 'PK';
        } elseif ($indice['unico'] && $nombre !== 'PRIMARY' && $indice['columnas'] === [$columna]) {
            $llaves[] = 'UQ';
        }
    }
    if (isset($tabla['fks'][$columna])) {
        $llaves[] = 'FK';
    }
    return $llaves;
}

function diccionario_markdown(array $tablas, string $nombreBd): string
{
    $porArea = [];
    foreach ($tablas as $nombre => $t) {
        $porArea[$t['area']][] = $nombre;
    }
    $totalColumnas = array_sum(array_map(static fn (array $t): int => count($t['columnas']), $tablas));

    $md = "# Diccionario de datos · Puntobiker\n\n";
    $md .= "> Archivo generado con `php database/diccionario.php` a partir de `information_schema` de la base `{$nombreBd}` el "
        . date('d/m/Y H:i') . ". **No lo edites a mano:** cambia los `COMMENT` en `database/schema.sql` (y una migración) y vuelve a generarlo.\n\n";
    $md .= '**' . count($tablas) . " tablas · {$totalColumnas} columnas** · Motor InnoDB · utf8mb4 · Zona horaria de fechas: America/Mexico_City\n\n";
    $md .= "## Convenciones\n\n";
    $md .= "- **PK** llave primaria · **FK** llave foránea · **UQ** valor único · **Nulo** = acepta NULL.\n";
    $md .= "- **Maestra**: lleva `usuario_creacion`, `fecha_creacion`, `usuario_modificacion`, `fecha_modificacion` y `eliminado` (borrado lógico). Toda consulta filtra `eliminado = 0`.\n";
    $md .= "- **Bitácora**: solo inserciones; no se edita ni se borra desde la aplicación.\n";
    $md .= "- `usuario_creacion` / `usuario_modificacion` apuntan a `usuarios.id` como relación **lógica** (sin FK física).\n";
    $md .= "- Ningún campo guarda contraseñas, tokens, secretos ni IP en claro: se guardan hashes o valores cifrados con `APP_CLAVE`.\n\n";

    $md .= "## Índice\n\n| Área | Tabla | Tipo | Columnas | Descripción |\n|---|---|---|---:|---|\n";
    foreach ($porArea as $area => $nombres) {
        foreach ($nombres as $n) {
            $t = $tablas[$n];
            $md .= '| ' . $area . " | [`{$n}`](#" . $n . ') | ' . $t['tipo'] . ' | ' . count($t['columnas']) . ' | ' . diccionario_md($t['comentario']) . " |\n";
        }
    }

    foreach ($porArea as $area => $nombres) {
        $md .= "\n## {$area}\n";
        foreach ($nombres as $n) {
            $t = $tablas[$n];
            $md .= "\n### {$n}\n\n";
            $md .= ($t['comentario'] !== '' ? diccionario_md($t['comentario']) : '_Sin descripción._') . "\n\n";
            $md .= '**Tipo:** ' . $t['tipo'] . ' · **Motor:** ' . $t['motor'] . ' · **Cotejamiento:** ' . $t['cotejamiento'] . "\n\n";
            $md .= "| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |\n|---:|---|---|:-:|---|:-:|---|\n";
            foreach ($t['columnas'] as $i => $c) {
                $defecto = $c['defecto'] === null ? ($c['nulo'] ? 'NULL' : '—') : '`' . diccionario_md($c['defecto']) . '`';
                $tipo = '`' . diccionario_md($c['tipo']) . '`' . (str_contains($c['extra'], 'auto_increment') ? ' auto' : '');
                $llaves = implode(' ', diccionario_llaves($t, $c['nombre']));
                $desc = $c['comentario'] !== '' ? diccionario_md($c['comentario']) : '⚠️ _Sin descripción_';
                if (isset($t['fks'][$c['nombre']])) {
                    $fk = $t['fks'][$c['nombre']];
                    $desc .= " → [`{$fk['tabla']}.{$fk['columna']}`](#{$fk['tabla']})";
                }
                $md .= '| ' . ($i + 1) . " | `{$c['nombre']}` | {$tipo} | " . ($c['nulo'] ? 'Sí' : 'No') . " | {$defecto} | {$llaves} | {$desc} |\n";
            }

            $enums = array_filter($t['columnas'], static fn (array $c): bool => str_starts_with($c['tipo'], 'enum('));
            if ($enums) {
                $md .= "\n**Valores permitidos**\n\n";
                foreach ($enums as $c) {
                    preg_match_all("/'((?:[^']|'')*)'/", $c['tipo'], $m);
                    $md .= "- `{$c['nombre']}`: " . implode(', ', array_map(static fn (string $v): string => '`' . str_replace("''", "'", $v) . '`', $m[1])) . "\n";
                }
            }

            $md .= "\n**Índices**\n\n";
            foreach ($t['indices'] as $nombre => $indice) {
                $clase = $nombre === 'PRIMARY' ? 'Llave primaria' : ($indice['unico'] ? 'Único' : 'Índice');
                $md .= "- `{$nombre}` ({$clase}): " . implode(', ', array_map(static fn (string $c): string => "`{$c}`", $indice['columnas'])) . "\n";
            }
            if ($t['fks']) {
                $md .= "\n**Llaves foráneas**\n\n";
                foreach ($t['fks'] as $columna => $fk) {
                    $md .= "- `{$fk['nombre']}`: `{$columna}` → `{$fk['tabla']}.{$fk['columna']}` (al borrar: {$fk['al_borrar']}, al actualizar: {$fk['al_actualizar']})\n";
                }
            }
            $referencias = [];
            foreach ($tablas as $otra => $o) {
                foreach ($o['fks'] as $col => $fk) {
                    if ($fk['tabla'] === $n) {
                        $referencias[] = "`{$otra}.{$col}`";
                    }
                }
            }
            if ($referencias) {
                $md .= "\n**Referenciada por:** " . implode(', ', $referencias) . "\n";
            }
        }
    }
    return $md;
}

/** Diagrama entidad-relación para draw.io. */
function diccionario_drawio(array $tablas, string $nombreBd): string
{
    $ancho = 330;
    $fila = 24;
    $cabecera = 32;
    $a = static fn (string $v): string => '"' . htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"';
    $celdas = [];
    $idsFila = [];
    $siguienteX = 40;
    $siguienteY = 1480; // tablas nuevas (sin posición fija): en fila, debajo

    foreach ($tablas as $nombre => $t) {
        if (isset(DICCIONARIO_POSICIONES[$nombre])) {
            [$x, $y] = DICCIONARIO_POSICIONES[$nombre];
        } else {
            [$x, $y] = [$siguienteX, $siguienteY];
            $siguienteX += $ancho + 50;
            if ($siguienteX > 1300) {
                $siguienteX = 40;
                $siguienteY += 560;
            }
        }
        [$relleno, $borde] = DICCIONARIO_COLORES[$t['area']] ?? DICCIONARIO_COLORES['Negocio'];
        $tid = 't_' . $nombre;
        $alto = $cabecera + $fila * count($t['columnas']);
        $estilo = "swimlane;fontStyle=1;childLayout=stackLayout;horizontal=1;startSize={$cabecera};horizontalStack=0;resizeParent=1;resizeParentMax=0;resizeLast=0;collapsible=1;marginBottom=0;html=1;fillColor={$relleno};strokeColor={$borde};swimlaneFillColor=#ffffff;rounded=1;arcSize=4;fontSize=13;";
        $celdas[] = '<mxCell id=' . $a($tid) . ' value=' . $a($nombre) . ' tooltip=' . $a($t['comentario']) . ' style=' . $a($estilo)
            . " vertex=\"1\" parent=\"1\"><mxGeometry x=\"{$x}\" y=\"{$y}\" width=\"{$ancho}\" height=\"{$alto}\" as=\"geometry\"/></mxCell>";
        foreach ($t['columnas'] as $i => $c) {
            $llaves = diccionario_llaves($t, $c['nombre']);
            $nombreHtml = in_array('PK', $llaves, true) ? '<b>' . e($c['nombre']) . '</b>'
                : (in_array('FK', $llaves, true) ? '<u>' . e($c['nombre']) . '</u>' : e($c['nombre']));
            $valor = '<table style="width:100%;font-size:11px"><tr><td style="width:34px;color:#b85450"><b>' . implode(',', $llaves) . '</b></td><td>'
                . $nombreHtml . '</td><td style="text-align:right;color:#666">' . e($c['tipo']) . ($c['nulo'] ? ' NULL' : '') . '</td></tr></table>';
            $fid = $tid . '_' . $c['nombre'];
            $idsFila[$nombre . '.' . $c['nombre']] = $fid;
            $celdas[] = '<mxCell id=' . $a($fid) . ' value=' . $a($valor) . ' tooltip=' . $a($c['comentario'])
                . ' style="text;html=1;strokeColor=none;fillColor=none;align=left;verticalAlign=middle;spacingLeft=4;spacingRight=4;overflow=hidden;rotatable=0;points=[[0,0.5],[1,0.5]];portConstraint=eastwest;whiteSpace=wrap;" vertex="1" parent='
                . $a($tid) . '><mxGeometry y="' . ($cabecera + $fila * $i) . "\" width=\"{$ancho}\" height=\"{$fila}\" as=\"geometry\"/></mxCell>";
        }
    }

    $n = 0;
    foreach ($tablas as $nombre => $t) {
        foreach ($t['fks'] as $columna => $fk) {
            $origen = $idsFila[$nombre . '.' . $columna] ?? null;
            $destino = $idsFila[$fk['tabla'] . '.' . $fk['columna']] ?? null;
            if ($origen === null || $destino === null) {
                continue;
            }
            $n++;
            $etiqueta = $fk['al_borrar'] === 'CASCADE' ? 'ON DELETE CASCADE' : '';
            $celdas[] = "<mxCell id=\"fk{$n}\" value=" . $a($etiqueta)
                . ' style="edgeStyle=entityRelationEdgeStyle;fontSize=10;html=1;endArrow=ERmandOne;startArrow=ERmany;rounded=0;strokeColor=#333333;fontColor=#b85450;labelBackgroundColor=#ffffff;" edge="1" parent="1" source='
                . $a($origen) . ' target=' . $a($destino) . '><mxGeometry relative="1" as="geometry"/></mxCell>';
        }
    }
    foreach (DICCIONARIO_RELACIONES_LOGICAS as [$tabla, $columna, $destinoTabla]) {
        if (isset($idsFila[$tabla . '.' . $columna], $idsFila[$destinoTabla . '.id'])) {
            $n++;
            $celdas[] = "<mxCell id=\"fk{$n}\" value=\"lógica (sin FK)\" style=\"edgeStyle=entityRelationEdgeStyle;fontSize=10;html=1;endArrow=ERzeroToOne;startArrow=ERmany;rounded=0;dashed=1;strokeColor=#999999;fontColor=#999999;labelBackgroundColor=#ffffff;\" edge=\"1\" parent=\"1\" source="
                . $a($idsFila[$tabla . '.' . $columna]) . ' target=' . $a($idsFila[$destinoTabla . '.id']) . '><mxGeometry relative="1" as="geometry"/></mxCell>';
        }
    }

    $leyenda = '<b>Puntobiker · esquema de la base ' . e($nombreBd) . '</b><br>'
        . '<span style="color:#b85450"><b>PK</b></span> llave primaria · <span style="color:#b85450"><b>FK</b></span> llave foránea · <span style="color:#b85450"><b>UQ</b></span> único<br>';
    foreach (DICCIONARIO_COLORES as $area => [$relleno]) {
        $leyenda .= '<span style="background:' . $relleno . '">&nbsp;' . e($area) . '&nbsp;</span> ';
    }
    $leyenda .= '<br>Línea continua: FK física · Punteada: relación lógica<br>'
        . 'Pasa el cursor sobre una tabla o un campo para ver su descripción.<br>'
        . 'Detalle completo en database/diccionario_datos.md<br>'
        . 'Generado con php database/diccionario.php el ' . date('d/m/Y H:i');
    $celdas[] = '<mxCell id="leyenda" value=' . $a($leyenda) . ' style="text;html=1;align=left;verticalAlign=top;whiteSpace=wrap;rounded=1;fillColor=#ffffff;strokeColor=#cccccc;spacing=10;fontSize=11;" vertex="1" parent="1"><mxGeometry x="1200" y="800" width="380" height="170" as="geometry"/></mxCell>';

    return '<mxfile host="app.diagrams.net" agent="Puntobiker">'
        . '<diagram id="esquema" name="Esquema BD">'
        . '<mxGraphModel dx="1600" dy="1000" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="1700" pageHeight="1500" math="0" shadow="0">'
        . '<root><mxCell id="0"/><mxCell id="1" parent="0"/>' . implode('', $celdas) . '</root></mxGraphModel></diagram></mxfile>' . "\n";
}

// ---------------------------------------------------------------------------
// Ejecución directa
// ---------------------------------------------------------------------------
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $pdo = Database::conexion();
    $nombreBd = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $tablas = diccionario_leer($pdo);
    if ($tablas === []) {
        fwrite(STDERR, "La base {$nombreBd} no tiene tablas. Ejecuta primero: php database/setup_schema.php\n");
        exit(1);
    }

    file_put_contents(__DIR__ . '/diccionario_datos.md', diccionario_markdown($tablas, $nombreBd), LOCK_EX);
    echo "Generado: database/diccionario_datos.md\n";
    if (!in_array('--solo-md', $argv, true)) {
        file_put_contents(__DIR__ . '/esquema_bd.drawio', diccionario_drawio($tablas, $nombreBd), LOCK_EX);
        echo "Generado: database/esquema_bd.drawio\n";
    }

    $sinComentario = [];
    foreach ($tablas as $nombre => $t) {
        if ($t['comentario'] === '') {
            $sinComentario[] = $nombre;
        }
        foreach ($t['columnas'] as $c) {
            if ($c['comentario'] === '') {
                $sinComentario[] = $nombre . '.' . $c['nombre'];
            }
        }
    }
    $totalColumnas = array_sum(array_map(static fn (array $t): int => count($t['columnas']), $tablas));
    echo count($tablas) . " tablas, {$totalColumnas} columnas.\n";
    if ($sinComentario) {
        echo 'AVISO: sin descripción (agrega COMMENT en schema.sql): ' . implode(', ', $sinComentario) . "\n";
        exit(2);
    }
    exit(0);
}
