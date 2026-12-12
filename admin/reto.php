<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Un evento o reto: ?nuevo=1 lo crea; ?id=N muestra el detalle y las participaciones
 * para revisar (aprobar otorga el parche; rechazar una aprobada lo revoca);
 * ?id=N&editar=1 lo edita.
 */

$actor = Auth::requirePermiso('retos.gestionar');

$id = get_entero('id');
$reto = $id > 0 ? reto_obtener($id) : null;
if ($id > 0 && $reto === null) {
    pagina_error(404, 'El evento o reto no existe.');
}
$formulario = $reto === null || get_texto('editar') === '1';
$accion = e(url('auth/retos.php'));

if ($formulario) {
    $insignias = insignia_listar();
    $hayViejo = formulario_viejo('_reto') !== '';
    $v = static function (string $c, string $defecto = '') use ($reto, $hayViejo): string {
        if ($hayViejo) {
            return formulario_viejo($c);
        }
        if ($reto === null) {
            return $defecto;
        }
        $valor = (string) ($reto[$c] ?? '');
        return in_array($c, ['inicio', 'fin'], true) && $valor !== '' ? date('Y-m-d\TH:i', strtotime($valor)) : $valor;
    };
    $opciones = static function (array $lista, string $actual): string {
        $html = '';
        foreach ($lista as $clave => $etiqueta) {
            $html .= '<option value="' . e((string) $clave) . '"' . ($actual === (string) $clave ? ' selected' : '') . '>' . e($etiqueta) . '</option>';
        }
        return $html;
    };
    $titulo = $reto !== null ? 'Editar ' . $reto['titulo'] : 'Nuevo evento o reto';
} else {
    $filtro = validar_enum($_GET['estatus'] ?? null, array_keys(RETO_PARTICIPACION_ESTATUS)) ?? '';
    $participaciones = reto_participaciones_de_reto($id, $filtro);
    $todas = $filtro === '' ? $participaciones : reto_participaciones_de_reto($id);
    $porEstatus = array_fill_keys(array_keys(RETO_PARTICIPACION_ESTATUS), 0);
    foreach ($todas as $p) {
        $porEstatus[$p['estatus']]++;
    }
    $insignia = reto_insignia($reto);
    $titulo = $reto['titulo'];
}

$conMapa = !$formulario && reto_ruta_tiene_mapa($reto);
pagina_inicio($titulo, ['zona' => 'admin', 'actual' => 'retos', 'estilos' => $conMapa ? [LEAFLET_CSS] : []]);
?>
<p><a href="<?= e(url($reto !== null && $formulario ? 'admin/reto.php?id=' . $id : 'admin/retos.php')) ?>">← <?= $reto !== null && $formulario ? 'Volver al detalle' : 'Eventos y retos' ?></a></p>

