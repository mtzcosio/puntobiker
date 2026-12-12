<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Integrantes: alta con o sin cuenta, invitación, baja/reactivación, roles y alcance a su propio club.

/** Club activo con su Administrador de Club (sesión iniciada como él). @return array{0:array,1:array} [club, presidente] */
function prueba_club_activo(): array
{
    static $super = null;
    $super ??= crear_usuario_prueba('superadmin');
    $presidente = crear_usuario_prueba('prospecto');
    $r = motoclub_solicitar($presidente, prueba_club_datos());
    if (!$r['ok'] || motoclub_aprobar($r['id'], $super, '') !== null) {
        throw new FalloPrueba('No se pudo preparar el club: ' . ($r['error'] ?? 'aprobación'));
    }
    // Su rol exige 2FA: sin él solo vería su perfil.
    db()->prepare('UPDATE usuarios SET totp_activado_en = NOW() WHERE id = ?')->execute([$presidente['id']]);
    $presidente = datos_usuario_por_id((int) $presidente['id']);
    simular_sesion($presidente);
    return [motoclub_obtener($r['id']), $presidente];
}

/** Pone una invitación con token conocido (el real solo viaja en el correo). */
function prueba_invitacion(int $integranteId, string $correo, string $vence = '+1 day'): string
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE integrantes SET correo_invitacion = ?, invitacion_hash = ?, invitacion_vence = ? WHERE id = ?')
        ->execute([$correo, tokens_hash($token), date('Y-m-d H:i:s', strtotime($vence)), $integranteId]);
    return $token;
}

function prueba_alta(array $club, array $actor, string $nombre = 'Juan Pérez'): int
{
    [$datos] = integrante_validar(['nombre' => $nombre, 'apodo' => 'El Lobo', 'cargo' => '']);
    return integrante_crear($club, $actor, $datos)['id'];
}

prueba_bd('Migración 012: columnas documentadas, usuario_vigente según estatus y plantilla de invitación', function (): void {
    $porNombre = array_column(db()->query('SHOW FULL COLUMNS FROM integrantes')->fetchAll(), null, 'Field');
    foreach (['correo_invitacion', 'invitacion_hash', 'invitacion_vence', 'usuario_vigente'] as $c) {
        afirmar(isset($porNombre[$c]) && $porNombre[$c]['Comment'] !== '', $c);
    }
    $expresion = (string) db()->query("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'integrantes' AND COLUMN_NAME = 'usuario_vigente'")->fetchColumn();
    afirmar(str_contains($expresion, 'estatus'), 'la columna calculada considera el estatus');
    afirmar_igual(1, (int) datos_plantilla('integrante_invitacion')['sistema']);
    $migracion = require RAIZ . '/database/migrate_012_integrantes.php';
    $migracion(db());
    afirmar_igual(1, (int) db()->query("SELECT COUNT(*) FROM plantillas_correo WHERE clave = 'integrante_invitacion'")->fetchColumn(), 'idempotente');
});

prueba_bd('Solo gestiona el Administrador de Club de un club activo; el miembro solo ve el directorio', function (): void {
    [$club, $presidente] = prueba_club_activo();
    afirmar_igual(null, integrante_puede_gestionar($club));
    afirmar(integrante_puede_gestionar(null) !== null, 'sin club');
    afirmar(integrante_puede_gestionar(['estatus' => 'suspendido'] + $club) !== null, 'club suspendido');
    afirmar(in_array('integrantes', array_column(menu_visibles('app'), 0), true), 'menú');

    $miembro = crear_usuario_prueba('miembro');
    simular_sesion($miembro);
    afirmar(integrante_puede_gestionar($club) !== null, 'miembro no gestiona');
    afirmar(is_array(Auth::requirePermiso('club.directorio.ver')), 'miembro ve el directorio');
    $prospecto = crear_usuario_prueba('prospecto');
    simular_sesion($prospecto);
    afirmar_excepcion(AccesoDenegado::class, fn () => Auth::requirePermiso('club.directorio.ver'), 'prospecto sin directorio');

    $endpoint = (string) file_get_contents(RAIZ . '/auth/integrantes.php');
    afirmar(str_contains($endpoint, "Auth::requirePermiso('club.integrantes.gestionar')") && str_contains($endpoint, "motoclub_de_usuario((int) \$actor['id'])"), 'endpoint: permiso y club desde la sesión');
});

