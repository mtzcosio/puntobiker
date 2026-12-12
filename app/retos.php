<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Eventos y retos para los integrantes: lista (vigentes y terminados) y, con ?id=N, el
 * detalle con la inscripción y el envío de evidencia. Modalidad «motoclub»: inscribe y
 * envía quien gestiona integrantes; los demás ven el avance del club.
 */

$usuario = Auth::requirePermiso('retos.participar');
$club = motoclub_de_usuario((int) $usuario['id']);
$clubActivo = $club !== null && $club['estatus'] === 'activo';
$integrante = $clubActivo ? emergencia_integrante_de_usuario((int) $usuario['id'], (int) $club['id']) : null;
$vistas = $clubActivo ? reto_participaciones_vistas((int) $club['id'], $integrante !== null ? (int) $integrante['id'] : null) : [];
$gestiona = Auth::tienePermiso('club.integrantes.gestionar');

$id = get_entero('id');
$reto = $id > 0 ? reto_obtener_publico($id) : null;
if ($id > 0 && $reto === null) {
    pagina_error(404, 'El evento o reto no existe o ya no está publicado.');
}

/** Tarjeta de un reto en la lista. */
$tarjeta = static function (array $r) use ($vistas): string {
    $insignia = reto_insignia($r);
    $p = $vistas[(int) $r['id']] ?? null;
    $html = '<li><a class="reto-tarjeta" href="' . e(url('app/retos.php?id=' . (int) $r['id'])) . '">'
        . ($insignia !== null ? insignia_html($insignia, 84) : '<span class="reto-tarjeta-sin">' . icono($r['tipo'] === 'evento' ? 'calendario' : 'ruta') . '</span>')
        . '<span class="reto-tarjeta-cuerpo"><span class="reto-etiquetas">' . reto_fase_html($r)
        . ' <span class="etiqueta">' . e(RETO_TIPOS[$r['tipo']]) . '</span> <span class="etiqueta">' . e(RETO_MODALIDADES[$r['modalidad']]) . '</span></span>'
        . '<strong>' . e($r['titulo']) . '</strong>'
        . '<small class="texto-suave">' . e(reto_periodo($r)) . '</small>'
        . '<small class="reto-tarjeta-estados">' . icono('ubicacion') . ' ' . e(reto_estados_texto($r, 3)) . '</small>'
        . ($p !== null ? '<span>' . ($p['integrante_id'] === null ? 'Tu club: ' : 'Tú: ') . reto_participacion_etiqueta((string) $p['estatus']) . '</span>' : '')
        . '</span></a></li>';
    return $html;
};

if ($reto === null) {
    $estadoFiltro = reto_filtro_estado($_GET['estado'] ?? null);
    $vigentes = reto_listar_publicos('vigentes', 60, $estadoFiltro);
    $terminados = reto_listar_publicos('terminados', 12, $estadoFiltro);
    $porEstado = reto_conteo_por_estado();
    $totalPublicos = reto_numero_publicos();
    $irA = static fn (string $e): string => url($e === '' ? 'app/retos.php' : 'app/retos.php?estado=' . rawurlencode($e));
    $en = $estadoFiltro === '' ? '' : ($estadoFiltro === RETO_SIN_ESTADO ? ' (libres o fuera de México)' : ' en ' . $estadoFiltro);
    pagina_inicio('Eventos y retos', ['zona' => 'app', 'actual' => 'retos']);
    ?>
    <?php if (!$clubActivo): ?>
        <?= aviso('aviso', $club === null ? 'Para participar debes pertenecer a un motoclub.' : 'Tu motoclub no está activo: por ahora no puedes participar.') ?>
    <?php endif; ?>
    <section class="bloque" aria-labelledby="t-vigentes">
        <div class="bloque-cabecera">
            <h2 id="t-vigentes">Eventos y retos abiertos<?= e($en) ?></h2>
            <a class="boton boton-secundario boton-chico" href="<?= e(url('app/insignias.php')) ?>"><?= icono('medalla') ?> Mis parches</a>
        </div>
        <p class="texto-suave">Inscríbete, haz la ruta o asiste al evento y envía tu evidencia antes de la fecha límite. Al aprobarse ganas el parche: tuyo en los retos «por integrante» y de tu club en los retos «por motoclub».</p>
        <?php if ($porEstado !== []): ?><?= reto_estados_chips_html($porEstado, $estadoFiltro, $irA, $totalPublicos) ?><?php endif; ?>
        <?php if ($vigentes === []): ?>
            <?= aviso('info', $estadoFiltro !== '' ? 'No hay eventos ni retos abiertos' . $en . '.' : 'Por ahora no hay eventos ni retos abiertos. Vuelve pronto.') ?>
        <?php else: ?>
            <ul class="retos-lista"><?php foreach ($vigentes as $r): ?><?= $tarjeta($r) ?><?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php if ($terminados !== []): ?>
        <section class="bloque" aria-labelledby="t-terminados">
            <h2 id="t-terminados">Terminados<?= e($en) ?></h2>
            <ul class="retos-lista"><?php foreach ($terminados as $r): ?><?= $tarjeta($r) ?><?php endforeach; ?></ul>
        </section>
    <?php endif; ?>
    <?php
    pagina_fin();
    exit;
}

