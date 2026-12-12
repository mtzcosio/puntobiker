<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Invitaciones de un motoclub para la cuenta de la sesión actual:
 * - con el token del enlace del correo (unirse.php), o
 * - desde el panel (app/motoclub.php), por id, si la invitación es para su correo verificado.
 */

$token = post_texto('token');
$desdePanel = $token === '';
$regreso = $desdePanel ? 'app/motoclub.php' : (tokens_formato_valido($token) ? 'unirse.php?token=' . $token : 'index.php');
post_exigir($regreso);
$accion = validar_enum($_POST['accion'] ?? 'aceptar', ['aceptar', 'rechazar']);
$usuario = Auth::requireUser();

if ($accion === null || ($accion === 'rechazar' && !$desdePanel)) {
    flash('error', 'Acción no válida.');
    redirigir($regreso);
}
if (limite_bloqueado('unirse', (string) $usuario['id'])) {
    flash('error', 'Demasiados intentos. Espera unos minutos.');
    redirigir($regreso);
}

$id = (int) (validar_entero($_POST['id'] ?? null, 1) ?? 0);
$error = match (true) {
    !$desdePanel => integrante_aceptar($token, $usuario),
    $accion === 'rechazar' => integrante_rechazar_invitacion($id, $usuario),
    default => integrante_aceptar_desde_panel($id, $usuario),
};
if ($error !== null) {
    limite_fallo('unirse', (string) $usuario['id']);
    auditoria_registrar('accion_rechazada', 'integrantes', $id ?: null, null, ['accion' => $accion . '_invitacion', 'motivo' => $error]);
    flash('error', $error);
    redirigir($regreso);
}
flash('exito', $accion === 'rechazar' ? 'Rechazaste la invitación.' : '¡Bienvenido! Tu cuenta ya está ligada a tu motoclub.');
redirigir('app/motoclub.php');