prueba('Validación de nombre, apodo y cargo', function (): void {
    afirmar(integrante_validar(['nombre' => 'José Ñúñez', 'apodo' => '', 'cargo' => 'Tesorero'])[0] !== null);
    afirmar_igual(null, integrante_validar(['nombre' => 'X'])[0], 'nombre corto');
    afirmar_igual(null, integrante_validar(['nombre' => 'Juan 2'])[0], 'números');
    afirmar_igual(null, integrante_validar(['nombre' => 'Juan', 'apodo' => str_repeat('a', 61)])[0], 'apodo largo');
    afirmar_igual(null, integrante_validar(['nombre' => 'Juan', 'cargo' => "a\nb"])[0], 'cargo multilínea');
});

prueba_bd('Alta sin cuenta, edición y alcance: un club no ve ni toca integrantes de otro (IDOR)', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Carlos Ruiz');
    $i = integrante_obtener($id, (int) $club['id']);
    afirmar_igual('activo', $i['estatus']);
    afirmar_igual(null, $i['usuario_id']);
    afirmar_igual('sin_cuenta', integrante_estado_cuenta($i));

    afirmar_igual(null, integrante_editar($club, $presidente, $id, ['nombre' => 'Carlos Ruiz', 'apodo' => 'Charly', 'cargo' => 'Tesorero']));
    afirmar_igual('Tesorero', integrante_obtener($id, (int) $club['id'])['cargo']);

    [$otroClub, $otroPresidente] = prueba_club_activo();
    afirmar_igual(null, integrante_obtener($id, (int) $otroClub['id']), 'no se ve desde otro club');
    afirmar(integrante_editar($otroClub, $otroPresidente, $id, ['nombre' => 'Hackeado', 'apodo' => '', 'cargo' => '']) !== null, 'no se edita');
    afirmar(integrante_baja($otroClub, $otroPresidente, $id) !== null, 'no se da de baja');
    afirmar(integrante_invitar($otroClub, $otroPresidente, $id, 'x@ejemplo.test') !== null, 'no se invita');
    afirmar_igual('Carlos Ruiz', integrante_obtener($id, (int) $club['id'])['nombre']);
    $nombres = array_column(integrante_listar((int) $otroClub['id'], ['estatus' => 'todos']), 'nombre');
    afirmar(!in_array('Carlos Ruiz', $nombres, true), 'la lista es solo de su club');
});

prueba_bd('Invitación: correo válido, sin repetir en el club y con tope diario', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $a = prueba_alta($club, $presidente, 'Ana Gómez');
    $b = prueba_alta($club, $presidente, 'Beto Díaz');
    afirmar(integrante_invitar($club, $presidente, $a, 'no-es-correo') !== null, 'correo inválido');
    afirmar_igual(null, integrante_invitar($club, $presidente, $a, 'ana@ejemplo.test'));
    $i = integrante_obtener($a, (int) $club['id']);
    afirmar_igual('invitado', integrante_estado_cuenta($i));
    afirmar(strlen((string) $i['invitacion_hash']) === 64, 'solo se guarda el hash');
    afirmar(integrante_invitar($club, $presidente, $b, 'ana@ejemplo.test') !== null, 'mismo correo en otro integrante del club');
    afirmar(integrante_invitar($club, $presidente, $a, 'ana@ejemplo.test') === null, 'reenviar al mismo integrante sí');
    afirmar_igual(null, integrante_cancelar_invitacion($club, $presidente, $a));
    afirmar_igual('sin_cuenta', integrante_estado_cuenta(integrante_obtener($a, (int) $club['id'])));
    afirmar(integrante_cancelar_invitacion($club, $presidente, $a) !== null, 'nada que cancelar');

    $ins = db()->prepare("INSERT INTO auditoria (usuario_id, accion, entidad, ip_hash, fecha) VALUES (?, 'integrante_invitado', 'integrantes', '', NOW())");
    for ($n = 0; $n < INTEGRANTE_INVITACIONES_DIA; $n++) {
        $ins->execute([$presidente['id']]);
    }
    afirmar(str_contains((string) integrante_invitar($club, $presidente, $b, 'beto@ejemplo.test'), 'máximo'), 'tope diario');
});

