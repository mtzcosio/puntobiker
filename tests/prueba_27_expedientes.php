<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Expediente del integrante: validación, cifrado en reposo, historial automático,
// documentos cifrados fuera de la carpeta pública, permisos y alcance a su propio club.

/** Imagen PNG temporal para subir como documento. @return string ruta */
function prueba_expediente_imagen(): string
{
    $img = imagecreatetruecolor(40, 30);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 200, 80, 20));
    $ruta = (string) tempnam(sys_get_temp_dir(), 'exp');
    imagepng($img, $ruta);
    imagedestroy($img);
    return $ruta;
}

/** Datos válidos del expediente con cambios opcionales. */
function prueba_expediente_entrada(array $cambios = []): array
{
    return $cambios + [
        'fecha_nacimiento' => '1985-04-12', 'ciudad' => 'Monterrey', 'telefono' => '81 1234 5678',
        'domicilio' => 'Calle Ficticia 123, Col. Centro', 'curp' => 'GODE561231HDFRRN09', 'licencia' => 'nl-1234567',
        'licencia_vence' => date('Y-m-d', strtotime('+2 years')), 'etapa' => 'miembro',
        'fecha_ingreso' => '2014-03-01', 'fecha_parche' => '2015-06-15', 'notas' => 'Organiza la rodada con causa.',
    ];
}

/** Borra los archivos cifrados que dejó la prueba (la BD de pruebas se recrea, el disco no). */
function prueba_expediente_limpiar_archivos(): void
{
    foreach (db()->query('SELECT archivo FROM integrante_documentos')->fetchAll(PDO::FETCH_COLUMN) as $a) {
        $ruta = expediente_archivo_ruta((string) $a);
        if ($ruta !== null) {
            @unlink($ruta);
        }
    }
}

prueba('Validación del expediente: fechas, teléfono, CURP, licencia y etapa', function (): void {
    [$d, $error] = expediente_validar(prueba_expediente_entrada());
    afirmar($error === null, (string) $error);
    afirmar_igual('NL-1234567', $d['licencia'], 'licencia en mayúsculas');
    afirmar_igual('GODE561231HDFRRN09', expediente_validar(prueba_expediente_entrada(['curp' => 'gode 561231 hdfrrn09']))[0]['curp'] ?? null, 'CURP sin espacios ni minúsculas');
    afirmar(expediente_validar(['etapa' => 'prospecto'])[1] === null, 'todo opcional salvo la etapa');

    $malos = [
        'fecha_nacimiento' => date('Y-m-d', strtotime('-5 years')),
        'telefono' => '123',
        'curp' => 'ABC123',
        'licencia' => 'x',
        'etapa' => 'presidente',
        'fecha_ingreso' => date('Y-m-d', strtotime('+1 day')),
        'domicilio' => str_repeat('a', 301),
        'notas' => str_repeat('a', 2001),
        'ciudad' => "Monterrey\nNL",
    ];
    foreach ($malos as $campo => $valor) {
        afirmar(expediente_validar(prueba_expediente_entrada([$campo => $valor]))[1] !== null, "rechaza {$campo}");
    }
    afirmar(expediente_validar(prueba_expediente_entrada(['fecha_parche' => '2010-01-01']))[1] !== null, 'parche antes del ingreso');
});

prueba('Avisos de vencimiento y antigüedad', function (): void {
    $exp = ['licencia_vence' => date('Y-m-d', strtotime('-1 day'))];
    $docs = [
        ['tipo' => 'seguro', 'descripcion' => 'Póliza', 'vence' => date('Y-m-d', strtotime('+10 days'))],
        ['tipo' => 'licencia', 'descripcion' => '', 'vence' => date('Y-m-d', strtotime('+1 year'))],
        ['tipo' => 'otro', 'descripcion' => '', 'vence' => null],
    ];
    $avisos = expediente_avisos($exp, $docs);
    afirmar_igual(2, count($avisos));
    afirmar_igual('error', $avisos[0][0], 'licencia vencida');
    afirmar_igual('aviso', $avisos[1][0], 'póliza por vencer');
    afirmar_igual([], expediente_avisos(['licencia_vence' => ''], []));
    afirmar_igual('3 años', expediente_antiguedad(date('Y-m-d', strtotime('-3 years -2 days'))));
    afirmar_igual('', expediente_antiguedad(''));
    afirmar_igual('—', expediente_fecha(null));
});

