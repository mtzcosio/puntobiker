<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Eventos, retos de ruta y parches: validación, dibujo, inscripción, evidencia cifrada,
// revisión (otorgar, revocar, reactivar), modalidad por club, estatus e IDOR.
// Usa prueba_emergencia_club() (prueba 28) y prueba_moto_imagen() (prueba 29).

function prueba_reto_entrada(array $cambios = []): array
{
    return $cambios + [
        'tipo' => 'ruta', 'titulo' => 'Reto Ruta de los Volcanes', 'descripcion' => "Rodada a Atlixco.\nCasco obligatorio.",
        'modalidad' => 'integrante', 'inicio' => date('Y-m-d\TH:i', strtotime('-1 day')), 'fin' => date('Y-m-d\TH:i', strtotime('+10 days')),
        'lugar' => 'Puebla', 'estado' => 'Puebla', 'punto_partida' => 'Cholula', 'punto_llegada' => 'Atlixco',
        'distancia_km' => '1,250', 'mapa_url' => 'maps.example.com/ruta', 'requisitos' => 'Foto en la meta', 'requiere_foto' => '1', 'insignia_id' => '0',
    ];
}

/** Parche + reto publicado y abierto. */
function prueba_reto_publicado(array $super, string $modalidad = 'integrante'): array
{
    [$di] = insignia_validar(['nombre' => 'Volcanes ' . bin2hex(random_bytes(2)), 'clase' => 'parche', 'forma' => 'escudo', 'color' => '#1d4ed8', 'icono' => 'montana']);
    $insignia = insignia_guardar($super, 0, $di);
    [$d, $error] = reto_validar(prueba_reto_entrada(['modalidad' => $modalidad, 'insignia_id' => (string) $insignia['id']]));
    if ($error !== null) {
        throw new FalloPrueba($error);
    }
    $r = reto_guardar($super, 0, $d);
    afirmar(reto_cambiar_estatus($super, $r['id'], 'publicado') === null, 'publicar');
    return [reto_obtener($r['id']), insignia_obtener($insignia['id'])];
}

prueba('Parches: validación y dibujo sin estilos en línea', function (): void {
    [$d, $error] = insignia_validar(['nombre' => 'Ruta 66', 'descripcion' => "Primer\nreto", 'clase' => 'insignia', 'forma' => 'hexagono', 'color' => '#FF5500', 'icono' => 'ruta']);
    afirmar($error === null, (string) $error);
    afirmar_igual('#ff5500', $d['color']);
    afirmar_igual('Primer reto', $d['descripcion']);
    foreach ([['nombre' => 'X'], ['clase' => 'medalla'], ['forma' => 'estrella'], ['color' => 'rojo'], ['icono' => 'calavera'], ['descripcion' => str_repeat('a', 301)]] as $malo) {
        afirmar(insignia_validar($malo + ['nombre' => 'Ruta 66', 'color' => '#ff5500'])[1] !== null, 'rechaza ' . json_encode($malo));
    }
    $svg = insignia_html(['nombre' => '<b>Ruta</b>', 'forma' => 'escudo', 'color' => '#ffee00', 'icono' => 'moto', 'clase' => 'parche'], 80);
    afirmar(str_starts_with($svg, '<svg') && !str_contains($svg, 'style='), 'SVG sin style (CSP)');
    afirmar(str_contains($svg, '&lt;b&gt;Ruta&lt;/b&gt;'), 'nombre escapado');
    afirmar(str_contains($svg, 'stroke-dasharray'), 'el parche lleva costura');
    afirmar(str_contains($svg, '#111215'), 'tinta oscura sobre amarillo');
    afirmar(str_contains(insignia_html(['nombre' => 'X', 'color' => 'url(x)', 'forma' => '"><script>', 'icono' => 'nada']), TEMA_PRIMARIO_DEFECTO), 'valores raros caen al predeterminado');
    afirmar(str_starts_with(insignia_html(['nombre' => 'X', 'imagen' => 'abc.png']), '<img'), 'con imagen propia usa <img>');
    foreach (array_keys(INSIGNIA_ICONOS) as $icono) {
        afirmar(icono_trazo($icono) !== icono_trazo('info') || $icono === 'info', "icono {$icono} existe");
    }
});

