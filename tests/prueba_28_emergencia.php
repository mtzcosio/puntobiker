<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Mi expediente: ficha médica y de emergencia (cifrada), datos básicos propios y QR público.

function prueba_emergencia_entrada(array $cambios = []): array
{
    return $cambios + [
        'sangre' => 'O+', 'donador' => 'si', 'alergias' => 'Penicilina', 'padecimientos' => 'Asma leve',
        'medicamentos' => 'Salbutamol', 'indicaciones' => 'Lentes de contacto', 'seguro' => 'Póliza 123-456',
        'contacto_nombre' => ['Ana Vega', 'Luis Ríos', ''], 'contacto_parentesco' => ['Mamá', '', ''],
        'contacto_telefono' => ['81 1234 5678', '81 8765 4321', ''],
    ];
}

/** Club activo, su presidente y un miembro con cuenta (sesión iniciada como el miembro). */
function prueba_emergencia_club(): array
{
    [$club, $presidente] = prueba_club_activo();
    $miembro = crear_usuario_prueba('miembro');
    db()->prepare("INSERT INTO integrantes (motoclub_id, usuario_id, nombre, apodo, cargo) VALUES (?, ?, 'Sofía Vega', 'La Flaca', '')")
        ->execute([$club['id'], $miembro['id']]);
    $integrante = integrante_obtener((int) db()->lastInsertId(), (int) $club['id']);
    simular_sesion($miembro);
    return [$club, $presidente, $miembro, $integrante];
}

prueba('Validación de la ficha: tipo de sangre, textos y contactos completos', function (): void {
    [$d, $error] = emergencia_validar(prueba_emergencia_entrada());
    afirmar($error === null, (string) $error);
    afirmar_igual(2, count($d['contactos']), 'renglones vacíos fuera');
    afirmar_igual('Ana Vega', $d['contactos'][0]['nombre']);
    afirmar(emergencia_validar([])[1] === null, 'todo opcional');

    $malos = [
        ['sangre' => 'Z+'],
        ['donador' => 'quizá'],
        ['alergias' => str_repeat('a', 501)],
        ['seguro' => str_repeat('a', 301)],
        ['contacto_nombre' => ['Ana'], 'contacto_telefono' => ['123'], 'contacto_parentesco' => ['']],
        ['contacto_nombre' => [''], 'contacto_telefono' => ['81 1234 5678'], 'contacto_parentesco' => ['']],
        ['contacto_nombre' => ["Ana\nVega"], 'contacto_telefono' => ['81 1234 5678'], 'contacto_parentesco' => ['']],
        ['contacto_nombre' => ['A', 'B', 'C', 'D'], 'contacto_telefono' => [], 'contacto_parentesco' => []],
    ];
    foreach ($malos as $i => $cambio) {
        afirmar(emergencia_validar(prueba_emergencia_entrada($cambio))[1] !== null, "caso {$i}");
    }
});

prueba('Código del QR: aleatorio, sin caracteres confundibles, liga /e/ y ruta reescrita', function (): void {
    $vistos = [];
    for ($i = 0; $i < 50; $i++) {
        $c = emergencia_codigo_nuevo();
        afirmar((bool) preg_match(EMERGENCIA_CODIGO_PATRON, $c), $c);
        afirmar(!preg_match('/[01ilo]/', $c), "sin confundibles: {$c}");
        $vistos[$c] = true;
    }
    afirmar_igual(50, count($vistos), 'sin repetir');
    afirmar(str_ends_with(emergencia_url('abcdefghjkmn'), '/e/abcdefghjkmn'));
    afirmar_igual('', emergencia_url('../../.env'));
    afirmar_igual(null, emergencia_por_codigo("abc' OR 1=1"), 'formato inválido sin consultar');
    afirmar(str_contains((string) file_get_contents(RAIZ . '/.htaccess'), 'emergencia.php?c=$1'), 'reescritura /e/CODIGO');
    afirmar(in_array('emergencia', MOTOCLUB_SLUG_RESERVADOS, true), 'liga reservada');
    $publica = (string) file_get_contents(RAIZ . '/emergencia.php');
    afirmar(str_contains($publica, "'indexar' => false") && str_contains($publica, 'X-Robots-Tag'), 'sin índice de buscadores');
    afirmar(str_contains($publica, 'limite_registrar_fallo'), 'códigos inválidos limitados por IP');
});