prueba_bd('Migración 017: tablas documentadas, historial de alta y baja, idempotente', function (): void {
    foreach (['integrante_expedientes', 'integrante_historial', 'integrante_documentos'] as $t) {
        foreach (db()->query("SHOW FULL COLUMNS FROM {$t}")->fetchAll() as $c) {
            afirmar($c['Comment'] !== '', "{$t}.{$c['Field']} sin comentario");
        }
    }
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Pedro Historia');
    db()->prepare('DELETE FROM integrante_historial WHERE motoclub_id = ?')->execute([$club['id']]);
    db()->prepare("UPDATE integrantes SET estatus = 'inactivo' WHERE id = ?")->execute([$id]);
    $migracion = require RAIZ . '/database/migrate_017_expedientes.php';
    $migracion(db());
    $migracion(db());
    $tipos = array_column(expediente_historial($id, (int) $club['id']), 'tipo');
    sort($tipos);
    afirmar_igual(['alta', 'baja'], $tipos, 'una sola alta y una sola baja tras correr dos veces');
});

prueba_bd('Los datos sensibles se guardan cifrados; la auditoría solo lleva nombres de campos', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Mario Cifrado');
    $integrante = integrante_obtener($id, (int) $club['id']);
    [$datos] = expediente_validar(prueba_expediente_entrada());
    afirmar_igual(null, expediente_guardar($club, $presidente, $integrante, $datos));

    $fila = db()->query("SELECT * FROM integrante_expedientes WHERE integrante_id = {$id}")->fetch();
    foreach (EXPEDIENTE_CIFRADOS as $campo => $columna) {
        afirmar(str_starts_with((string) $fila[$columna], 'v1:'), "{$columna} cifrado");
        afirmar(!str_contains((string) $fila[$columna], (string) $datos[$campo]), "{$columna} no en claro");
    }
    $exp = expediente_obtener($id);
    afirmar($exp['existe'] && !$exp['error_cifrado']);
    afirmar_igual('GODE561231HDFRRN09', $exp['curp']);
    afirmar_igual('Calle Ficticia 123, Col. Centro', $exp['domicilio']);

    $auditoria = (string) db()->query("SELECT CONCAT_WS(' ', datos_antes, datos_despues) FROM auditoria WHERE accion = 'expediente_editado' AND entidad_id = {$id}")->fetchColumn();
    afirmar(str_contains($auditoria, 'curp'), 'registra qué campos cambiaron');
    foreach (['GODE561231', 'Ficticia', '1234567', 'rodada'] as $secreto) {
        afirmar(!str_contains($auditoria, $secreto), "la auditoría no contiene {$secreto}");
    }

    // Sin cambios no se registra nada; cambiar la etapa queda en el historial.
    afirmar_igual(null, expediente_guardar($club, $presidente, $integrante, $datos));
    afirmar_igual(1, (int) db()->query("SELECT COUNT(*) FROM auditoria WHERE accion = 'expediente_editado' AND entidad_id = {$id}")->fetchColumn());
    afirmar_igual(null, expediente_guardar($club, $presidente, $integrante, ['etapa' => 'veterano'] + $datos));
    afirmar_igual('veterano', expediente_obtener($id)['etapa']);
    afirmar(in_array('etapa', array_column(expediente_historial($id, (int) $club['id']), 'tipo'), true), 'etapa en el historial');
});

