<?php
declare(strict_types=1);

/*
 * Autenticación y autorización. El usuario se relee de la BD en cada petición
 * (con caché solo dentro de la misma petición) y la sesión se cierra al
 * instante si la cuenta ya no está activa, cambió de rol o la sesión fue revocada.
 */

/** Falta un permiso: el manejador global responde 403. */
final class AccesoDenegado extends RuntimeException
{
}

/** Hace falta iniciar sesión: el manejador global redirige al login. */
final class SesionRequerida extends RuntimeException
{
    public function __construct(public readonly string $volver = '', string $mensaje = '')
    {
        parent::__construct($mensaje);
    }
}

/** Hay una restricción pendiente (2FA o contraseña): se redirige a $ruta. */
final class RedireccionRequerida extends RuntimeException
{
    public function __construct(public readonly string $ruta, string $mensaje = '')
    {
        parent::__construct($mensaje);
    }
}

final class Auth
{
    private static ?array $usuario = null;
    private static bool $cargado = false;
    /** @var array<string,true>|null */
    private static ?array $permisos = null;

    /** Usuario de la sesión actual, o null. */
    public static function user(): ?array
    {
        if (self::$cargado) {
            return self::$usuario;
        }
        self::$cargado = true;
        self::$usuario = null;

        $uid = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
        if ($uid <= 0) {
            return null;
        }

        $ahora = time();
        $usuario = datos_usuario_por_id($uid);
        $limiteInactividad = ($usuario !== null && (int) $usuario['es_admin'] === 1) ? SESION_INACTIVIDAD_ADMIN : SESION_INACTIVIDAD_USUARIO;
        $motivo = match (true) {
            $usuario === null => 'cuenta',
            $usuario['estatus'] !== 'activo' => 'cuenta',
            (int) $usuario['rol_id'] !== (int) ($_SESSION['rol_id'] ?? 0) => 'rol',
            $ahora - (int) ($_SESSION['inicio'] ?? 0) > SESION_ABSOLUTA => 'expirada',
            $ahora - (int) ($_SESSION['ultima_actividad'] ?? 0) > $limiteInactividad => 'expirada',
            !sesiones_vigente($uid) => 'revocada',
            default => null,
        };
        if ($motivo !== null) {
            self::cerrarSesionLocal();
            flash('aviso', match ($motivo) {
                'expirada' => 'Tu sesión expiró. Vuelve a iniciar sesión.',
                'rol' => 'Tus permisos cambiaron. Vuelve a iniciar sesión.',
                default => 'Tu sesión se cerró. Vuelve a iniciar sesión.',
            });
            return null;
        }
        $_SESSION['ultima_actividad'] = $ahora;
        self::$usuario = $usuario;
        return $usuario;
    }

    public static function isActive(): bool
    {
        return self::user() !== null;
    }

    public static function esAdmin(): bool
    {
        $u = self::user();
        return $u !== null && (int) $u['es_admin'] === 1;
    }

    /**
     * Exige sesión iniciada. Además, mientras la cuenta tenga una restricción
     * pendiente (2FA obligatorio para admins o cambio de contraseña forzado),
     * solo deja entrar a la página de perfil, salvo que $permitirRestringido.
     */
    public static function requireUser(bool $permitirRestringido = false): array
    {
        $usuario = self::user();
        if ($usuario === null) {
            throw new SesionRequerida(self::rutaActual());
        }
        if (!$permitirRestringido) {
            $restriccion = self::restriccionPendiente($usuario);
            if ($restriccion !== null) {
                throw new RedireccionRequerida(self::rutaPerfil($usuario), $restriccion);
            }
        }
        return $usuario;
    }

    /** Exige un rol con acceso al panel de administración. */
    public static function requireAdmin(bool $permitirRestringido = false): array
    {
        $usuario = self::requireUser($permitirRestringido);
        if ((int) $usuario['es_admin'] !== 1) {
            throw new AccesoDenegado('Se requiere un rol de administración.');
        }
        return $usuario;
    }

    /** Exige un permiso concreto. Las páginas de admin/ lo llaman en su primera línea útil. */
    public static function requirePermiso(string $permiso, bool $permitirRestringido = false): array
    {
        $usuario = self::requireUser($permitirRestringido);
        if (!self::tienePermiso($permiso)) {
            auditoria_registrar('acceso_denegado', 'permiso', null, null, ['permiso' => $permiso, 'ruta' => self::rutaActual()]);
            throw new AccesoDenegado('Falta el permiso ' . $permiso);
        }
        return $usuario;
    }