<?php if ($formulario): ?>
    <form method="post" action="<?= $accion ?>" class="formulario" enctype="multipart/form-data" novalidate data-avisar-cambios>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $reto !== null ? (int) $reto['id'] : 0 ?>">

        <section class="bloque" aria-labelledby="t-reto">
            <h2 id="t-reto"><?= e($titulo) ?></h2>
            <div class="formulario-rejilla expediente-rejilla">
                <div class="campo"><label for="campo_tipo">Tipo</label>
                    <select id="campo_tipo" name="tipo"><?= $opciones(RETO_TIPOS, $v('tipo', 'ruta')) ?></select></div>
                <div class="campo"><label for="campo_modalidad">Modalidad</label>
                    <select id="campo_modalidad" name="modalidad" aria-describedby="campo_modalidad_ayuda"><?= $opciones(RETO_MODALIDADES, $v('modalidad', 'integrante')) ?></select>
                    <small class="ayuda" id="campo_modalidad_ayuda">Por integrante: cada quien gana su parche. Por motoclub: lo inscribe el administrador del club y el parche es del club.</small></div>
                <div class="campo campo-completo"><label for="campo_titulo">Título</label>
                    <input id="campo_titulo" name="titulo" type="text" maxlength="120" required value="<?= e($v('titulo')) ?>" placeholder="Reto Ruta de los Volcanes"></div>
                <?= campo('inicio', 'Inicio', 'datetime-local', $v('inicio'), ['required' => true, 'data-ayuda' => 'Desde cuándo se participa (o la fecha y hora del evento).']) ?>
                <?= campo('fin', 'Fecha límite', 'datetime-local', $v('fin'), ['required' => true, 'data-ayuda' => 'Hasta cuándo se inscriben y envían evidencia.']) ?>
                <div class="campo campo-completo"><label for="campo_descripcion">Descripción</label>
                    <textarea id="campo_descripcion" name="descripcion" rows="5" maxlength="5000" placeholder="De qué se trata, itinerario, recomendaciones…"><?= e($v('descripcion')) ?></textarea></div>
            </div>
        </section>

        <section class="bloque" aria-labelledby="t-lugar">
            <h2 id="t-lugar">Lugar y ruta</h2>
            <div class="formulario-rejilla expediente-rejilla">
                <?= campo('lugar', 'Lugar o región', 'text', $v('lugar'), ['maxlength' => 160]) ?>
                <div class="campo"><label for="campo_estado">Estado principal</label>
                    <select id="campo_estado" name="estado">
                        <option value="">Libre o fuera de México</option>
                        <?php foreach (MOTOCLUB_ESTADOS as $estado): ?>
                            <option value="<?= e($estado) ?>"<?= $v('estado') === $estado ? ' selected' : '' ?>><?= e($estado) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <?= campo('punto_partida', 'Punto de partida', 'text', $v('punto_partida'), ['maxlength' => 160, 'placeholder' => 'Monumento a la Revolución, CDMX (19.4361, -99.1547)']) ?>
                <?= campo('punto_llegada', 'Punto de llegada o meta', 'text', $v('punto_llegada'), ['maxlength' => 160]) ?>
                <div class="campo campo-completo"><label for="campo_paradas">Paradas intermedias</label>
                    <textarea id="campo_paradas" name="paradas" rows="4" maxlength="1400" aria-describedby="campo_paradas_ayuda" placeholder="Mirador del Paso de Cortés (19.0843, -98.6427)&#10;Gasolinera Amecameca"><?= e($v('paradas')) ?></textarea>
                    <small class="ayuda" id="campo_paradas_ayuda">Hasta <?= RETO_PARADAS_MAX ?>, una por renglón, en el orden de la ruta. Si agregas coordenadas entre paréntesis (cópialas de Google Maps), el punto sale en el mapa; si no, solo se usa el nombre para navegar.</small></div>
                <?= campo('distancia_km', 'Distancia aproximada (km)', 'number', $v('distancia_km'), ['min' => 1, 'max' => 20000, 'inputmode' => 'numeric', 'data-ayuda' => 'Si la dejas vacía y subes un GPX, se calcula del trazo.']) ?>
                <?= campo('mapa_url', 'Liga a otro mapa (opcional, https)', 'url', $v('mapa_url'), ['maxlength' => 255, 'placeholder' => 'https://maps.app.goo.gl/…']) ?>
            </div>
            <?php $extra = $v('estados_extra') === '' ? [] : explode('|', $v('estados_extra')); ?>
            <details class="reto-estados-extra"<?= $extra !== [] ? ' open' : '' ?>>
                <summary>Otros estados que recorre<?= $extra !== [] ? ' (' . count($extra) . ')' : '' ?></summary>
                <p class="ayuda">Así la ruta también aparece al filtrar por esos estados. Si los dejas vacíos y subes un GPX, se detectan del trazo (y el principal también, si no lo elegiste).</p>
                <div class="casillas-rejilla">
                    <?php foreach (MOTOCLUB_ESTADOS as $e): ?>
                        <label class="casilla"><input type="checkbox" name="estados_extra[]" value="<?= e($e) ?>"<?= in_array($e, $extra, true) ? ' checked' : '' ?>> <?= e($e) ?></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <?php $trazoActual = $reto !== null ? reto_trazo($reto) : []; ?>
            <div class="formulario-rejilla reto-gpx">
                <div class="campo campo-completo"><label for="campo_gpx">Trazo de la ruta (archivo GPX)</label>
                    <input id="campo_gpx" name="gpx" type="file" accept=".gpx,application/gpx+xml" aria-describedby="campo_gpx_ayuda">
                    <small class="ayuda" id="campo_gpx_ayuda">Se dibuja sobre el mapa libre de OpenStreetMap. Expórtalo de Wikiloc, Strava, Calimoto, Komoot, Garmin o similar (máx. 5 MB). Los puntos con nombre (waypoints) del GPX llenan las paradas si están vacías.<?php if ($trazoActual !== []): ?> <strong>Trazo actual: <?= number_format(count($trazoActual)) ?> puntos, <?= number_format(reto_distancia_km($trazoActual), 1) ?> km.</strong> Subir otro lo reemplaza.<?php endif; ?></small></div>
            </div>
            <?php if ($trazoActual !== []): ?>
                <label class="casilla"><input type="checkbox" name="quitar_trazo" value="1"> Quitar el trazo guardado</label>
            <?php endif; ?>
        </section>

        <section class="bloque" aria-labelledby="t-parche">
            <h2 id="t-parche">Evidencia y parche</h2>
            <div class="formulario-rejilla">
                <div class="campo campo-completo"><label for="campo_requisitos">¿Qué deben enviar para validar?</label>
                    <textarea id="campo_requisitos" name="requisitos" rows="3" maxlength="2000" placeholder="Foto con la moto en el punto de llegada, con el letrero visible…"><?= e($v('requisitos')) ?></textarea></div>
                <div class="campo"><label for="campo_insignia">Parche que se gana</label>
                    <select id="campo_insignia" name="insignia_id">
                        <option value="0">Sin parche</option>
                        <?php foreach ($insignias as $i): ?>
                            <option value="<?= (int) $i['id'] ?>"<?= $v('insignia_id') === (string) $i['id'] ? ' selected' : '' ?>><?= e($i['nombre']) ?> (<?= e(INSIGNIA_CLASES[$i['clase']]) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <small class="ayuda"><a href="<?= e(url('admin/insignias.php?nuevo=1')) ?>">Crear un parche nuevo</a> (guarda antes lo que llevas).</small></div>
            </div>
            <?php $pideFoto = $hayViejo ? $v('requiere_foto') === '1' : ($reto === null || (int) $reto['requiere_foto'] === 1); ?>
            <label class="casilla"><input type="checkbox" name="requiere_foto" value="1"<?= $pideFoto ? ' checked' : '' ?>> La evidencia debe incluir una foto</label>
        </section>

        <div class="ficha-editor-guardar">
            <button type="submit" class="boton"><?= $reto !== null ? 'Guardar cambios' : 'Crear como borrador' ?> <?= icono('flecha') ?></button>
            <a class="boton boton-secundario" href="<?= e(url($reto !== null ? 'admin/reto.php?id=' . $id : 'admin/retos.php')) ?>">Cancelar</a>
            <span class="texto-suave" data-aviso-cambios hidden>Tienes cambios sin guardar.</span>
        </div>
    </form>
<?php else: ?>
    <section class="panel reto-cabecera">
        <div class="panel-cuerpo reto-cabecera-cuerpo">
            <?php if ($insignia !== null): ?><?= insignia_ampliable_html($insignia, 110, ['Se gana en «' . $reto['titulo'] . '»', $reto['modalidad'] === 'motoclub' ? 'Es para el club' : 'Es para cada integrante que lo cumpla']) ?><?php endif; ?>
            <div>
                <p class="reto-etiquetas"><span class="etiqueta etiqueta-primario"><?= e(RETO_TIPOS[$reto['tipo']]) ?></span> <span class="etiqueta"><?= e(RETO_MODALIDADES[$reto['modalidad']]) ?></span> <?= reto_fase_html($reto) ?><?php if (!in_array($reto['estatus'], ['borrador', 'cancelado'], true)): ?> <span class="etiqueta"><?= e(RETO_ESTATUS[$reto['estatus']]) ?></span><?php endif; ?></p>
                <h2><?= e($reto['titulo']) ?></h2>
                <p><?= icono('calendario') ?> <?= e(reto_periodo($reto)) ?><?= reto_ubicacion_texto($reto) !== '' ? ' · ' . icono('ubicacion') . ' ' . e(reto_ubicacion_texto($reto)) : '' ?></p>
                <p class="texto-suave">Parche: <?= $insignia !== null ? e($insignia['nombre']) : 'sin parche (aprobar no otorga nada)' ?> · <?= (int) $reto['requiere_foto'] === 1 ? 'Pide foto' : 'Foto opcional' ?></p>
            </div>
        </div>
        <div class="panel-pie reto-acciones">
            <a class="boton boton-secundario boton-chico" href="<?= e(url('admin/reto.php?id=' . $id . '&editar=1')) ?>"><?= icono('editar') ?> Editar</a>
            <?php if (in_array($reto['estatus'], ['publicado', 'cerrado'], true)): ?>
                <a class="boton boton-secundario boton-chico" href="<?= e(url('eventos.php?id=' . $id)) ?>" target="_blank" rel="noopener"><?= icono('ojo') ?> Ver ficha pública</a>
            <?php endif; ?>
            <?php foreach (RETO_TRANSICIONES[$reto['estatus']] as $nuevo): ?>
                <?php $textos = ['publicado' => $reto['estatus'] === 'borrador' ? 'Publicar' : 'Reabrir', 'cerrado' => 'Cerrar', 'cancelado' => 'Cancelar']; ?>
                <form method="post" action="<?= $accion ?>" class="formulario-en-linea"<?= $nuevo === 'cancelado' ? ' data-confirmar="¿Cancelar «' . e($reto['titulo']) . '»? Deja de admitir inscripciones."' : '' ?>>
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="estatus">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="estatus" value="<?= e($nuevo) ?>">
                    <button type="submit" class="boton boton-chico<?= $nuevo === 'publicado' ? '' : ' boton-secundario' ?>"><?= e($textos[$nuevo]) ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($reto['estatus'] === 'borrador'): ?>
        <?= aviso('info', 'Es un borrador: solo la administración lo ve. Publícalo para que los clubes se inscriban.') ?>
    <?php endif; ?>

    <?= reto_ruta_html($reto) ?>

    <section class="bloque" aria-labelledby="t-participaciones">
        <div class="bloque-cabecera">
            <h2 id="t-participaciones">Participaciones</h2>
            <span class="etiqueta"><?= count($todas) ?></span>
        </div>
        <nav class="chips reto-filtros" aria-label="Filtrar participaciones">
            <a class="<?= $filtro === '' ? 'activo' : '' ?>" href="<?= e(url('admin/reto.php?id=' . $id)) ?>">Todas (<?= count($todas) ?>)</a>
            <?php foreach (RETO_PARTICIPACION_ESTATUS as $clave => $etiqueta): ?>
                <a class="<?= $filtro === $clave ? 'activo' : '' ?>" href="<?= e(url('admin/reto.php?id=' . $id . '&estatus=' . $clave)) ?>"><?= e($etiqueta) ?> (<?= $porEstatus[$clave] ?>)</a>
            <?php endforeach; ?>
        </nav>
        <?php if ($participaciones === []): ?>
            <p class="texto-suave">Sin participaciones<?= $filtro !== '' ? ' con ese estatus' : '' ?>.</p>
        <?php else: ?>
            <ul class="reto-revisiones">
                <?php foreach ($participaciones as $p): ?>
                    <li class="reto-revision">
                        <div class="reto-revision-evidencia">
                            <?php if ($p['evidencia']): ?>
                                <a href="<?= e(url('app/reto_evidencia.php?id=' . (int) $p['id'])) ?>" target="_blank" rel="noopener">
                                    <img src="<?= e(url('app/reto_evidencia.php?id=' . (int) $p['id'])) ?>" alt="Evidencia de <?= e(reto_participante_nombre($p)) ?>" loading="lazy">
                                </a>
                            <?php else: ?>
                                <span class="moto-foto-vacia" aria-hidden="true"><?= icono('camara') ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="reto-revision-datos">
                            <p><?= reto_participacion_etiqueta((string) $p['estatus']) ?> <?= $p['integrante_id'] === null ? '<span class="etiqueta">Club</span>' : '' ?></p>
                            <h3><?= e(reto_participante_nombre($p)) ?></h3>
                            <?php if ($p['integrante_id'] !== null): ?><p class="texto-suave"><?= e($p['club_nombre']) ?></p><?php endif; ?>
                            <p class="texto-suave"><small>
                                Inscripción <?= e(date('d/m/Y', strtotime((string) $p['fecha_creacion']))) ?>
                                <?= $p['enviada_en'] ? ' · Evidencia ' . e(date('d/m/Y H:i', strtotime((string) $p['enviada_en']))) : ' · Sin evidencia' ?>
                                <?= $p['kilometros'] !== null ? ' · ' . e(number_format((int) $p['kilometros'])) . ' km' : '' ?>
                            </small></p>
                            <?php if ($p['comentario']): ?><p class="reto-comentario"><?= nl2br(e((string) $p['comentario']), false) ?></p><?php endif; ?>
                            <?php if ($p['revision_nota'] !== ''): ?><p class="texto-suave"><small>Nota: <?= e($p['revision_nota']) ?></small></p><?php endif; ?>
                        </div>
                        <div class="reto-revision-acciones">
                                <form method="post" action="<?= $accion ?>" class="formulario">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="id" value="<?= $id ?>">
                                    <input type="hidden" name="participacion_id" value="<?= (int) $p['id'] ?>">
                                    <div class="campo"><label for="nota_<?= (int) $p['id'] ?>">Nota <?= $p['estatus'] === 'aprobada' ? '(motivo para revocar)' : '(obligatoria al rechazar)' ?></label>
                                        <input id="nota_<?= (int) $p['id'] ?>" type="text" name="nota" maxlength="300"></div>
                                    <div class="reto-revision-botones">
                                        <?php if ($p['estatus'] !== 'aprobada'): ?>
                                            <button type="submit" name="accion" value="aprobar" class="boton boton-chico"><?= icono('exito') ?> Aprobar<?= $insignia !== null ? ' y otorgar' : '' ?></button>
                                        <?php endif; ?>
                                        <?php if (in_array($p['estatus'], ['enviada', 'aprobada'], true)): ?>
                                            <button type="submit" name="accion" value="rechazar" class="boton boton-secundario boton-chico"><?= $p['estatus'] === 'aprobada' ? 'Revocar' : 'Rechazar' ?></button>
                                        <?php endif; ?>
                                    </div>
                                </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php if (reglas_es_superadmin($actor)): ?>
        <?php $otorgadasReto = reto_numero_otorgadas($id); ?>
        <?= bloque_eliminar(url('auth/retos.php'), $id, 'evento o reto', (string) $reto['titulo'], $todas === [] ? [
            'Deja de mostrarse en el portal. No tiene participaciones.',
        ] : [
            'Deja de mostrarse en el portal y en el panel de los clubes.',
            'Se eliminan sus ' . count($todas) . ' participación(es) y las fotos de evidencia se borran del disco.',
            $otorgadasReto . ' parche(s) que otorgó se retiran de las vitrinas de los clubes e integrantes.',
        ]) ?>
    <?php endif; ?>
<?php endif; ?>
<?php
pagina_fin($conMapa ? [LEAFLET_CDN] : []);