prueba_bd('Historial automático: alta, cargo, baja y reactivación; manual solo reconocimiento, sanción o nota', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Luis Trayecto');
    [$datos] = integrante_validar(['nombre' => 'Luis Trayecto', 'apodo' => 'El Lobo', 'cargo' => 'Tesorero']);
    afirmar_igual(null, integrante_editar($club, $presidente, $id, $datos));
    afirmar_igual(null, integrante_baja($club, $presidente, $id));
    afirmar_igual(null, integrante_reactivar($club, $presidente, $id));
    $tipos = array_column(expediente_historial($id, (int) $club['id']), 'tipo');
    foreach (['alta', 'cargo', 'baja', 'reactivacion'] as $t) {
        afirmar(in_array($t, $tipos, true), "registra {$t}");
    }

    $integrante = integrante_obtener($id, (int) $club['id']);
    afirmar_igual(null, expediente_historial_agregar($club, $presidente, $integrante, ['tipo' => 'reconocimiento', 'fecha' => date('Y-m-d'), 'detalle' => 'Diez años de rodadas']));
    afirmar(expediente_historial_agregar($club, $presidente, $integrante, ['tipo' => 'baja', 'fecha' => date('Y-m-d'), 'detalle' => 'No permitido']) !== null, 'baja manual');
    afirmar(expediente_historial_agregar($club, $presidente, $integrante, ['tipo' => 'nota', 'fecha' => date('Y-m-d', strtotime('+1 day')), 'detalle' => 'Futura']) !== null, 'fecha futura');
    afirmar(expediente_historial_agregar($club, $presidente, $integrante, ['tipo' => 'nota', 'fecha' => date('Y-m-d'), 'detalle' => "dos\nlíneas"]) !== null, 'multilínea');

    $fundador = db()->prepare("SELECT COUNT(*) FROM integrante_historial h JOIN integrantes i ON i.id = h.integrante_id WHERE i.usuario_id = ? AND h.tipo = 'alta'");
    $fundador->execute([$presidente['id']]);
    afirmar_igual(1, (int) $fundador->fetchColumn(), 'la aprobación del club registra el alta del fundador');
});

prueba_bd('Alcance: nada de otro club (IDOR) y el Oficial de Ruta solo consulta', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Ana Propia');
    $integrante = integrante_obtener($id, (int) $club['id']);
    [$otro, $otroPresidente] = prueba_club_activo();

    afirmar_igual(null, integrante_obtener($id, (int) $otro['id']), 'el integrante no existe para el otro club');
    [$datos] = expediente_validar(prueba_expediente_entrada());
    afirmar(expediente_guardar($otro, $otroPresidente, $integrante, $datos) !== null, 'guardar desde otro club');
    afirmar(expediente_historial_agregar($otro, $otroPresidente, $integrante, ['tipo' => 'nota', 'fecha' => date('Y-m-d'), 'detalle' => 'Intrusa']) !== null, 'historial desde otro club');
    afirmar_igual([], expediente_historial($id, (int) $otro['id']));
    afirmar_igual(false, expediente_obtener($id)['existe'], 'no se creó nada');

    simular_sesion($presidente);
    $img = prueba_expediente_imagen();
    try {
        afirmar_igual(null, expediente_documento_guardar($club, $presidente, $integrante, $img, (int) filesize($img), 'ine.png', ['tipo' => 'identificacion', 'descripcion' => '', 'vence' => '']));
    } finally {
        @unlink($img);
    }
    $docId = (int) db()->query("SELECT id FROM integrante_documentos WHERE integrante_id = {$id}")->fetchColumn();
    afirmar_igual(null, expediente_documento_obtener($docId, (int) $otro['id']), 'documento de otro club');
    afirmar(expediente_documento_eliminar($otro, $otroPresidente, $docId) !== null, 'eliminar desde otro club');
    afirmar(expediente_documento_obtener($docId, (int) $club['id']) !== null, 'sigue en su club');

    afirmar_igual(null, expediente_puede_editar($club), 'el Administrador de Club edita');
    $oficial = crear_usuario_prueba('oficial_ruta');
    simular_sesion($oficial);
    afirmar_igual(null, expediente_puede_ver($club), 'el Oficial de Ruta consulta');
    afirmar(expediente_puede_editar($club) !== null, 'el Oficial de Ruta no edita');
    afirmar(expediente_puede_ver(['estatus' => 'suspendido'] + $club) !== null, 'club suspendido');
    simular_sesion(crear_usuario_prueba('miembro'));
    afirmar(expediente_puede_ver($club) !== null, 'el miembro no consulta');
    prueba_expediente_limpiar_archivos();

    foreach (['app/expediente.php', 'app/expediente_documento.php', 'auth/expediente.php'] as $pagina) {
        $codigo = (string) file_get_contents(RAIZ . '/' . $pagina);
        afirmar(str_contains($codigo, "Auth::requirePermiso('club.expedientes.ver')"), "{$pagina}: permiso");
        afirmar(str_contains($codigo, 'motoclub_de_usuario('), "{$pagina}: club desde la sesión");
    }
    afirmar(str_contains((string) file_get_contents(RAIZ . '/auth/expediente.php'), 'expediente_puede_editar('), 'el endpoint exige poder editar');
});