prueba_bd('La ficha se guarda cifrada y la auditoría solo lleva nombres de campos', function (): void {
    [, , $miembro, $integrante] = prueba_emergencia_club();
    [$datos] = emergencia_validar(prueba_emergencia_entrada());
    afirmar_igual(null, emergencia_guardar($miembro, $integrante, $datos));
    $id = (int) $integrante['id'];
    $fila = db()->query("SELECT * FROM integrante_emergencias WHERE integrante_id = {$id}")->fetch();
    foreach (EMERGENCIA_CIFRADOS as $columna) {
        afirmar(str_starts_with((string) $fila[$columna], 'v1:'), "{$columna} cifrado");
    }
    afirmar(!str_contains(implode('|', $fila), 'Penicilina') && !str_contains(implode('|', $fila), 'Ana Vega'), 'nada en claro');
    $ficha = emergencia_obtener($id);
    afirmar_igual('O+', $ficha['sangre']);
    afirmar_igual('Luis Ríos', $ficha['contactos'][1]['nombre']);
    $auditoria = (string) db()->query("SELECT datos_despues FROM auditoria WHERE accion = 'emergencia_editada' AND entidad_id = {$id}")->fetchColumn();
    afirmar(str_contains($auditoria, 'alergias'), 'campos cambiados');
    foreach (['Penicilina', 'Ana Vega', '1234', 'Salbutamol'] as $secreto) {
        afirmar(!str_contains($auditoria, $secreto), "auditoría sin {$secreto}");
    }
});

prueba_bd('Datos básicos propios: no tocan etapa, fechas del club ni notas internas', function (): void {
    [$club, $presidente, $miembro, $integrante] = prueba_emergencia_club();
    [$exp] = expediente_validar(['etapa' => 'veterano', 'fecha_ingreso' => '2010-01-01', 'notas' => 'Nota interna']);
    afirmar_igual(null, expediente_guardar($club, $presidente, $integrante, $exp));
    afirmar_igual(null, emergencia_guardar_basicos($club, $miembro, $integrante, [
        'ciudad' => 'Monterrey', 'telefono' => '81 1111 2222', 'etapa' => 'simpatizante', 'notas' => 'Hackeo', 'fecha_ingreso' => '2020-01-01',
    ]));
    $despues = expediente_obtener((int) $integrante['id']);
    afirmar_igual('Monterrey', $despues['ciudad']);
    afirmar_igual('veterano', $despues['etapa']);
    afirmar_igual('2010-01-01', $despues['fecha_ingreso']);
    afirmar_igual('Nota interna', $despues['notas']);
    afirmar(emergencia_guardar_basicos($club, $miembro, $integrante, ['curp' => 'ABC']) !== null, 'valida');
});

prueba_bd('Alcance: cada quien la suya; el club solo la de integrantes sin cuenta y de su club', function (): void {
    [$club, $presidente, $miembro, $integrante] = prueba_emergencia_club();
    [$propio, $motivo] = emergencia_objetivo($miembro, $club);
    afirmar_igual((int) $integrante['id'], (int) ($propio['id'] ?? 0), (string) $motivo);
    afirmar_igual(null, emergencia_objetivo($miembro, $club, (int) $integrante['id'])[1], 'su propio id');

    $sinCuenta = prueba_alta($club, $presidente, 'Mario Sin Cuenta');
    afirmar(emergencia_objetivo($miembro, $club, $sinCuenta)[0] === null, 'el miembro no edita a otro');

    simular_sesion($presidente);
    afirmar_igual($sinCuenta, (int) (emergencia_objetivo($presidente, $club, $sinCuenta)[0]['id'] ?? 0), 'el club captura al que no tiene cuenta');
    afirmar(emergencia_objetivo($presidente, $club, (int) $integrante['id'])[0] === null, 'no la de alguien con cuenta');
    [$otro] = prueba_club_activo();
    simular_sesion($presidente);
    afirmar(emergencia_objetivo($presidente, $otro, $sinCuenta)[0] === null, 'club equivocado');
    afirmar(emergencia_objetivo($presidente, ['estatus' => 'suspendido'] + $club)[0] === null, 'club suspendido');
    afirmar(emergencia_objetivo($presidente, null)[0] === null, 'sin club');

    simular_sesion(crear_usuario_prueba('prospecto'));
    afirmar(emergencia_objetivo(Auth::user(), $club)[0] === null, 'prospecto sin permiso');
    foreach (['app/mi_expediente.php', 'app/mi_qr.php', 'auth/mi_expediente.php'] as $pagina) {
        $codigo = (string) file_get_contents(RAIZ . '/' . $pagina);
        afirmar(str_contains($codigo, "Auth::requirePermiso('perfil.propio.editar')") && str_contains($codigo, 'emergencia_objetivo('), "{$pagina}: permiso y alcance");
    }
});