prueba_bd('Retos: validación de fechas, distancia, mapa y parche', function (): void {
    [$d, $error] = reto_validar(prueba_reto_entrada());
    afirmar($error === null, (string) $error);
    afirmar_igual(1250, $d['distancia_km']);
    afirmar_igual('https://maps.example.com/ruta', $d['mapa_url']);
    afirmar_igual(null, $d['insignia_id']);
    afirmar_igual(1, $d['requiere_foto']);
    afirmar_igual('2027-03-12 09:00:00', reto_fecha_hora('2027-03-12T09:00'));
    afirmar_igual(null, reto_fecha_hora('2027-02-30T09:00'));
    $malos = [
        ['tipo' => 'carrera'], ['titulo' => 'ab'], ['modalidad' => 'equipo'], ['inicio' => 'mañana'],
        ['fin' => date('Y-m-d\TH:i', strtotime('-2 days'))], ['estado' => 'Texas'], ['distancia_km' => '0'],
        ['mapa_url' => 'http://inseguro.com'], ['mapa_url' => 'javascript:alert(1)'], ['insignia_id' => '999999'], ['lugar' => "a\nb"],
    ];
    foreach ($malos as $cambio) {
        afirmar(reto_validar(prueba_reto_entrada($cambio))[1] !== null, 'rechaza ' . json_encode($cambio, JSON_UNESCAPED_UNICODE));
    }
});

prueba_bd('Participación por integrante: inscribir, evidencia cifrada, aprobar, revocar y reactivar', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$reto, $insignia] = prueba_reto_publicado($super);
    [$club, , $miembro, $integrante] = prueba_emergencia_club();

    $r = reto_inscribir($miembro, $club, $reto);
    afirmar($r['ok'], $r['error'] ?? '');
    afirmar(!reto_inscribir($miembro, $club, $reto)['ok'], 'no se inscribe dos veces');
    $p = reto_participacion_de_club($r['id'], (int) $club['id']);
    afirmar_igual('inscrito', $p['estatus']);
    afirmar_igual((int) $integrante['id'], (int) $p['integrante_id']);

    afirmar(reto_enviar_evidencia($miembro, $club, $p, ['comentario' => 'Llegué', 'kilometros' => 120]) !== null, 'pide foto');
    $img = prueba_moto_imagen();
    afirmar_igual(null, reto_enviar_evidencia($miembro, $club, $p, ['comentario' => 'Llegué', 'kilometros' => 120], ['ruta' => $img, 'size' => filesize($img)]));
    @unlink($img);
    $p = reto_participacion_de_club($r['id'], (int) $club['id']);
    afirmar_igual('enviada', $p['estatus']);
    $ruta = expediente_archivo_ruta((string) $p['evidencia']);
    afirmar($ruta !== null && str_ends_with($ruta, '.cif'), 'evidencia en storage cifrada');
    afirmar(!str_starts_with((string) file_get_contents($ruta), "\xFF\xD8"), 'no es un JPEG en claro');
    afirmar(str_starts_with((string) reto_evidencia_contenido($p), "\xFF\xD8"), 'se descifra');

    // IDOR: otro club no la ve ni la toca.
    [$otroClub, , $otro] = prueba_emergencia_club();
    afirmar_igual(null, reto_participacion_de_club((int) $p['id'], (int) $otroClub['id']));
    afirmar(reto_puede_actuar($otro, $p) !== null, 'no es suya');

    afirmar(reto_revisar($super, (int) $p['id'], false, '') !== null, 'rechazar exige motivo');
    afirmar_igual(null, reto_revisar($super, (int) $p['id'], true, ''));
    $mios = insignia_de_integrante((int) $integrante['id']);
    afirmar_igual(1, count($mios));
    afirmar_igual((int) $insignia['id'], (int) $mios[0]['insignia_id']);
    afirmar(reto_revisar($super, (int) $p['id'], true, '') !== null, 'no se aprueba dos veces');
    $p = reto_participacion_de_club((int) $p['id'], (int) $club['id']);
    afirmar(reto_retirar($miembro, $club, $p) !== null, 'aprobada no se retira');
    afirmar(reto_enviar_evidencia($miembro, $club, $p, ['comentario' => 'x', 'kilometros' => null]) !== null, 'aprobada no se reenvía');
    $tabla = array_column(insignia_tabla_clubes(100), 'de_integrantes', 'id');
    afirmar_igual(1, (int) ($tabla[(int) $club['id']] ?? 0), 'cuenta en la tabla de clubes');

    afirmar_igual(null, reto_revisar($super, (int) $p['id'], false, 'Foto de otra ruta'));
    afirmar_igual([], insignia_de_integrante((int) $integrante['id']), 'revocada');
    afirmar_igual(null, reto_revisar($super, (int) $p['id'], true, 'Corregida'));
    $st = db()->prepare('SELECT COUNT(*) FROM insignias_otorgadas WHERE participacion_id = ?');
    $st->execute([$p['id']]);
    afirmar_igual(1, (int) $st->fetchColumn(), 'se reactiva la misma fila');
    afirmar_igual(1, count(insignia_de_integrante((int) $integrante['id'])));
    afirmar(insignia_eliminar($miembro, (int) $insignia['id']) !== null, 'solo el superadmin elimina parches');
    moto_foto_borrar((string) $p['evidencia']);
});

