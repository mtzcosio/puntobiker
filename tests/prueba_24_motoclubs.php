<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Motoclubs: solicitud de alta, revisión manual, un club por cuenta y 2FA por rol.

/** Datos válidos de una solicitud (se pueden sobrescribir). */
function prueba_club_datos(array $cambios = []): array
{
    [$datos, $error] = motoclub_validar(array_merge([
        'nombre' => 'Club Prueba ' . bin2hex(random_bytes(3)),
        'siglas' => 'CP',
        'lema' => 'Rodar juntos',
        'descripcion' => "Primera línea\nSegunda línea",
        'ciudad' => 'Hermosillo',
        'estado' => 'Sonora',
        'anio_fundacion' => '2010',
        'cargo' => 'Presidente',
        'telefono' => '662 123 4567',
    ], $cambios), true);
    if ($datos === null) {
        throw new FalloPrueba('Datos de prueba inválidos: ' . $error);
    }
    return $datos;
}

prueba_bd('Migración 011: tablas y columnas documentadas, permiso, plantillas y 2FA de Administrador de Club', function (): void {
    foreach (['motoclubs', 'integrantes'] as $tabla) {
        foreach (db()->query("SHOW FULL COLUMNS FROM {$tabla}")->fetchAll() as $c) {
            afirmar($c['Comment'] !== '', "comentario de {$tabla}.{$c['Field']}");
        }
    }
    afirmar_igual(1, (int) datos_rol_por_clave('admin_club')['exige_2fa'], 'admin_club exige 2FA');
    afirmar_igual(0, (int) datos_rol_por_clave('miembro')['exige_2fa'], 'miembro no');
    $st = db()->query("SELECT clave, sistema FROM plantillas_correo WHERE clave LIKE 'motoclub\\_%'");
    afirmar_igual(['motoclub_aprobado' => 1, 'motoclub_rechazado' => 1, 'motoclub_solicitud' => 1], array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR)));
    afirmar(in_array('motoclubs.solicitar', datos_permisos_de_rol((int) datos_rol_por_clave('prospecto')['id']), true), 'prospecto puede solicitar');
    afirmar(!in_array('motoclubs.gestionar', datos_permisos_de_rol((int) datos_rol_por_clave('prospecto')['id']), true), 'prospecto no revisa');

    // Idempotente y sin pisar lo que cambió el superadmin.
    db()->exec("UPDATE roles SET exige_2fa = 0 WHERE clave = 'admin_club'");
    $migracion = require RAIZ . '/database/migrate_011_motoclubs.php';
    $migracion(db());
    afirmar_igual(0, (int) datos_rol_por_clave('admin_club')['exige_2fa'], 'respeta el cambio del panel');
    db()->exec("UPDATE roles SET exige_2fa = 1 WHERE clave = 'admin_club'");
});

prueba_bd('2FA por rol: Administrador de Club queda restringido sin 2FA; el superadmin puede hacerlo opcional', function (): void {
    $presidente = crear_usuario_prueba('admin_club');
    $miembro = crear_usuario_prueba('miembro');
    afirmar(Auth::exigeDosPasos($presidente), 'exige');
    afirmar(Auth::restriccionPendiente($presidente) !== null, 'restringido sin 2FA');
    afirmar(!Auth::exigeDosPasos($miembro), 'miembro no');
    afirmar_igual('app/perfil.php', Auth::rutaPerfil($presidente), 'lo manda a su perfil de la app');

    db()->exec("UPDATE roles SET exige_2fa = 0 WHERE clave = 'admin_club'");
    $presidente = datos_usuario_por_id((int) $presidente['id']);
    afirmar(!Auth::exigeDosPasos($presidente), 'ya es opcional');
    afirmar_igual(null, Auth::restriccionPendiente($presidente));
    db()->exec("UPDATE roles SET exige_2fa = 1 WHERE clave = 'admin_club'");

    // Un rol de administración lo exige aunque su columna diga 0.
    $admin = crear_usuario_prueba('admin');
    afirmar_igual(0, (int) $admin['exige_2fa']);
    afirmar(Auth::exigeDosPasos($admin), 'admin siempre');
});

prueba('Validación: estado de la lista, teléfono, año y campos de una línea', function (): void {
    $base = ['nombre' => 'Águilas', 'ciudad' => 'León', 'estado' => 'Guanajuato', 'telefono' => '+52 477 000 0000'];
    [$ok] = motoclub_validar($base, true);
    afirmar_igual('Presidente', $ok['cargo_solicitante'], 'cargo por defecto');
    afirmar_igual('+524770000000', $ok['telefono']);
    afirmar_igual(null, $ok['anio_fundacion']);
    afirmar_igual(null, motoclub_validar(['estado' => 'Texas'] + $base, true)[0], 'estado fuera de la lista');
    afirmar_igual(null, motoclub_validar(['telefono' => '123'] + $base, true)[0], 'teléfono corto');
    afirmar(motoclub_validar(['telefono' => ''] + $base, false)[0] !== null, 'la edición no pide teléfono');
    afirmar_igual(null, motoclub_validar(['anio_fundacion' => '1800'] + $base, true)[0], 'año');
    afirmar_igual(null, motoclub_validar(['anio_fundacion' => (string) ((int) date('Y') + 1)] + $base, true)[0], 'año futuro');
    afirmar_igual(null, motoclub_validar(['lema' => "dos\nlíneas"] + $base, true)[0], 'lema de una línea');
    afirmar_igual(null, motoclub_validar(['nombre' => 'AB'] + $base, true)[0], 'nombre corto');
    afirmar_igual(null, motoclub_validar(['nombre' => ['x']] + $base, true)[0], 'arreglo en lugar de texto');
    afirmar_igual('Los Lobos MC', motoclub_validar(['nombre' => "  Los   Lobos\tMC "] + $base, true)[0]['nombre'], 'espacios');
});

