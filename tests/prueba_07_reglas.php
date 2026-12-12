<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Reglas: "no a uno mismo", "siempre un superadmin", solo superadmin gestiona admins.

$super = ['id' => 1, 'rol_clave' => 'superadmin', 'es_admin' => 1, 'estatus' => 'activo'];
$super2 = ['id' => 2, 'rol_clave' => 'superadmin', 'es_admin' => 1, 'estatus' => 'activo'];
$admin = ['id' => 3, 'rol_clave' => 'admin', 'es_admin' => 1, 'estatus' => 'activo'];
$miembro = ['id' => 4, 'rol_clave' => 'miembro', 'es_admin' => 0, 'estatus' => 'activo'];
$rolMiembro = ['clave' => 'miembro', 'es_admin' => 0];
$rolAdmin = ['clave' => 'admin', 'es_admin' => 1];
$rolSuper = ['clave' => 'superadmin', 'es_admin' => 1];

prueba('Nadie se suspende, elimina ni cambia el rol a sí mismo', function () use ($super, $admin, $rolMiembro): void {
    foreach (['suspender', 'eliminar', 'restablecer_2fa', 'forzar_contrasena'] as $accion) {
        afirmar(reglas_validar_accion_usuario($super, $super, $accion, null, 5) !== null, $accion);
        afirmar(reglas_validar_accion_usuario($admin, $admin, $accion, null, 5) !== null, $accion . ' (admin)');
    }
    afirmar(reglas_validar_accion_usuario($super, $super, 'cambiar_rol', $rolMiembro, 5) !== null, 'cambiar_rol');
    afirmar_igual(null, reglas_validar_accion_usuario($super, $super, 'cerrar_sesiones', null, 5), 'cerrar sus sesiones sí');
});

prueba('Nunca sin superadmin activo', function () use ($super, $super2, $rolMiembro, $rolSuper): void {
    afirmar(reglas_validar_accion_usuario($super2, $super, 'suspender', null, 1) !== null, 'suspender al último');
    afirmar(reglas_validar_accion_usuario($super2, $super, 'eliminar', null, 1) !== null, 'eliminar al último');
    afirmar(reglas_validar_accion_usuario($super2, $super, 'cambiar_rol', $rolMiembro, 1) !== null, 'degradar al último');
    afirmar_igual(null, reglas_validar_accion_usuario($super2, $super, 'suspender', null, 2), 'con dos sí');
    afirmar_igual(null, reglas_validar_accion_usuario($super2, $super, 'cambiar_rol', $rolSuper, 1), 'mismo rol no lo quita');
    $suspendido = ['estatus' => 'suspendido'] + $super;
    afirmar_igual(null, reglas_validar_accion_usuario($super2, $suspendido, 'eliminar', null, 1), 'uno suspendido no cuenta');
});

prueba('Solo un superadmin crea, asciende o gestiona cuentas admin', function () use ($super, $admin, $miembro, $rolAdmin, $rolMiembro): void {
    $otroAdmin = ['id' => 9] + $admin;
    afirmar(reglas_validar_accion_usuario($admin, $miembro, 'cambiar_rol', $rolAdmin, 1) !== null, 'admin asciende');
    afirmar(reglas_validar_accion_usuario($admin, $otroAdmin, 'suspender', null, 1) !== null, 'admin suspende admin');
    afirmar_igual(null, reglas_validar_accion_usuario($admin, $miembro, 'suspender', null, 1), 'admin suspende miembro');
    afirmar_igual(null, reglas_validar_accion_usuario($super, $miembro, 'cambiar_rol', $rolAdmin, 1), 'super asciende');
    afirmar(reglas_validar_creacion($admin, $rolAdmin) !== null, 'admin crea admin');
    afirmar_igual(null, reglas_validar_creacion($admin, $rolMiembro));
    afirmar_igual(null, reglas_validar_creacion($super, $rolAdmin));
});

prueba('Solo superadmin edita la matriz; el rol superadmin no se edita', function () use ($super, $admin): void {
    afirmar(reglas_validar_edicion_matriz($admin, ['clave' => 'miembro']) !== null);
    afirmar(reglas_validar_edicion_matriz($super, ['clave' => 'superadmin']) !== null);
    afirmar_igual(null, reglas_validar_edicion_matriz($super, ['clave' => 'miembro']));
});

prueba_bd('Conteo real de superadmins activos', function (): void {
    $antes = datos_contar_superadmins_activos();
    crear_usuario_prueba('superadmin');
    crear_usuario_prueba('superadmin', ['estatus' => 'suspendido']);
    afirmar_igual($antes + 1, datos_contar_superadmins_activos());
});
