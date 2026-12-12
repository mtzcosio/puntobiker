<?php
declare(strict_types=1);

/*
 * Reglas de protección de cuentas (funciones puras, sin BD, fáciles de probar).
 *  - Nadie puede suspenderse, eliminarse ni quitarse el rol a sí mismo.
 *  - El sistema nunca se queda sin un superadmin activo.
 *  - Solo un superadmin crea, asciende o gestiona cuentas de administración
 *    y edita la matriz de permisos.
 */

const REGLAS_ROL_SUPERADMIN = 'superadmin';

/** Acciones que un usuario no puede aplicarse a sí mismo. */
const REGLAS_ACCIONES_NO_PROPIAS = ['suspender', 'eliminar', 'cambiar_rol', 'restablecer_2fa', 'forzar_contrasena'];

/** Acciones que dejan al objetivo sin poder entrar como superadmin. */
const REGLAS_ACCIONES_QUE_QUITAN_SUPERADMIN = ['suspender', 'eliminar'];

function reglas_es_superadmin(array $usuario): bool
{
    return ($usuario['rol_clave'] ?? '') === REGLAS_ROL_SUPERADMIN;
}

/**
 * Valida una acción de un actor sobre otra cuenta.
 *
 * @param array{id:int,rol_clave:string} $actor
 * @param array{id:int,rol_clave:string,es_admin:int|bool,estatus:string} $objetivo
 * @param array{clave:string,es_admin:int|bool}|null $rolNuevo  Solo para 'cambiar_rol'.
 * @param int $superadminsActivos  Superadmins activos en el sistema (incluido el objetivo).
 * @return string|null  Mensaje de error, o null si está permitido.
 */
function reglas_validar_accion_usuario(array $actor, array $objetivo, string $accion, ?array $rolNuevo, int $superadminsActivos): ?string
{
    $mismo = (int) $actor['id'] === (int) $objetivo['id'];
    if ($mismo && in_array($accion, REGLAS_ACCIONES_NO_PROPIAS, true)) {
        return 'No puedes aplicar esta acción a tu propia cuenta.';
    }

    $objetivoEsAdmin = (bool) $objetivo['es_admin'];
    $nuevoEsAdmin = $rolNuevo !== null && (bool) $rolNuevo['es_admin'];
    if (($objetivoEsAdmin || $nuevoEsAdmin) && !$mismo && !reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede gestionar cuentas de administración.';
    }

    $objetivoEsSuperActivo = reglas_es_superadmin($objetivo) && ($objetivo['estatus'] ?? '') === 'activo';
    if ($objetivoEsSuperActivo) {
        $loPierde = in_array($accion, REGLAS_ACCIONES_QUE_QUITAN_SUPERADMIN, true)
            || ($accion === 'cambiar_rol' && ($rolNuevo['clave'] ?? '') !== REGLAS_ROL_SUPERADMIN);
        if ($loPierde && $superadminsActivos <= 1) {
            return 'El sistema debe conservar al menos un superadmin activo.';
        }
    }
    return null;
}

/** Validación al crear una cuenta con un rol dado. */
function reglas_validar_creacion(array $actor, array $rolNuevo): ?string
{
    if ((bool) $rolNuevo['es_admin'] && !reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede crear cuentas de administración.';
    }
    return null;
}

/** Validación para editar la matriz de permisos de un rol. */
function reglas_validar_edicion_matriz(array $actor, array $rol): ?string
{
    if (!reglas_es_superadmin($actor)) {
        return 'Solo un superadmin puede editar la matriz de permisos.';
    }
    if (($rol['clave'] ?? '') === REGLAS_ROL_SUPERADMIN) {
        return 'El rol superadmin siempre tiene todos los permisos.';
    }
    return null;
}