prueba_bd('Aceptar: solo con la cuenta del correo invitado, una sola vez y sin vencer; Prospecto pasa a Miembro', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Diego Luna');
    $persona = crear_usuario_prueba('prospecto', ['email' => 'diego_' . bin2hex(random_bytes(3)) . '@ejemplo.test']);
    $intruso = crear_usuario_prueba('prospecto');

    $vencido = prueba_invitacion($id, $persona['email'], '-1 minute');
    afirmar(integrante_aceptar($vencido, $persona) !== null, 'vencida');
    $token = prueba_invitacion($id, $persona['email']);
    afirmar(integrante_invitacion($token) !== null, 'vigente');
    afirmar(integrante_aceptar('zz', $persona) !== null, 'token con formato inválido');
    simular_sesion($intruso);
    afirmar(str_contains((string) integrante_aceptar($token, $intruso), 'otro correo'), 'otra cuenta no la usa');

    simular_sesion($persona);
    afirmar_igual(null, integrante_aceptar($token, $persona));
    $i = integrante_obtener($id, (int) $club['id']);
    afirmar_igual((int) $persona['id'], (int) $i['usuario_id']);
    afirmar_igual(null, $i['invitacion_hash'], 'el token se consume');
    afirmar_igual('miembro', datos_usuario_por_id((int) $persona['id'])['rol_clave']);
    afirmar(Auth::user() !== null, 'quien acepta sigue con su sesión (rol nuevo)');
    afirmar(integrante_aceptar($token, $persona) !== null, 'no se usa dos veces');
    afirmar_igual((int) $club['id'], (int) motoclub_de_usuario((int) $persona['id'])['id']);

    // Ya pertenece a un club: otra invitación no lo mueve.
    [$otroClub, $otroPresidente] = prueba_club_activo();
    $otro = prueba_alta($otroClub, $otroPresidente, 'Diego Luna');
    $token2 = prueba_invitacion($otro, $persona['email']);
    afirmar(str_contains((string) integrante_aceptar($token2, $persona), 'un solo club') || str_contains((string) integrante_aceptar($token2, $persona), 'Ya perteneces'), 'un club por cuenta');
});

prueba_bd('Baja: inactivo, cuenta a Prospecto con sesiones cerradas y libre para otro club; reactivar respeta un club por cuenta', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Elena Mora');
    $persona = crear_usuario_prueba('prospecto');
    $token = prueba_invitacion($id, $persona['email']);
    simular_sesion($persona);
    afirmar_igual(null, integrante_aceptar($token, $persona));
    afirmar(sesiones_vigente((int) $persona['id']), 'con sesión abierta');

    simular_sesion($presidente);
    afirmar_igual(null, integrante_baja($club, $presidente, $id));
    afirmar_igual('inactivo', integrante_obtener($id, (int) $club['id'])['estatus']);
    afirmar_igual('prospecto', datos_usuario_por_id((int) $persona['id'])['rol_clave']);
    afirmar(!sesiones_vigente((int) $persona['id']), 'sesiones cerradas');
    afirmar_igual(null, motoclub_de_usuario((int) $persona['id']), 'ya no pertenece');
    afirmar(integrante_baja($club, $presidente, $id) !== null, 'no se da de baja dos veces');

    // Se une a otro club; reactivarla en el primero ya no es posible.
    [$otroClub, $otroPresidente] = prueba_club_activo();
    $nuevo = prueba_alta($otroClub, $otroPresidente, 'Elena Mora');
    $token2 = prueba_invitacion($nuevo, $persona['email']);
    $persona = datos_usuario_por_id((int) $persona['id']);
    simular_sesion($persona);
    afirmar_igual(null, integrante_aceptar($token2, $persona));
    simular_sesion($presidente);
    afirmar(str_contains((string) integrante_reactivar($club, $presidente, $id), 'otro motoclub'), 'no se reactiva');

    // Un integrante sin cuenta se reactiva sin problema.
    $sinCuenta = prueba_alta($club, $presidente, 'Fermín Paz');
    integrante_baja($club, $presidente, $sinCuenta);
    afirmar_igual(null, integrante_reactivar($club, $presidente, $sinCuenta));
    afirmar_igual('activo', integrante_obtener($sinCuenta, (int) $club['id'])['estatus']);
});

