<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Eliminación por el superadmin: motoclubs, cuentas, eventos y retos, y parches.
// Usa prueba_emergencia_club() (prueba 28), prueba_moto_imagen() (prueba 29) y
// prueba_reto_publicado() (prueba 30).

prueba('Eliminar: la confirmación escrita y el bloque de la página', function (): void {
    foreach (['ELIMINAR', 'eliminar', '  Eliminar '] as $bueno) {
        afirmar(validar_confirmacion_eliminar($bueno), "acepta «{$bueno}»");
    }
    foreach ([null, '', 'ELIMINA', 'SI', ['ELIMINAR'], 'ELIMINAR TODO'] as $malo) {
        afirmar(!validar_confirmacion_eliminar($malo), 'rechaza ' . json_encode($malo));
    }
    $html = bloque_eliminar('/auth/x.php', 7, 'parche', '<b>Volcanes</b>', ['Se <i>retira</i>']);
    afirmar(str_contains($html, 'name="confirmar"') && str_contains($html, 'name="accion" value="eliminar"'), 'pide la palabra');
    afirmar(!str_contains($html, '<b>') && !str_contains($html, '<i>'), 'textos escapados');
    afirmar(str_contains($html, 'data-confirmar='), 'confirm del navegador');
    foreach (['auth/motoclubs.php', 'auth/retos.php', 'auth/insignias.php', 'auth/usuarios.php'] as $archivo) {
        afirmar(str_contains((string) file_get_contents(RAIZ . '/' . $archivo), 'validar_confirmacion_eliminar('), "{$archivo} exige la confirmación");
    }
});

prueba_bd('Eliminar motoclub: solo superadmin; integrantes libres, liga liberada, ficha y QR fuera', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$club, $presidente, $miembro, $integrante] = prueba_emergencia_club();
    $slug = (string) $club['slug'];
    afirmar(motoclub_eliminar((int) $club['id'], crear_usuario_prueba('admin')) !== null, 'admin no superadmin: no');
    afirmar(motoclub_eliminar((int) $club['id'], $presidente) !== null, 'su propio administrador: no');

    afirmar_igual(['integrantes' => 2, 'cuentas' => 2, 'parches' => 0], motoclub_impacto_eliminar((int) $club['id']));
    afirmar_igual(null, motoclub_eliminar((int) $club['id'], $super));
    afirmar_igual(null, motoclub_obtener((int) $club['id']), 'ya no existe');
    afirmar_igual(null, motoclub_por_slug($slug), 'la ficha no se publica');
    $st = db()->prepare('SELECT slug, eliminado FROM motoclubs WHERE id = ?');
    $st->execute([$club['id']]);
    afirmar_igual(['slug' => null, 'eliminado' => 1], $st->fetch(), 'liga liberada');
    afirmar_igual($slug, motoclub_slug_libre($slug), 'la liga se puede volver a usar');
    foreach ([$presidente, $miembro] as $cuenta) {
        afirmar_igual(null, motoclub_de_usuario((int) $cuenta['id']), 'sin club');
        afirmar_igual(INTEGRANTE_ROL_BAJA, datos_usuario_por_id((int) $cuenta['id'])['rol_clave'], 'vuelve a Prospecto');
    }
    afirmar_igual(null, integrante_obtener((int) $integrante['id'], (int) $club['id']), 'integrante eliminado');
    // La cuenta queda libre para otro club.
    [$otro] = prueba_emergencia_club();
    db()->prepare("INSERT INTO integrantes (motoclub_id, usuario_id, nombre) VALUES (?, ?, 'Sofía Vega')")->execute([$otro['id'], $miembro['id']]);
    afirmar_igual((int) $otro['id'], (int) motoclub_de_usuario((int) $miembro['id'])['id'], 'se une a otro club');
});