prueba_bd('Participación por motoclub: solo la inscribe quien gestiona; el parche es del club', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$reto] = prueba_reto_publicado($super, 'motoclub');
    [$club, $presidente, $miembro] = prueba_emergencia_club();

    afirmar(!reto_inscribir($miembro, $club, $reto)['ok'], 'el miembro no inscribe al club');
    simular_sesion($presidente);
    $r = reto_inscribir($presidente, $club, $reto);
    afirmar($r['ok'], $r['error'] ?? '');
    $p = reto_participacion_de_club($r['id'], (int) $club['id']);
    afirmar_igual(null, $p['integrante_id']);
    afirmar_igual(null, reto_puede_actuar($presidente, $p));
    afirmar_igual($p['id'], reto_participacion_en((int) $reto['id'], (int) $club['id'], null)['id']);
    // Pasar lista: se aprueba aunque no haya evidencia.
    afirmar_igual(null, reto_revisar($super, (int) $p['id'], true, 'Asistieron'));
    afirmar_igual(1, count(insignia_de_club((int) $club['id'])));
    afirmar_igual([], insignia_de_integrantes_del_club((int) $club['id']));
    $ganadores = reto_ganadores_por_club((int) $reto['id']);
    afirmar_igual(1, (int) $ganadores[0]['como_club']);
});

