<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/configuracion.php?seccion=pagos');

$accion = validar_enum($_POST['accion'] ?? null, ['guardar', 'probar', 'predeterminada']);
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('admin/configuracion.php?seccion=pagos');
}
$actor = Auth::requirePermiso('pagos.configurar');
$actorId = (int) $actor['id'];

if ($accion === 'predeterminada') {
    $elegida = post_texto('pasarela');
    $elegida = $elegida === '' ? '' : validar_enum($elegida, array_keys(PAGOS_PASARELAS));
    $anterior = configuracion_valor('pagos.predeterminada');
    if ($elegida === null || !pagos_guardar_predeterminada($elegida, $actorId)) {
        flash('error', 'Solo puedes elegir una pasarela activa y con sus llaves completas.');
        redirigir('admin/configuracion.php?seccion=pagos');
    }
    auditoria_registrar('pagos_predeterminada', 'configuracion', 'pagos.predeterminada', ['pagos.predeterminada' => $anterior], ['pagos.predeterminada' => $elegida]);
    flash('exito', $elegida === '' ? 'Sin pasarela predeterminada.' : 'Pasarela predeterminada: ' . PAGOS_PASARELAS[$elegida]['nombre'] . '.');
    redirigir('admin/configuracion.php?seccion=pagos');
}

$pasarela = validar_enum($_POST['pasarela'] ?? null, array_keys(PAGOS_PASARELAS));
if ($pasarela === null) {
    flash('error', 'Pasarela no válida.');
    redirigir('admin/configuracion.php?seccion=pagos');
}
$regreso = 'admin/configuracion.php?seccion=pagos&pasarela=' . $pasarela;

if ($accion === 'probar') {
    $r = pagos_probar($pasarela);
    if ($r['ok']) {
        configuracion_guardar("pagos.{$pasarela}.verificada_en", date('Y-m-d H:i:s'), $actorId);
        configuracion_guardar("pagos.{$pasarela}.cuenta", (string) ($r['cuenta'] ?? ''), $actorId);
    }
    auditoria_registrar('pagos_prueba', 'configuracion', "pagos.{$pasarela}", null, ['resultado' => $r['ok'] ? 'correcta' : 'fallida']);
    flash($r['ok'] ? 'exito' : 'error', $r['mensaje']);
    redirigir($regreso);
}

// guardar
$entrada = [
    'activa' => validar_casilla($_POST['activa'] ?? null),
    'modo' => post_texto('modo'),
    'borrar' => array_values(array_filter((array) ($_POST['borrar'] ?? []), 'is_string')),
];
foreach (PAGOS_PASARELAS[$pasarela]['campos'] as $campo => $c) {
    $entrada[$campo] = !empty($c['secreto']) ? trim(post_crudo($campo)) : post_texto($campo);
    if (strlen($entrada[$campo]) > (!empty($c['multilinea']) ? 4000 : 300)) {
        flash('error', 'El valor de «' . $c['etiqueta'] . '» es demasiado largo.');
        redirigir($regreso);
    }
}
$r = pagos_guardar($pasarela, $entrada, $actorId);
if (!$r['ok']) {
    flash('error', $r['error']);
    redirigir($regreso);
}
if ($r['despues'] !== []) {
    auditoria_registrar('pagos_configuracion_cambiada', 'configuracion', "pagos.{$pasarela}", $r['antes'], $r['despues']);
}
// Si se desactivó la predeterminada, deja de serlo.
if (configuracion_valor('pagos.predeterminada') === $pasarela && !in_array($pasarela, pagos_disponibles(), true)) {
    configuracion_guardar('pagos.predeterminada', '', $actorId);
}
flash('exito', PAGOS_PASARELAS[$pasarela]['nombre'] . ': configuración guardada.' . (pagos_estado($pasarela)['verificada_en'] === '' && $entrada['activa'] ? ' Usa «Probar conexión» para verificar las llaves.' : ''));
redirigir($regreso);