prueba_bd('Solicitud: queda en revisión, una a la vez y sin nombres repetidos (ni con acentos o mayúsculas)', function (): void {
    $usuario = crear_usuario_prueba('prospecto');
    simular_sesion($usuario);
    $r = motoclub_solicitar($usuario, prueba_club_datos(['nombre' => 'Águilas del Desierto']));
    afirmar($r['ok'], $r['error'] ?? '');
    $club = motoclub_obtener($r['id']);
    afirmar_igual('revision', $club['estatus']);
    afirmar_igual((int) $usuario['id'], (int) $club['solicitante_id']);
    afirmar_igual(null, motoclub_de_usuario((int) $usuario['id']), 'todavía no es integrante');

    $otra = motoclub_solicitar($usuario, prueba_club_datos());
    afirmar(!$otra['ok'] && str_contains($otra['error'], 'en revisión'), 'una solicitud a la vez');

    $otro = crear_usuario_prueba('prospecto');
    $repetido = motoclub_solicitar($otro, prueba_club_datos(['nombre' => 'AGUILAS DEL DESIERTO']));
    afirmar(!$repetido['ok'] && str_contains($repetido['error'], 'nombre'), 'nombre repetido sin acentos');

    $aud = db()->prepare("SELECT datos_despues FROM auditoria WHERE accion = 'motoclub_solicitado' AND entidad_id = ?");
    $aud->execute([$r['id']]);
    $registro = (string) $aud->fetchColumn();
    afirmar($registro !== '' && !str_contains($registro, '6621234567'), 'auditado sin el teléfono');
});

prueba_bd('Aprobar: club activo, solicitante a Administrador de Club, primer integrante y sesiones cerradas', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $usuario = crear_usuario_prueba('prospecto');
    simular_sesion($usuario);
    $r = motoclub_solicitar($usuario, prueba_club_datos(['cargo' => 'Secretario']));
    simular_sesion($super);

    afirmar_igual(null, motoclub_aprobar($r['id'], $super, 'Pago 123'));
    $club = motoclub_obtener($r['id']);
    afirmar_igual('activo', $club['estatus']);
    afirmar_igual('Pago 123', $club['revision_nota']);
    afirmar_igual((int) $super['id'], (int) $club['revisado_por']);
    $actualizado = datos_usuario_por_id((int) $usuario['id']);
    afirmar_igual('admin_club', $actualizado['rol_clave']);
    $integrante = motoclub_integrante_de_usuario((int) $usuario['id']);
    afirmar_igual('Secretario', $integrante['cargo']);
    afirmar_igual((int) $r['id'], (int) motoclub_de_usuario((int) $usuario['id'])['id']);
    afirmar(!sesiones_vigente((int) $usuario['id']), 'sus sesiones se cerraron');

    afirmar(motoclub_aprobar($r['id'], $super, '') !== null, 'no se aprueba dos veces');
    afirmar(motoclub_puede_solicitar($actualizado) !== null, 'ya no puede solicitar otro club');
});

prueba_bd('Un club por cuenta: el índice único lo impide aunque se salte la lógica; al dar de baja queda libre', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $a = crear_usuario_prueba('prospecto');
    $b = crear_usuario_prueba('prospecto');
    $ra = motoclub_solicitar($a, prueba_club_datos());
    $rb = motoclub_solicitar($b, prueba_club_datos());
    motoclub_aprobar($ra['id'], $super, '');
    motoclub_aprobar($rb['id'], $super, '');

    $insertar = db()->prepare('INSERT INTO integrantes (motoclub_id, usuario_id, nombre) VALUES (?, ?, ?)');
    afirmar_excepcion(PDOException::class, fn () => $insertar->execute([$rb['id'], $a['id'], 'Duplicado']), 'segunda membresía');

    // Integrantes sin cuenta: varios con usuario_id NULL en el mismo club.
    $insertar->execute([$ra['id'], null, 'Sin cuenta 1']);
    $insertar->execute([$ra['id'], null, 'Sin cuenta 2']);
    afirmar_igual(3, count(motoclub_integrantes($ra['id'])));

    // Baja lógica: la cuenta puede volver a pertenecer a un club.
    db()->prepare('UPDATE integrantes SET eliminado = 1 WHERE usuario_id = ?')->execute([$a['id']]);
    $insertar->execute([$rb['id'], $a['id'], 'Cambio de club']);
    afirmar_igual((int) $rb['id'], (int) motoclub_de_usuario((int) $a['id'])['id']);
});