    public static function tienePermiso(string $permiso): bool
    {
        $usuario = self::user();
        if ($usuario === null) {
            return false;
        }
        if (self::$permisos === null) {
            self::$permisos = array_fill_keys(datos_permisos_de_rol((int) $usuario['rol_id']), true);
        }
        return isset(self::$permisos[$permiso]);
    }

    /** ¿Qué impide usar el sistema con normalidad? null si nada. */
    public static function restriccionPendiente(array $usuario): ?string
    {
        if ((int) $usuario['debe_cambiar_contrasena'] === 1) {
            return 'Debes cambiar tu contraseña antes de continuar.';
        }
        if (empty($usuario['totp_activado_en']) && self::exigeDosPasos($usuario)) {
            return 'Tu rol exige la verificación en dos pasos. Actívala para continuar.';
        }
        return null;
    }

    /**
     * ¿Está activo el 2FA obligatorio (roles de administración y roles con exige_2fa)?
     * Se puede desactivar temporalmente con APP_2FA_OBLIGATORIO=0 en database/.env,
     * pero en producción SIEMPRE es obligatorio.
     */
    public static function dosPasosObligatorio(): bool
    {
        return es_produccion() || entorno('APP_2FA_OBLIGATORIO', '1') !== '0';
    }

    /**
     * ¿Este usuario está obligado a usar 2FA? Siempre los roles de administración;
     * los demás, si su rol lo exige (roles.exige_2fa, p. ej. Administrador de Club).
     */
    public static function exigeDosPasos(array $usuario): bool
    {
        return ((int) $usuario['es_admin'] === 1 || (int) ($usuario['exige_2fa'] ?? 0) === 1) && self::dosPasosObligatorio();
    }

    public static function rutaPerfil(array $usuario): string
    {
        return (int) $usuario['es_admin'] === 1 ? 'admin/perfil.php' : 'app/perfil.php';
    }

    public static function rutaInicio(array $usuario): string
    {
        return (int) $usuario['es_admin'] === 1 ? 'admin/index.php' : 'app/index.php';
    }

    /**
     * Inicia la sesión de un usuario ya autenticado (contraseña y, si aplica, 2FA).
     * Regenera el id de sesión y el token CSRF.
     */
    public static function iniciarSesion(array $usuario): void
    {
        $id = (int) $usuario['id'];
        $esAdmin = (int) $usuario['es_admin'] === 1;
        $dispositivoConocido = sesiones_dispositivo_conocido($id);

        unset($_SESSION['2fa_pendiente']);
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        $_SESSION['rol_id'] = (int) $usuario['rol_id'];
        $_SESSION['inicio'] = time();
        $_SESSION['ultima_actividad'] = time();
        csrf_renovar();
        sesiones_registrar($id);
        db()->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?')->execute([$id]);
        self::reiniciarCache();

        auditoria_registrar('login_correcto', 'usuarios', $id, null, ['dos_pasos' => !empty($usuario['totp_activado_en'])], $id);

        if ($esAdmin && !$dispositivoConocido) {
            correo_enviar_plantilla('nuevo_inicio', (string) $usuario['email'], [
                'nombre' => (string) $usuario['nombre'],
                'fecha' => date('d/m/Y H:i'),
                'agente' => sesiones_describir_agente(agente_cliente()),
                'enlace' => url_absoluta('admin/sesiones.php'),
            ]);
        }
    }

    /** Cierra la sesión: revoca en BD, vacía $_SESSION, borra la cookie y destruye. */
    public static function logout(): void
    {
        $uid = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
        if ($uid !== null) {
            auditoria_registrar('logout', 'usuarios', $uid, null, null, $uid);
        }
        self::cerrarSesionLocal();
    }

    /** Termina la sesión sin auditar (expiración, revocación). Deja una sesión nueva vacía para el flash. */
    private static function cerrarSesionLocal(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!empty($_SESSION['uid'])) {
                try {
                    sesiones_revocar_actual();
                } catch (PDOException $e) {
                    if (Database::esFalloDeConexion($e)) {
                        throw $e;
                    }
                }
            }
            session_regenerate_id(true);
            sesion_destruir();
            // Sesión nueva y vacía para poder mostrar el aviso (flash) en la siguiente página.
            if (!headers_sent()) {
                sesion_iniciar();
            } else {
                $_SESSION = [];
            }
        }
        self::reiniciarCache();
    }

    public static function reiniciarCache(): void
    {
        self::$usuario = null;
        self::$cargado = false;
        self::$permisos = null;
    }

    /** Ruta interna actual (para volver tras el login). */
    public static function rutaActual(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $base = BASE_URL . '/';
        if ($uri !== '' && str_starts_with($uri, $base)) {
            $ruta = substr($uri, strlen($base));
            return ruta_interna_valida($ruta) ? $ruta : '';
        }
        return '';
    }
}