prueba_bd('Roles: el club asigna Miembro u Oficial de Ruta; no su propio rol, ni el de cuentas de administración, ni la baja de sí mismo', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Gabriel Soto');
    $persona = crear_usuario_prueba('prospecto');
    $token = prueba_invitacion($id, $persona['email']);
    simular_sesion($persona);
    integrante_aceptar($token, $persona);
    simular_sesion($presidente);
    $datos = ['nombre' => 'Gabriel Soto', 'apodo' => '', 'cargo' => 'Capitán de ruta'];

    afirmar_igual(null, integrante_editar($club, $presidente, $id, $datos, 'oficial_ruta'));
    afirmar_igual('oficial_ruta', datos_usuario_por_id((int) $persona['id'])['rol_clave']);
    afirmar_igual('Rol no permitido.', integrante_editar($club, $presidente, $id, $datos, 'admin_club'));
    afirmar_igual('Rol no permitido.', integrante_editar($club, $presidente, $id, $datos, 'superadmin'));

    $propio = motoclub_integrante_de_usuario((int) $presidente['id']);
    afirmar(integrante_editar($club, $presidente, (int) $propio['id'], ['nombre' => 'Presidente', 'apodo' => '', 'cargo' => 'Presidente'], 'miembro') !== null, 'su propio rol');
    afirmar(integrante_baja($club, $presidente, (int) $propio['id']) !== null, 'no se da de baja a sí mismo');
    afirmar_igual('admin_club', datos_usuario_por_id((int) $presidente['id'])['rol_clave']);

    // Otro Administrador de Club del mismo club: solo lo gestiona el superadmin.
    $coAdmin = crear_usuario_prueba('admin_club');
    db()->prepare("INSERT INTO integrantes (motoclub_id, usuario_id, nombre, cargo) VALUES (?, ?, 'Co Admin', 'Secretario')")->execute([$club['id'], $coAdmin['id']]);
    $coId = (int) db()->lastInsertId();
    afirmar(integrante_baja($club, $presidente, $coId) !== null, 'no da de baja a otro administrador');
    afirmar(integrante_editar($club, $presidente, $coId, ['nombre' => 'Co Admin', 'apodo' => '', 'cargo' => 'Secretario'], 'miembro') !== null, 'no le cambia el rol');
    afirmar_igual(null, integrante_editar($club, $presidente, $coId, ['nombre' => 'Co Admin', 'apodo' => 'Co', 'cargo' => 'Secretario']), 'sus datos de integrante sí');
});

prueba_bd('Desde el panel: ve y acepta la invitación de su correo verificado sin el enlace; rechazarla la invalida', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Iris Campos');
    $persona = crear_usuario_prueba('prospecto');
    prueba_invitacion($id, $persona['email']);
    $intruso = crear_usuario_prueba('prospecto');

    // Sin correo verificado no ve nada (el correo verificado prueba que es su dueña).
    db()->prepare('UPDATE usuarios SET email_verificado_en = NULL WHERE id = ?')->execute([$persona['id']]);
    afirmar_igual([], integrante_invitaciones_para(datos_usuario_por_id((int) $persona['id'])));
    db()->prepare('UPDATE usuarios SET email_verificado_en = NOW() WHERE id = ?')->execute([$persona['id']]);
    $persona = datos_usuario_por_id((int) $persona['id']);

    $lista = integrante_invitaciones_para($persona);
    afirmar_igual(1, count($lista));
    afirmar_igual($club['nombre'], $lista[0]['club_nombre']);
    afirmar_igual([], integrante_invitaciones_para($intruso), 'otra cuenta no la ve');
    afirmar(integrante_aceptar_desde_panel($id, $intruso) !== null, 'otra cuenta no la acepta por id');
    afirmar(integrante_rechazar_invitacion($id, $intruso) !== null, 'otra cuenta no la rechaza');

    simular_sesion($persona);
    afirmar_igual(null, integrante_aceptar_desde_panel($id, $persona));
    afirmar_igual((int) $club['id'], (int) motoclub_de_usuario((int) $persona['id'])['id']);
    afirmar_igual('miembro', datos_usuario_por_id((int) $persona['id'])['rol_clave']);
    afirmar_igual([], integrante_invitaciones_para($persona), 'ya no está pendiente');

    // Rechazo
    simular_sesion($presidente);
    $otro = prueba_alta($club, $presidente, 'Jorge Ríos');
    $invitado = crear_usuario_prueba('prospecto');
    prueba_invitacion($otro, $invitado['email']);
    simular_sesion($invitado);
    afirmar_igual(null, integrante_rechazar_invitacion($otro, $invitado));
    afirmar_igual('sin_cuenta', integrante_estado_cuenta(integrante_obtener($otro, (int) $club['id'])));
    afirmar(integrante_aceptar_desde_panel($otro, $invitado) !== null, 'rechazada ya no se acepta');
    afirmar_igual(null, motoclub_de_usuario((int) $invitado['id']));
});