prueba_bd('Aprobar a quien ya tiene rol de administración no le baja el rol', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $admin = crear_usuario_prueba('admin');
    $r = motoclub_solicitar($admin, prueba_club_datos());
    afirmar($r['ok']);
    afirmar_igual(null, motoclub_aprobar($r['id'], $super, ''));
    afirmar_igual('admin', datos_usuario_por_id((int) $admin['id'])['rol_clave']);
});

prueba_bd('Rechazar exige estar en revisión, guarda el motivo y libera el nombre; suspender y reactivar', function (): void {
    $super = crear_usuario_prueba('superadmin');
    $usuario = crear_usuario_prueba('prospecto');
    $datos = prueba_club_datos();
    $r = motoclub_solicitar($usuario, $datos);
    afirmar_igual(null, motoclub_rechazar($r['id'], $super, 'Falta el logo.'));
    $club = motoclub_obtener($r['id']);
    afirmar_igual('rechazado', $club['estatus']);
    afirmar_igual('Falta el logo.', $club['revision_nota']);
    afirmar(motoclub_rechazar($r['id'], $super, 'Otra vez') !== null, 'no se rechaza dos veces');
    afirmar(motoclub_aprobar($r['id'], $super, '') !== null, 'un rechazado no se aprueba');
    afirmar_igual('prospecto', datos_usuario_por_id((int) $usuario['id'])['rol_clave']);

    $nueva = motoclub_solicitar($usuario, $datos);
    afirmar($nueva['ok'], 'tras el rechazo puede volver a solicitar, con el mismo nombre');
    motoclub_aprobar($nueva['id'], $super, '');
    afirmar(motoclub_cambiar_estatus($nueva['id'], $super, 'activo') !== null, 'ya está activo');
    afirmar_igual(null, motoclub_cambiar_estatus($nueva['id'], $super, 'suspendido', 'Adeudo'));
    afirmar_igual('suspendido', motoclub_obtener($nueva['id'])['estatus']);
    afirmar_igual(null, motoclub_cambiar_estatus($nueva['id'], $super, 'activo'));
    afirmar_igual('activo', motoclub_obtener($nueva['id'])['estatus']);
    afirmar(motoclub_cambiar_estatus($nueva['id'], $super, 'revision') !== null, 'estatus no permitido');
    afirmar(motoclub_conteo()['rechazado'] >= 1, 'conteo por estatus');
});

prueba_bd('Lista de la administración: en revisión primero y filtros por estatus y estado', function (): void {
    $usuario = crear_usuario_prueba('prospecto');
    $r = motoclub_solicitar($usuario, prueba_club_datos(['estado' => 'Yucatán', 'nombre' => 'Halcones Peninsulares']));
    $lista = motoclub_listar(['estatus' => 'revision'], 1, 50);
    afirmar($lista['total'] >= 1);
    foreach ($lista['filas'] as $f) {
        afirmar_igual('revision', $f['estatus']);
    }
    $porEstado = motoclub_listar(['estado' => 'Yucatán', 'q' => 'halcones'], 1, 50);
    afirmar_igual(1, $porEstado['total']);
    afirmar_igual((int) $r['id'], (int) $porEstado['filas'][0]['id']);
    afirmar_igual('revision', motoclub_listar([], 1, 50)['filas'][0]['estatus'], 'pendientes arriba');
    afirmar_igual(0, motoclub_listar(['q' => '%'], 1, 50)['total'], 'el % se busca literal, no como comodín');
});

prueba_bd('Permisos: el endpoint exige motoclubs.gestionar para revisar y el menú solo lo muestra a quien lo tiene', function (): void {
    $prospecto = crear_usuario_prueba('prospecto');
    simular_sesion($prospecto);
    afirmar(Auth::tienePermiso('motoclubs.solicitar'));
    afirmar_excepcion(AccesoDenegado::class, fn () => Auth::requirePermiso('motoclubs.gestionar'));
    $claves = array_column(menu_visibles('admin'), 0);
    afirmar(!in_array('motoclubs', $claves, true), 'sin opción en el menú admin');
    afirmar(in_array('motoclub', array_column(menu_visibles('app'), 0), true), 'Mi motoclub en la app');
    $endpoint = (string) file_get_contents(RAIZ . '/auth/motoclubs.php');
    afirmar(str_contains($endpoint, "'aprobar' => 'motoclubs.gestionar'") && str_contains($endpoint, 'Auth::requirePermiso(ACCIONES_MOTOCLUBS[$accion])'), 'permiso por acción');
    foreach (['admin/motoclubs.php', 'admin/motoclub.php'] as $pagina) {
        afirmar(str_contains((string) file_get_contents(RAIZ . '/' . $pagina), "Auth::requirePermiso('motoclubs.gestionar')"), $pagina);
    }
});
