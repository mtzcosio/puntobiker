<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Runner de pruebas: php tests/run.php   (exit 0 = todo pasa)
 * Borra y recrea las tablas de la BD de pruebas (DB_NOMBRE_PRUEBAS); ver salvaguardas abajo.
 */

require_once __DIR__ . '/lib.php';

salida("Puntobiker · pruebas\n");
salida('PHP ' . PHP_VERSION . ' · sodium: ' . (extension_loaded('sodium') ? 'sí' : 'NO') . ' · gd: ' . (extension_loaded('gd') ? 'sí' : 'NO') . "\n");

// --- Preparar BD de pruebas ---
$nombreBd = (string) entorno('DB_NOMBRE');
$GLOBALS['__bd_lista'] = false;
// Seguridad: la base se BORRA. Solo se acepta si termina en _pruebas y no es la de la app,
// o si PRUEBAS_PERMITIR_BORRAR nombra exactamente esa base (autorización explícita).
$autorizada = $nombreBd !== '' && hash_equals((string) entorno('PRUEBAS_PERMITIR_BORRAR', ''), $nombreBd);
$segura = preg_match('/^[A-Za-z0-9_]+_pruebas$/', $nombreBd) === 1 && $nombreBd !== entorno('DB_NOMBRE_REAL');
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $nombreBd) || (!$segura && !$autorizada)) {
    salida("\033[31mBase de pruebas no autorizada: {$nombreBd}. Debe terminar en _pruebas y ser distinta de DB_NOMBRE,"
        . " o declararse en PRUEBAS_PERMITIR_BORRAR (sus tablas se borran en cada corrida).\033[0m\n");
} else {
    if ($autorizada && !$segura) {
        salida("\033[33mAVISO: se borrarán y recrearán todas las tablas de {$nombreBd} (autorizado en PRUEBAS_PERMITIR_BORRAR).\033[0m\n");
    }
    try {
        // En hosting compartido no se pueden crear bases: se vacían las tablas de la base de pruebas.
        Database::reiniciar();
        $pdo = db();
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $nombreBd) {
            throw new RuntimeException('La conexión no apunta a la base de pruebas.');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $tabla) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        esquema_aplicar($pdo, false);
        $GLOBALS['__bd_lista'] = true;
        salida("BD de pruebas: {$nombreBd} (tablas recreadas)\n");
    } catch (Throwable $e) {
        salida("\033[31mNo se pudo preparar la BD de pruebas: " . $e->getMessage() . "\033[0m\n");
    }
}

// Clave de cifrado efímera para las pruebas.
if (extension_loaded('sodium')) {
    cifrado_usar_clave(random_bytes(32));
}

$archivos = glob(__DIR__ . '/prueba_*.php') ?: [];
sort($archivos);
foreach ($archivos as $archivo) {
    seccion(basename($archivo, '.php'));
    require $archivo;
}

$r = $GLOBALS['__pruebas'];
salida("\n" . str_repeat('─', 50) . "\n");
salida("Total: {$r['total']} · Fallos: " . count($r['fallos']) . "\n");
if ($r['fallos']) {
    salida("\033[31mFALLÓ\033[0m\n");
    foreach ($r['fallos'] as $f) {
        salida("  - {$f}\n");
    }
    exit(1);
}
salida("\033[32mTODO PASA\033[0m\n");
exit(0);
