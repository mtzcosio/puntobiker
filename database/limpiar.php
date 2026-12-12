<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Limpieza periódica (cron, una vez al día o cada hora):
 *   php /ruta/al/proyecto/database/limpiar.php
 * - Tokens vencidos o usados hace más de 7 días.
 * - Sesiones: marca como revocadas las expiradas y borra las de más de 90 días.
 * - Intentos de acceso de más de 1 día.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$tokens = $pdo->exec('DELETE FROM tokens_usuario WHERE expira_en < NOW() - INTERVAL 7 DAY OR usado_en < NOW() - INTERVAL 7 DAY');
$expiradas = $pdo->exec('UPDATE sesiones_usuario SET revocada_en = NOW() WHERE revocada_en IS NULL AND (ultimo_uso < NOW() - INTERVAL '
    . SESION_ABSOLUTA . ' SECOND OR fecha_creacion < NOW() - INTERVAL ' . SESION_ABSOLUTA . ' SECOND)');
$viejas = $pdo->exec('DELETE FROM sesiones_usuario WHERE revocada_en IS NOT NULL AND revocada_en < NOW() - INTERVAL 90 DAY');
$intentos = $pdo->exec('DELETE FROM intentos_acceso WHERE fecha < NOW() - INTERVAL 1 DAY');

configuracion_guardar('sistema.ultima_limpieza', date('Y-m-d H:i:s'));

echo "Limpieza terminada: {$tokens} token(s), {$expiradas} sesión(es) expirada(s), {$viejas} sesión(es) vieja(s), {$intentos} intento(s).\n";