prueba_bd('Documentos: cifrados en storage/expedientes, tipo por contenido, tope y borrado del archivo', function (): void {
    [$club, $presidente] = prueba_club_activo();
    $id = prueba_alta($club, $presidente, 'Carla Documentos');
    $integrante = integrante_obtener($id, (int) $club['id']);
    $img = prueba_expediente_imagen();
    $falso = (string) tempnam(sys_get_temp_dir(), 'exp');
    file_put_contents($falso, '<?php echo 1;');
    try {
        $original = (string) file_get_contents($img);
        afirmar_igual(null, expediente_documento_guardar($club, $presidente, $integrante, $img, (int) filesize($img), 'licencia.png',
            ['tipo' => 'licencia', 'descripcion' => 'Tipo A', 'vence' => date('Y-m-d', strtotime('+1 year'))]));
        afirmar(expediente_documento_guardar($club, $presidente, $integrante, $falso, (int) filesize($falso), 'foto.png', ['tipo' => 'otro']) !== null, 'PHP disfrazado de PNG');
        afirmar(expediente_documento_guardar($club, $presidente, $integrante, $img, (int) filesize($img), 'x.png', ['tipo' => 'pasaporte']) !== null, 'tipo no válido');
    } finally {
        @unlink($img);
        @unlink($falso);
    }

    $docs = expediente_documentos($id, (int) $club['id']);
    afirmar_igual(1, count($docs));
    $doc = $docs[0];
    afirmar((bool) preg_match('/^[a-f0-9]{32}\.cif$/D', $doc['archivo']), 'nombre aleatorio .cif');
    afirmar_igual('image/png', $doc['mime']);
    $ruta = expediente_archivo_ruta($doc['archivo']);
    afirmar($ruta !== null && str_starts_with($ruta, RAIZ . '/storage/expedientes/'), 'fuera de la carpeta pública');
    $enDisco = (string) file_get_contents((string) $ruta);
    afirmar(str_starts_with($enDisco, 'v1:') && !str_contains($enDisco, "\x89PNG"), 'cifrado en disco');
    $contenido = expediente_documento_contenido($doc);
    afirmar($contenido !== null && str_starts_with($contenido, "\x89PNG"), 'se descifra como PNG');
    afirmar(strlen($original) > 0, 'origen leído');
    afirmar_igual([], glob(EXPEDIENTE_DIR . '/*.png') ?: [], 'no queda copia sin cifrar');
    afirmar_igual(null, expediente_archivo_ruta('../.env'), 'ruta solo con nombre válido');

    afirmar_igual(null, expediente_documento_eliminar($club, $presidente, (int) $doc['id']));
    afirmar(!is_file((string) $ruta), 'se borra el archivo cifrado');
    afirmar_igual([], expediente_documentos($id, (int) $club['id']));

    $htaccess = (string) file_get_contents(RAIZ . '/storage/.htaccess');
    afirmar(str_contains($htaccess, 'Require all denied'), 'storage sin acceso web');
    $descarga = (string) file_get_contents(RAIZ . '/app/expediente_documento.php');
    afirmar(str_contains($descarga, 'no-store') && str_contains($descarga, 'attachment'), 'descarga como adjunto y sin caché');
    prueba_expediente_limpiar_archivos();
});
