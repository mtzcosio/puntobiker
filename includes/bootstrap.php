<?php
declare(strict_types=1);

/*
 * Arranque común de toda página y endpoint:
 *   require __DIR__ . '/../includes/bootstrap.php';
 * Carga configuración, BD, módulos, Auth, el manejador global de errores y la sesión.
 */

require_once __DIR__ . '/../config.php';
require_once RAIZ . '/database/Database.php';
require_once RAIZ . '/includes/seguridad.php';
require_once RAIZ . '/includes/validar.php';
require_once RAIZ . '/includes/sanitizar.php';
require_once RAIZ . '/includes/cifrado.php';
require_once RAIZ . '/includes/contrasenas.php';
require_once RAIZ . '/includes/totp.php';
require_once RAIZ . '/includes/tokens.php';
require_once RAIZ . '/includes/auditoria.php';
require_once RAIZ . '/includes/sesiones.php';
require_once RAIZ . '/includes/reglas.php';
require_once RAIZ . '/includes/datos.php';
require_once RAIZ . '/includes/archivos.php';
require_once RAIZ . '/includes/repositorio.php';
require_once RAIZ . '/includes/pagos.php';
require_once RAIZ . '/includes/webhooks.php';
require_once RAIZ . '/includes/contacto.php';
require_once RAIZ . '/includes/legales.php';
require_once RAIZ . '/includes/motoclubs.php';
require_once RAIZ . '/includes/ficha_motoclub.php';
require_once RAIZ . '/includes/integrantes.php';
require_once RAIZ . '/includes/expedientes.php';
require_once RAIZ . '/includes/emergencia.php';
require_once RAIZ . '/includes/motos.php';
require_once RAIZ . '/includes/retos.php';
require_once RAIZ . '/includes/smtp.php';
require_once RAIZ . '/includes/correo.php';
require_once RAIZ . '/includes/layout.php';
require_once RAIZ . '/includes/pagina_publica.php';
require_once RAIZ . '/app/Core/Auth.php';

/**
 * Manejador global: 503 si la BD no responde, redirección si falta sesión,
 * 403 si falta permiso y 500 para lo demás. El detalle va solo al log.
 */
function errores_manejar(Throwable $e): void
{
    if (Database::esFalloDeConexion($e)) {
        Database::responder503($e);
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine() . "\n");
        exit(1);
    }
    try {
        if ($e instanceof SesionRequerida) {
            flash('info', $e->getMessage() !== '' ? $e->getMessage() : 'Inicia sesión para continuar.');
            $volver = $e->volver !== '' ? '?volver=' . rawurlencode($e->volver) : '';
            redirigir('login.php' . $volver);
        }
        if ($e instanceof RedireccionRequerida) {
            flash('aviso', $e->getMessage());
            redirigir($e->ruta);
        }
        if ($e instanceof AccesoDenegado) {
            pagina_error(403);
        }
        error_log('[error] ' . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
        pagina_error(500);
    } catch (Throwable $interno) {
        if (Database::esFalloDeConexion($interno)) {
            Database::responder503($interno);
        }
        error_log('[error] Falló la página de error: ' . $interno->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo 'Error del servidor.';
    }
}

set_exception_handler('errores_manejar');

// Avisos y advertencias de PHP también se tratan como errores (se registran y dan 500).
set_error_handler(static function (int $nivel, string $mensaje, string $archivo, int $linea): bool {
    if (!(error_reporting() & $nivel)) {
        return false;
    }
    throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea);
});

// Los webhooks (y otras llamadas máquina a máquina) definen SIN_SESION: no usan cookie ni sesión.
if (PHP_SAPI !== 'cli' && !defined('SIN_SESION')) {
    sesion_iniciar();
}