// ---------------------------------------------------------------- detalle
$insignia = reto_insignia($reto);
$p = $vistas[$id] ?? null;
[$participante, $motivo] = reto_participante_de($usuario, $club, $reto);
$puedeActuar = $motivo === null;
$ahora = date('Y-m-d H:i:s');
$abierto = $reto['estatus'] === 'publicado' && (string) $reto['fin'] >= $ahora;
$empezo = (string) $reto['inicio'] <= $ahora;
$delClub = $clubActivo && $reto['modalidad'] === 'integrante' && Auth::tienePermiso('club.directorio.ver')
    ? array_values(array_filter(reto_participaciones_del_club($id, (int) $club['id']), static fn (array $x): bool => $x['integrante_id'] !== null))
    : [];
$accion = e(url('auth/retos_participar.php'));
$texto = static fn (?string $t): string => nl2br(e((string) $t), false);

$conMapa = reto_ruta_tiene_mapa($reto);
pagina_inicio($reto['titulo'], ['zona' => 'app', 'actual' => 'retos', 'estilos' => $conMapa ? [LEAFLET_CSS] : []]);
?>
<p><a href="<?= e(url('app/retos.php')) ?>">← Eventos y retos</a></p>

<section class="panel reto-cabecera">
    <div class="panel-cuerpo reto-cabecera-cuerpo">
        <?= $insignia !== null ? insignia_ampliable_html($insignia, 120, ['Se gana en «' . $reto['titulo'] . '»', $reto['modalidad'] === 'motoclub' ? 'Es para el club' : 'Es para cada integrante que lo cumpla']) : '' ?>
        <div>
            <p class="reto-etiquetas"><?= reto_fase_html($reto) ?> <span class="etiqueta etiqueta-primario"><?= e(RETO_TIPOS[$reto['tipo']]) ?></span> <span class="etiqueta"><?= e(RETO_MODALIDADES[$reto['modalidad']]) ?></span></p>
            <h2><?= e($reto['titulo']) ?></h2>
            <p><?= icono('calendario') ?> <?= e(reto_periodo($reto)) ?></p>
            <?php if (reto_ubicacion_texto($reto) !== ''): ?><p><?= icono('ubicacion') ?> <?= e(reto_ubicacion_texto($reto)) ?></p><?php endif; ?>
            <?php if ($insignia !== null): ?><p class="texto-suave">Se gana: <strong><?= e($insignia['nombre']) ?></strong> (<?= e(mb_strtolower(INSIGNIA_CLASES[$insignia['clase']])) ?><?= $reto['modalidad'] === 'motoclub' ? ' para el club' : '' ?>)</p><?php endif; ?>
        </div>
    </div>
</section>

