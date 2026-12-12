<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Mis motos: validación, cifrado de series y póliza, foto cifrada privada, principal y alcance.

function prueba_moto_entrada(array $cambios = []): array
{
    return $cambios + [
        'marca' => 'Harley-Davidson', 'modelo' => 'Fat Boy 114', 'anio' => '2021', 'cilindrada' => '1,868', 'tipo' => 'custom',
        'color' => 'Negro', 'apodo' => 'La Negra', 'placa' => 'abc 12 3', 'placa_estado' => 'Nuevo León',
        'serie' => '1HD1-BMY1 7MB012345', 'motor' => 'mb012345', 'kilometraje' => '18 500', 'seguro_aseguradora' => 'Aseguradora Demo',
        'poliza' => 'DEMO-77821', 'seguro_vence' => date('Y-m-d', strtotime('+1 year')), 'tarjeta_vence' => '', 'notas' => 'Escape nuevo',
    ];
}

function prueba_moto_imagen(): string
{
    $img = imagecreatetruecolor(64, 40);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 85, 0));
    $ruta = (string) tempnam(sys_get_temp_dir(), 'moto');
    imagejpeg($img, $ruta);
    imagedestroy($img);
    return $ruta;
}

prueba('Validación de la moto: normaliza placa, serie y números; rechaza lo inválido', function (): void {
    [$d, $error] = moto_validar(prueba_moto_entrada());
    afirmar($error === null, (string) $error);
    afirmar_igual('ABC123', $d['placa']);
    afirmar_igual('1HD1BMY17MB012345', $d['serie']);
    afirmar_igual('MB012345', $d['motor']);
    afirmar_igual(1868, $d['cilindrada']);
    afirmar_igual(18500, $d['kilometraje']);
    afirmar(moto_validar(['marca' => 'Honda', 'modelo' => 'CB500X'])[1] === null, 'solo marca y modelo son obligatorios');

    $malos = [
        ['marca' => 'H'], ['modelo' => ''], ['anio' => '1800'], ['anio' => (string) ((int) date('Y') + 2)], ['cilindrada' => '10'],
        ['tipo' => 'tractor'], ['placa' => 'A!'], ['serie' => '!!@@'], ['motor' => 'x'], ['kilometraje' => '-5'],
        ['seguro_vence' => '1999-01-01'], ['tarjeta_vence' => 'mañana'], ['notas' => str_repeat('a', 1001)], ['color' => "rojo\nazul"],
    ];
    foreach ($malos as $cambio) {
        afirmar(moto_validar(prueba_moto_entrada($cambio))[1] !== null, 'rechaza ' . json_encode($cambio, JSON_UNESCAPED_UNICODE));
    }
});

prueba('Avisos y vigencias de seguro y tarjeta de circulación', function (): void {
    $motos = [
        ['marca' => 'Honda', 'modelo' => 'CB500X', 'anio' => 2019, 'seguro_vence' => date('Y-m-d', strtotime('-1 day')), 'tarjeta_vence' => date('Y-m-d', strtotime('+10 days'))],
        ['marca' => 'BMW', 'modelo' => 'R 1250 GS', 'anio' => null, 'seguro_vence' => date('Y-m-d', strtotime('+1 year')), 'tarjeta_vence' => null],
    ];
    $avisos = moto_avisos($motos);
    afirmar_igual(2, count($avisos));
    afirmar_igual('error', $avisos[0][0]);
    afirmar(str_contains($avisos[0][1], 'Honda CB500X 2019'));
    afirmar_igual('aviso', $avisos[1][0]);
    afirmar_igual('BMW R 1250 GS', moto_nombre($motos[1]));
    afirmar(str_contains(moto_vigencia_html(date('Y-m-d', strtotime('-1 day'))), 'Vencido'));
    afirmar(str_contains(moto_vigencia_html(null), 'Sin capturar'));
});