prueba_bd('Eliminar cuenta: el integrante queda de baja en su club como integrante sin cuenta', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$club, , $miembro, $integrante] = prueba_emergencia_club();
    afirmar_igual((int) $club['id'], integrante_baja_por_cuenta_eliminada((int) $miembro['id'], $super));
    $i = integrante_obtener((int) $integrante['id'], (int) $club['id']);
    afirmar_igual('inactivo', $i['estatus']);
    afirmar_igual(null, $i['usuario_id'], 'se desliga de la cuenta');
    $st = db()->prepare("SELECT COUNT(*) FROM integrante_historial WHERE integrante_id = ? AND tipo = 'baja'");
    $st->execute([$integrante['id']]);
    afirmar_igual(1, (int) $st->fetchColumn(), 'queda en el historial');
    afirmar_igual(null, integrante_baja_por_cuenta_eliminada((int) $super['id'], $super), 'sin club no hace nada');
});

prueba_bd('Eliminar reto con participaciones: se retiran los parches y se borran las evidencias', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$reto, $insignia] = prueba_reto_publicado($super);
    [$club, , $miembro, $integrante] = prueba_emergencia_club();
    $p = reto_participacion_de_club(reto_inscribir($miembro, $club, $reto)['id'], (int) $club['id']);
    $ruta = prueba_moto_imagen();
    $foto = ['ruta' => $ruta, 'size' => filesize($ruta)];
    afirmar_igual(null, reto_enviar_evidencia($miembro, $club, $p, ['comentario' => 'Llegué', 'kilometros' => 120], $foto));
    $p = reto_participacion_de_club((int) $p['id'], (int) $club['id']);
    afirmar_igual(null, reto_revisar($super, (int) $p['id'], true, ''));
    afirmar_igual(1, count(insignia_de_integrante((int) $integrante['id'])));
    $archivo = EXPEDIENTE_DIR . '/' . $p['evidencia'];
    afirmar(is_file($archivo), 'evidencia en disco');
    afirmar_igual(1, reto_numero_otorgadas((int) $reto['id']));

    afirmar_igual(null, reto_eliminar($super, (int) $reto['id']), 'un publicado con participaciones se elimina');
    afirmar_igual(null, reto_obtener((int) $reto['id']));
    afirmar_igual(null, reto_obtener_publico((int) $reto['id']));
    afirmar_igual([], insignia_de_integrante((int) $integrante['id']), 'parche retirado de la vitrina');
    afirmar_igual(null, reto_participacion_de_club((int) $p['id'], (int) $club['id']), 'participación eliminada');
    afirmar(!is_file($archivo), 'evidencia borrada del disco');
    afirmar(insignia_obtener((int) $insignia['id']) !== null, 'el parche del catálogo sigue');
    afirmar(reto_eliminar($super, (int) $reto['id']) !== null, 'dos veces: ya no existe');
});

prueba_bd('Eliminar parche en uso: los retos se quedan sin parche y se retira de las vitrinas', function (): void {
    $super = crear_usuario_prueba('superadmin');
    [$reto, $insignia] = prueba_reto_publicado($super, 'motoclub');
    [$club, $presidente] = prueba_emergencia_club();
    simular_sesion($presidente);
    $p = reto_inscribir($presidente, $club, $reto);
    afirmar_igual(null, reto_revisar($super, (int) $p['id'], true, 'Asistieron'));
    afirmar_igual(1, count(insignia_de_club((int) $club['id'])));
    afirmar_igual(['otorgadas' => 1, 'retos' => 1], insignia_uso((int) $insignia['id']));

    afirmar_igual(null, insignia_eliminar($super, (int) $insignia['id']));
    afirmar_igual(null, insignia_obtener((int) $insignia['id']));
    afirmar_igual([], insignia_de_club((int) $club['id']), 'retirado de la vitrina del club');
    afirmar_igual(null, reto_obtener((int) $reto['id'])['insignia_id'], 'el reto queda sin parche');
    afirmar(reto_obtener((int) $reto['id']) !== null, 'el reto sigue');
});