prueba_bd('Retos: estatus, inscripción cerrada, retiro y borrado de borradores', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$reto] = prueba_reto_publicado($super);
    afirmar(reto_cambiar_estatus($super, (int) $reto['id'], 'borrador') !== null, 'publicado no vuelve a borrador');
    afirmar(reto_eliminar(crear_usuario_prueba('admin'), (int) $reto['id']) !== null, 'solo el superadmin elimina retos');
    [$club, , $miembro] = prueba_emergencia_club();
    $r = reto_inscribir($miembro, $club, $reto);
    $p = reto_participacion_de_club($r['id'], (int) $club['id']);
    afirmar_igual(null, reto_retirar($miembro, $club, $p));
    afirmar_igual(null, reto_participacion_de_club((int) $p['id'], (int) $club['id']), 'retirada');
    afirmar(reto_inscribir($miembro, $club, $reto)['ok'], 'puede volver a inscribirse');

    afirmar_igual(null, reto_cambiar_estatus($super, (int) $reto['id'], 'cerrado'));
    [$club2, , $miembro2] = prueba_emergencia_club();
    afirmar(!reto_inscribir($miembro2, $club2, reto_obtener((int) $reto['id']))['ok'], 'cerrado no admite inscripciones');
    afirmar_igual('terminado', reto_fase(reto_obtener((int) $reto['id'])));

    [$d] = reto_validar(prueba_reto_entrada(['inicio' => date('Y-m-d\TH:i', strtotime('+5 days')), 'fin' => date('Y-m-d\TH:i', strtotime('+6 days'))]));
    $b = reto_guardar($super, 0, $d);
    afirmar_igual('borrador', reto_obtener($b['id'])['estatus']);
    afirmar_igual(null, reto_obtener_publico($b['id']), 'el borrador no es público');
    afirmar_igual('borrador', reto_fase(reto_obtener($b['id'])));
    afirmar_igual(null, reto_cambiar_estatus($super, $b['id'], 'publicado'));
    afirmar_igual('proximo', reto_fase(reto_obtener($b['id'])));
    $p2 = reto_participacion_de_club(reto_inscribir($miembro2, $club2, reto_obtener($b['id']))['id'], (int) $club2['id']);
    afirmar(reto_enviar_evidencia($miembro2, $club2, $p2, ['comentario' => 'antes', 'kilometros' => null]) !== null, 'sin evidencia antes del inicio');

    [$d] = reto_validar(prueba_reto_entrada());
    $c = reto_guardar($super, 0, $d);
    afirmar_igual(null, reto_eliminar($super, $c['id']));
    afirmar_igual(null, reto_obtener($c['id']));
});

prueba_bd('Retos: rutas reservadas, menú y comentarios de las tablas', function (): void {
    foreach (['eventos', 'retos', 'insignias'] as $ruta) {
        afirmar(in_array($ruta, MOTOCLUB_SLUG_RESERVADOS, true), "liga {$ruta} reservada");
    }
    afirmar(is_file(RAIZ . '/eventos.php'));
    $claves = array_column(menu_opciones('app'), 4, 0);
    afirmar_igual('retos.participar', $claves['retos'] ?? null);
    afirmar_igual('retos.gestionar', array_column(menu_opciones('admin'), 4, 0)['retos'] ?? null);
    $st = db()->query("SELECT COUNT(*) FROM permisos WHERE clave IN ('retos.gestionar', 'retos.participar') AND eliminado = 0");
    afirmar_igual(2, (int) $st->fetchColumn(), 'permisos sembrados');
    // La evidencia nunca va a assets/uploads.
    $codigo = (string) file_get_contents(RAIZ . '/includes/retos.php');
    afirmar(!str_contains($codigo, 'archivo_guardar_subida($foto'), 'la evidencia no usa la carpeta pública');
});

prueba('Parches: el visor recibe los textos escapados y sin estilos en línea', function (): void {
    $html = insignia_ampliable_html(['nombre' => '<b>Volcanes</b>', 'descripcion' => 'Ruta "alta"', 'clase' => 'insignia', 'forma' => 'escudo', 'color' => '#1d4ed8', 'icono' => 'montana'],
        96, ['En «Reto <i>X</i>»', '', 'El 01/12/2026']);
    afirmar(str_starts_with($html, '<button type="button" class="insignia-ampliar" data-parche'), 'es un botón');
    afirmar(str_contains($html, 'data-parche-nombre="&lt;b&gt;Volcanes&lt;/b&gt;"') && !str_contains($html, '<b>'), 'nombre escapado');
    afirmar(str_contains($html, 'data-parche-descripcion="Ruta &quot;alta&quot;"'), 'descripción escapada');
    afirmar(str_contains($html, 'data-parche-clase="Insignia"'), 'clase legible');
    afirmar(str_contains($html, "data-parche-detalle=\"En «Reto &lt;i&gt;X&lt;/i&gt;»\nEl 01/12/2026\""), 'detalle sin renglones vacíos');
    afirmar(!str_contains($html, 'style='), 'sin estilos en línea (CSP)');
});