prueba_bd('Series y póliza cifradas; foto cifrada fuera de la carpeta pública; auditoría sin valores', function (): void {
    [, , $miembro, $integrante] = prueba_emergencia_club();
    [$datos] = moto_validar(prueba_moto_entrada());
    $r = moto_guardar($miembro, $integrante, 0, $datos);
    afirmar($r['ok'], $r['error'] ?? '');
    $id = $r['id'];
    $fila = db()->query("SELECT * FROM integrante_motos WHERE id = {$id}")->fetch();
    foreach (MOTO_CIFRADOS as $columna) {
        afirmar(str_starts_with((string) $fila[$columna], 'v1:'), "{$columna} cifrado");
    }
    afirmar(!str_contains(implode('|', array_map('strval', $fila)), '1HD1BMY17MB012345'), 'serie no en claro');
    afirmar_igual(1, (int) $fila['principal'], 'la primera es la principal');
    $moto = moto_obtener($id, (int) $integrante['id']);
    afirmar_igual('DEMO-77821', $moto['poliza']);

    // Foto: se procesa por contenido, se cifra y el original no queda.
    $img = prueba_moto_imagen();
    try {
        $foto = moto_foto_cifrar($img, (int) filesize($img));
    } finally {
        @unlink($img);
    }
    afirmar($foto['ok'], $foto['error'] ?? '');
    db()->prepare('UPDATE integrante_motos SET foto = ? WHERE id = ?')->execute([$foto['archivo'], $id]);
    $ruta = (string) expediente_archivo_ruta($foto['archivo']);
    afirmar(str_starts_with($ruta, RAIZ . '/storage/expedientes/') && str_starts_with((string) file_get_contents($ruta), 'v1:'), 'cifrada en storage');
    afirmar_igual([], glob(EXPEDIENTE_DIR . '/*.jpg') ?: [], 'sin copia en claro');
    afirmar(str_starts_with((string) moto_foto_contenido(moto_obtener($id, (int) $integrante['id'])), "\xFF\xD8"), 'se descifra como JPEG');
    $falso = (string) tempnam(sys_get_temp_dir(), 'moto');
    file_put_contents($falso, '<?php echo 1;');
    afirmar(!moto_foto_cifrar($falso, (int) filesize($falso))['ok'], 'PHP disfrazado de imagen');
    @unlink($falso);

    $auditoria = (string) db()->query("SELECT datos_despues FROM auditoria WHERE accion = 'moto_creada' AND entidad_id = " . (int) $integrante['id'])->fetchColumn();
    afirmar(str_contains($auditoria, 'serie'), 'campos');
    foreach (['1HD1BMY17MB012345', 'DEMO-77821', 'ABC123'] as $secreto) {
        afirmar(!str_contains($auditoria, $secreto), "auditoría sin {$secreto}");
    }

    // Eliminar borra la foto del disco.
    afirmar_igual(null, moto_eliminar($miembro, $integrante, $id));
    afirmar(!is_file($ruta), 'foto borrada');
    afirmar_igual([], moto_listar((int) $integrante['id']));
});

prueba_bd('Principal única, tope por integrante y nada de otro integrante (IDOR)', function (): void {
    [$club, $presidente, $miembro, $integrante] = prueba_emergencia_club();
    $iid = (int) $integrante['id'];
    $ids = [];
    for ($i = 0; $i < 3; $i++) {
        [$datos] = moto_validar(prueba_moto_entrada(['modelo' => 'Modelo ' . $i]));
        $ids[] = moto_guardar($miembro, $integrante, 0, $datos)['id'];
    }
    afirmar_igual(null, moto_principal($miembro, $integrante, $ids[2]));
    $principales = array_column(array_filter(moto_listar($iid), static fn (array $m): bool => (int) $m['principal'] === 1), 'id');
    afirmar_igual([$ids[2]], array_map('intval', $principales), 'solo una principal');
    moto_eliminar($miembro, $integrante, $ids[2]);
    afirmar_igual(1, count(array_filter(moto_listar($iid), static fn (array $m): bool => (int) $m['principal'] === 1)), 'al borrar la principal pasa a otra');

    db()->prepare('UPDATE integrante_motos SET eliminado = 0 WHERE id = ?')->execute([$ids[2]]);
    for ($i = count(moto_listar($iid)); $i < MOTO_MAX; $i++) {
        [$datos] = moto_validar(prueba_moto_entrada());
        moto_guardar($miembro, $integrante, 0, $datos);
    }
    [$datos] = moto_validar(prueba_moto_entrada());
    afirmar(!moto_guardar($miembro, $integrante, 0, $datos)['ok'], 'tope de ' . MOTO_MAX);

    // Otro integrante no puede tocar estas motos.
    $otro = integrante_obtener(prueba_alta($club, $presidente, 'Mario Ajeno'), (int) $club['id']);
    afirmar_igual(null, moto_obtener($ids[0], (int) $otro['id']));
    afirmar(moto_eliminar($presidente, $otro, $ids[0]) !== null, 'eliminar ajena');
    afirmar(!moto_guardar($presidente, $otro, $ids[0], $datos)['ok'], 'editar ajena');
    [$otroClub] = prueba_club_activo();
    afirmar_igual(null, moto_obtener_de_club($ids[0], (int) $otroClub['id']), 'otro club');

    foreach (['app/mis_motos.php', 'auth/mis_motos.php'] as $pagina) {
        $codigo = (string) file_get_contents(RAIZ . '/' . $pagina);
        afirmar(str_contains($codigo, "Auth::requirePermiso('perfil.propio.editar')") && str_contains($codigo, 'emergencia_objetivo('), "{$pagina}: permiso y alcance");
    }
    $foto = (string) file_get_contents(RAIZ . '/app/moto_foto.php');
    afirmar(str_contains($foto, 'moto_obtener_de_club(') && str_contains($foto, 'no-store') && str_contains($foto, 'expediente_puede_ver('), 'foto: club de la sesión, permiso y sin caché');
});

prueba_bd('Tabla integrante_motos documentada', function (): void {
    foreach (db()->query('SHOW FULL COLUMNS FROM integrante_motos')->fetchAll() as $c) {
        afirmar($c['Comment'] !== '', "{$c['Field']} sin comentario");
    }
});
