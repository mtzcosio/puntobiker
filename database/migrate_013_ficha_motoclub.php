<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Migración 013: ficha pública del motoclub.
 * - motoclubs: liga propia (slug), identidad, estilo de rodada, logística, contacto y comunidad.
 * - Las tablas motoclub_capitulos y motoclub_fotos las crea schema.sql.
 * - Asigna liga a los clubes que no la tienen (los rechazados no llevan).
 * Idempotente.
 */

$migracion = static function (PDO $pdo): void {
    // columna => definición (en orden; se agregan después de la anterior)
    $columnas = [
        ['slug', 'VARCHAR(60) NULL COMMENT \'Liga pública de la ficha: puntobiker.com/SLUG (letras, números, guion y guion bajo). Única. NULL = sin liga (solicitud rechazada)\''],
        ['tipo', 'ENUM(\'MC\',\'RC\',\'MG\',\'independiente\') NOT NULL DEFAULT \'MC\' COMMENT \'Tipo de agrupación: MC = Motoclub, RC = Riding Club, MG = Motogrupo, independiente = agrupación independiente\''],
        ['colores', 'VARCHAR(200) NOT NULL DEFAULT \'\' COMMENT \'Colores oficiales del club (texto libre, público)\''],
        ['significado_escudo', 'VARCHAR(1000) NOT NULL DEFAULT \'\' COMMENT \'Significado del escudo, parche y colores (texto plano, público)\''],
        ['historia', 'VARCHAR(3000) NOT NULL DEFAULT \'\' COMMENT \'Historia, trayectoria, anécdotas e hitos en carretera (texto plano, público)\''],
        ['fundadores', 'VARCHAR(300) NOT NULL DEFAULT \'\' COMMENT \'Fundadores del club (texto libre, público)\''],
        ['estilos_moto', 'VARCHAR(255) NOT NULL DEFAULT \'\' COMMENT \'Estilos de motocicleta que admiten: claves de MOTOCLUB_ESTILOS separadas por coma\''],
        ['enfoques', 'VARCHAR(255) NOT NULL DEFAULT \'\' COMMENT \'Enfoque del club: claves de MOTOCLUB_ENFOQUES separadas por coma\''],
        ['acepta_prospectos', 'TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 = acepta nuevos prospectos. 0 = cupo cerrado\''],
        ['requisitos_ingreso', 'VARCHAR(1000) NOT NULL DEFAULT \'\' COMMENT \'Requisitos de ingreso: asistencia mínima, periodo de prueba (prospect o hangaround), etc. (texto plano)\''],
        ['punto_reunion', 'VARCHAR(300) NOT NULL DEFAULT \'\' COMMENT \'Punto de encuentro habitual (texto). Su visibilidad la define reunion_visibilidad\''],
        ['reunion_horario', 'VARCHAR(200) NOT NULL DEFAULT \'\' COMMENT \'Días y horarios de reunión o salida\''],
        ['reunion_mapa', 'VARCHAR(500) NOT NULL DEFAULT \'\' COMMENT \'Enlace de mapa del punto de reunión (Google Maps u OpenStreetMap, reconstruido y validado)\''],
        ['reunion_visibilidad', 'ENUM(\'publica\',\'registrados\',\'oculta\') NOT NULL DEFAULT \'registrados\' COMMENT \'Quién ve el punto de reunión en la ficha: publica = todos, registrados = usuarios con sesión, oculta = nadie\''],
        ['frecuencia_rodadas', 'VARCHAR(300) NOT NULL DEFAULT \'\' COMMENT \'Frecuencia de rodadas: salidas de fin de semana, nocturnas, viajes largos (texto libre)\''],
        ['mostrar_mesa', 'TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 = la ficha pública muestra la mesa directiva (integrantes activos con cargo: apodo o nombre). 0 = oculta\''],
        ['facebook', 'VARCHAR(255) NOT NULL DEFAULT \'\' COMMENT \'Facebook oficial (URL reconstruida y validada)\''],
        ['instagram', 'VARCHAR(255) NOT NULL DEFAULT \'\' COMMENT \'Instagram oficial (URL reconstruida y validada)\''],
        ['tiktok', 'VARCHAR(255) NOT NULL DEFAULT \'\' COMMENT \'TikTok oficial (URL reconstruida y validada)\''],
        ['correo_publico', 'VARCHAR(190) NOT NULL DEFAULT \'\' COMMENT \'Correo de contacto público del club\''],
        ['whatsapp', 'VARCHAR(15) NOT NULL DEFAULT \'\' COMMENT \'WhatsApp del club: solo dígitos con lada de país (52 + 10 dígitos en México)\''],
        ['eventos', 'VARCHAR(2000) NOT NULL DEFAULT \'\' COMMENT \'Eventos propios: aniversario, bendición de cascos, rodadas con causa (uno por renglón)\''],
        ['alianzas', 'VARCHAR(1000) NOT NULL DEFAULT \'\' COMMENT \'Alianzas o hermandades con otros clubes (uno por renglón)\''],
        ['videos', 'VARCHAR(2000) NOT NULL DEFAULT \'\' COMMENT \'Enlaces https a videos de rodadas (YouTube, Facebook, Instagram, TikTok o Vimeo), uno por renglón\''],
    ];
    $existentes = $pdo->query('SHOW COLUMNS FROM motoclubs')->fetchAll(PDO::FETCH_COLUMN);
    $anterior = 'logo';
    foreach ($columnas as [$columna, $definicion]) {
        if (!in_array($columna, $existentes, true)) {
            $pdo->exec("ALTER TABLE motoclubs ADD COLUMN `{$columna}` {$definicion} AFTER `{$anterior}`");
        }
        $anterior = $columna;
    }
    $indices = array_column($pdo->query('SHOW INDEX FROM motoclubs')->fetchAll(), 'Key_name');
    if (!in_array('uq_motoclubs_slug', $indices, true)) {
        $pdo->exec('ALTER TABLE motoclubs ADD UNIQUE KEY uq_motoclubs_slug (slug)');
    }

    // Liga para los clubes que no la tienen (misma regla que motoclub_slug_base()).
    $base = static function (string $nombre): string {
        $texto = strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $texto = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $texto), '_');
        return substr($texto !== '' ? $texto : 'Motoclub', 0, 50);
    };
    $ocupado = $pdo->prepare('SELECT COUNT(*) FROM motoclubs WHERE slug = ?');
    $poner = $pdo->prepare('UPDATE motoclubs SET slug = ? WHERE id = ?');
    foreach ($pdo->query("SELECT id, nombre FROM motoclubs WHERE slug IS NULL AND estatus <> 'rechazado' AND eliminado = 0 ORDER BY id")->fetchAll() as $club) {
        $slug = $base((string) $club['nombre']);
        for ($n = 2; ; $n++) {
            $ocupado->execute([$slug]);
            if ((int) $ocupado->fetchColumn() === 0 && strlen($slug) >= 3) {
                break;
            }
            $slug = $base((string) $club['nombre']) . '_' . $n;
        }
        $poner->execute([$slug, $club['id']]);
    }
};

// Ejecución directa: php database/migrate_013_ficha_motoclub.php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once __DIR__ . '/Database.php';
    $migracion(Database::conexion());
    echo "Migración 013 aplicada.\n";
    exit(0);
}

return $migracion;