<div class="reto-columnas">
    <div>
        <?php if ($reto['descripcion']): ?>
            <section class="bloque" aria-labelledby="t-descripcion">
                <h2 id="t-descripcion">De qué se trata</h2>
                <p><?= $texto($reto['descripcion']) ?></p>
            </section>
        <?php endif; ?>
        <?= reto_ruta_html($reto) ?>
        <?php if ($reto['requisitos']): ?>
            <section class="bloque" aria-labelledby="t-requisitos">
                <h2 id="t-requisitos">Evidencia que se pide</h2>
                <p><?= $texto($reto['requisitos']) ?></p>
                <?php if ((int) $reto['requiere_foto'] === 1): ?><p class="texto-suave"><?= icono('camara') ?> Incluye al menos una foto.</p><?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($delClub !== []): ?>
            <section class="bloque" aria-labelledby="t-del-club">
                <h2 id="t-del-club">De tu club en este reto</h2>
                <ul class="reto-del-club">
                    <?php foreach ($delClub as $x): ?>
                        <li><span><?= e(reto_participante_nombre($x)) ?></span> <?= reto_participacion_etiqueta((string) $x['estatus']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>

    <aside>
        <section class="bloque reto-participar" aria-labelledby="t-participar">
            <h2 id="t-participar"><?= $reto['modalidad'] === 'motoclub' ? 'Participación del club' : 'Tu participación' ?></h2>
            <?php if ($p === null): ?>
                <?php if (!$abierto): ?>
                    <p class="texto-suave"><?= $reto['modalidad'] === 'motoclub' ? 'Tu club no participó.' : 'No participaste.' ?> Este evento o reto ya terminó.</p>
                <?php elseif (!$puedeActuar): ?>
                    <?= aviso('info', (string) $motivo) ?>
                <?php else: ?>
                    <p><?= $reto['modalidad'] === 'motoclub' ? 'Inscribe a ' . e($club['nombre']) . ' para que el club participe.' : 'Inscríbete y después envía tu evidencia.' ?></p>
                    <form method="post" action="<?= $accion ?>">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="inscribir">
                        <input type="hidden" name="reto_id" value="<?= $id ?>">
                        <button type="submit" class="boton"><?= icono('bandera') ?> <?= $reto['modalidad'] === 'motoclub' ? 'Inscribir al club' : 'Inscribirme' ?></button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <p><?= reto_participacion_etiqueta((string) $p['estatus']) ?></p>
                <?php if ($p['estatus'] === 'aprobada'): ?>
                    <div class="reto-ganado">
                        <?= $insignia !== null ? insignia_ampliable_html($insignia, 96, ['¡Reto cumplido!', 'En «' . $reto['titulo'] . '»']) : icono('trofeo') ?>
                        <p><strong>¡Reto cumplido!</strong><?= $insignia !== null ? ' ' . ($reto['modalidad'] === 'motoclub' ? 'El parche ya está en la vitrina del club.' : 'El parche ya está en tu vitrina.') : '' ?></p>
                    </div>
                <?php elseif ($p['estatus'] === 'rechazada'): ?>
                    <?= aviso('aviso', 'La evidencia no fue aprobada' . ($p['revision_nota'] !== '' ? ': ' . $p['revision_nota'] : '.') . ' Corrígela y vuelve a enviarla.') ?>
                <?php elseif ($p['estatus'] === 'enviada'): ?>
                    <p class="texto-suave">Recibimos tu evidencia el <?= e(date('d/m/Y H:i', strtotime((string) $p['enviada_en']))) ?>. La administración la revisará; aún puedes corregirla.</p>
                <?php endif; ?>

                <?php if ($p['evidencia'] || $p['comentario'] || $p['kilometros'] !== null): ?>
                    <div class="reto-evidencia-enviada">
                        <?php if ($p['evidencia']): ?><img src="<?= e(url('app/reto_evidencia.php?id=' . (int) $p['id'])) ?>" alt="Foto de evidencia" loading="lazy"><?php endif; ?>
                        <?php if ($p['kilometros'] !== null): ?><p><?= icono('ruta') ?> <?= e(number_format((int) $p['kilometros'])) ?> km</p><?php endif; ?>
                        <?php if ($p['comentario']): ?><p class="reto-comentario"><?= $texto($p['comentario']) ?></p><?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($p['estatus'] !== 'aprobada' && $puedeActuar && $abierto): ?>
                    <?php if (!$empezo): ?>
                        <p class="texto-suave">Podrás enviar la evidencia cuando empiece (<?= e(reto_periodo(['inicio' => $reto['inicio'], 'fin' => $reto['inicio']])) ?>).</p>
                    <?php else: ?>
                        <form method="post" action="<?= $accion ?>" enctype="multipart/form-data" class="formulario" novalidate>
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="enviar">
                            <input type="hidden" name="participacion_id" value="<?= (int) $p['id'] ?>">
                            <div class="campo"><label for="campo_evidencia"><?= $p['evidencia'] ? 'Cambiar la foto' : 'Foto' . ((int) $reto['requiere_foto'] === 1 ? ' (obligatoria)' : ' (opcional)') ?></label>
                                <input id="campo_evidencia" type="file" name="foto" accept="image/jpeg,image/png,image/webp" aria-describedby="campo_evidencia_ayuda">
                                <small class="ayuda" id="campo_evidencia_ayuda">JPG, PNG o WEBP de hasta <?= RETO_EVIDENCIA_MAX_BYTES / 1048576 ?> MB. Solo la ven tu club y la administración.</small></div>
                            <?= campo('kilometros', 'Kilómetros recorridos', 'number', $p['kilometros'] !== null ? (string) $p['kilometros'] : '', ['min' => 1, 'max' => 20000, 'inputmode' => 'numeric']) ?>
                            <div class="campo"><label for="campo_comentario">Relato</label>
                                <textarea id="campo_comentario" name="comentario" rows="3" maxlength="2000" placeholder="Cómo te fue, con quién rodaste…"><?= e((string) $p['comentario']) ?></textarea></div>
                            <button type="submit" class="boton"><?= icono('subir') ?> <?= $p['estatus'] === 'inscrito' ? 'Enviar evidencia' : 'Reenviar evidencia' ?></button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= $accion ?>" class="formulario-en-linea reto-retirar" data-confirmar="¿Retirar <?= $reto['modalidad'] === 'motoclub' ? 'al club' : 'tu inscripción' ?>? Se borra la evidencia enviada.">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="retirar">
                        <input type="hidden" name="participacion_id" value="<?= (int) $p['id'] ?>">
                        <button type="submit" class="boton boton-secundario boton-chico">Retirar inscripción</button>
                    </form>
                <?php elseif ($p['estatus'] !== 'aprobada' && !$puedeActuar): ?>
                    <p class="texto-suave"><?= e((string) $motivo) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </aside>
</div>
<?php
pagina_fin($conMapa ? [LEAFLET_CDN] : []);