prueba_bd('QR: exige autorización y datos, muestra solo lo elegido, se regenera y se apaga', function (): void {
    [$club, $presidente, $miembro, $integrante] = prueba_emergencia_club();
    $id = (int) $integrante['id'];
    afirmar(emergencia_qr_activar($miembro, $integrante, ['autorizo' => '1', 'secciones' => ['qr_medica']]) !== null, 'sin ficha');
    [$datos] = emergencia_validar(prueba_emergencia_entrada());
    emergencia_guardar($miembro, $integrante, $datos);
    afirmar(emergencia_qr_activar($miembro, $integrante, ['secciones' => ['qr_medica']]) !== null, 'sin autorización');
    afirmar(emergencia_qr_activar($miembro, $integrante, ['autorizo' => '1', 'secciones' => []]) !== null, 'sin secciones');
    afirmar_igual(null, emergencia_qr_activar($miembro, $integrante, ['autorizo' => '1', 'secciones' => ['qr_contactos', 'otra']]));

    $ficha = emergencia_obtener($id);
    $codigo = $ficha['qr_codigo'];
    afirmar($ficha['qr_activo'] && $ficha['qr_contactos'] && !$ficha['qr_medica'] && !$ficha['qr_seguro'], 'solo contactos');
    $publica = emergencia_por_codigo($codigo);
    afirmar($publica !== null && $publica['nombre'] === 'Sofía Vega' && $publica['club_nombre'] === $club['nombre']);
    afirmar_igual(null, emergencia_por_codigo(strtoupper($codigo)), 'formato exacto');
    emergencia_registrar_consulta((int) $publica['id']);
    afirmar_igual(1, emergencia_obtener($id)['qr_consultas']);

    afirmar_igual(null, emergencia_qr_regenerar($miembro, $integrante));
    $nuevo = emergencia_obtener($id)['qr_codigo'];
    afirmar($nuevo !== $codigo && emergencia_por_codigo($codigo) === null && emergencia_por_codigo($nuevo) !== null, 'el código anterior deja de servir');

    emergencia_qr_desactivar($miembro, $integrante);
    afirmar_igual(null, emergencia_por_codigo($nuevo), 'desactivado');
    emergencia_qr_activar($miembro, $integrante, ['autorizo' => '1', 'secciones' => ['qr_medica']]);
    afirmar_igual($nuevo, emergencia_obtener($id)['qr_codigo'], 'reactivar conserva el código');

    db()->prepare("UPDATE integrantes SET estatus = 'inactivo' WHERE id = ?")->execute([$id]);
    afirmar_igual(null, emergencia_por_codigo($nuevo), 'integrante dado de baja');
    db()->prepare("UPDATE integrantes SET estatus = 'activo' WHERE id = ?")->execute([$id]);
    db()->prepare("UPDATE motoclubs SET estatus = 'suspendido' WHERE id = ?")->execute([$club['id']]);
    afirmar_igual(null, emergencia_por_codigo($nuevo), 'club suspendido');
});

prueba_bd('Tabla integrante_emergencias documentada', function (): void {
    foreach (db()->query('SHOW FULL COLUMNS FROM integrante_emergencias')->fetchAll() as $c) {
        afirmar($c['Comment'] !== '', "{$c['Field']} sin comentario");
    }
});
