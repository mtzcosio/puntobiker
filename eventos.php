<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Página pública de eventos y retos de ruta: lista (abiertos y terminados) con la tabla
 * de clubes por parches y, con ?id=N, la ficha del evento o reto con los clubes que lo
 * cumplieron. Sin nombres de personas: de los integrantes solo se cuenta cuántos.
 */

$id = get_entero('id');
$reto = $id > 0 ? reto_obtener_publico($id) : null;
if ($id > 0 && $reto === null) {
    pagina_error(404, 'El evento o reto no existe o ya no está publicado.');
}
$visitante = Auth::user();
$tablaClubes = insignia_tabla_clubes(10);

$tarjeta = static function (array $r): string {
    $insignia = reto_insignia($r);
    return '<li><a class="reto-tarjeta" href="' . e(url('eventos.php?id=' . (int) $r['id'])) . '">'
        . ($insignia !== null ? insignia_html($insignia, 84) : '<span class="reto-tarjeta-sin">' . icono($r['tipo'] === 'evento' ? 'calendario' : 'ruta') . '</span>')
        . '<span class="reto-tarjeta-cuerpo"><span class="reto-etiquetas">' . reto_fase_html($r)
        . ' <span class="etiqueta">' . e(RETO_TIPOS[$r['tipo']]) . '</span> <span class="etiqueta">' . e(RETO_MODALIDADES[$r['modalidad']]) . '</span></span>'
        . '<strong>' . e($r['titulo']) . '</strong>'
        . '<small class="texto-suave">' . e(reto_periodo($r)) . '</small>'
        . '<small class="reto-tarjeta-estados">' . icono('ubicacion') . ' ' . e(reto_estados_texto($r, 3)) . '</small>'
        . '<small class="texto-suave">' . (int) $r['participaciones'] . ((int) $r['participaciones'] === 1 ? ' inscripción · ' : ' inscripciones · ')
        . (int) $r['aprobadas'] . ((int) $r['aprobadas'] === 1 ? ' cumplida' : ' cumplidas') . '</small>'
        . '</span></a></li>';
};

$tablaHtml = static function () use ($tablaClubes): string {
    if ($tablaClubes === []) {
        return '<p class="texto-suave">Aún no se otorgan parches. ¡El primero puede ser tu club!</p>';
    }
    $html = '<ol class="tabla-posiciones">';
    foreach ($tablaClubes as $c) {
        $url = motoclub_ficha_url($c);
        $nombre = e($c['nombre']);
        $html .= '<li><span>' . ($url !== '' ? '<a href="' . e($url) . '">' . $nombre . '</a>' : $nombre)
            . '<small class="texto-suave">' . (int) $c['del_club'] . ' del club · ' . (int) $c['de_integrantes'] . ' de integrantes</small></span>'
            . '<strong>' . (int) $c['total'] . '</strong></li>';
    }
    return $html . '</ol>';
};

if ($reto === null) {
    $estadoFiltro = reto_filtro_estado($_GET['estado'] ?? null);
    $vigentes = reto_listar_publicos('vigentes', 60, $estadoFiltro);
    $terminados = reto_listar_publicos('terminados', 12, $estadoFiltro);
    $porEstado = reto_conteo_por_estado();
    $enMapa = array_diff_key($porEstado, [RETO_SIN_ESTADO => 0]);
    // Elegir otra vez el estado seleccionado quita el filtro.
    $irA = static fn (string $e): string => url($e === '' || $e === $estadoFiltro ? 'eventos.php' : 'eventos.php?estado=' . rawurlencode($e)) . '#por-estado';
    $listaEstados = [];
    foreach (MOTOCLUB_ESTADOS as $e) {
        if (isset($enMapa[$e])) {
            $listaEstados[$e] = $enMapa[$e];
        }
    }
    arsort($listaEstados);
    if (isset($porEstado[RETO_SIN_ESTADO])) {
        $listaEstados[RETO_SIN_ESTADO] = $porEstado[RETO_SIN_ESTADO];
    }
    $en = $estadoFiltro === '' ? '' : ($estadoFiltro === RETO_SIN_ESTADO ? ' (libres o fuera de México)' : ' en ' . $estadoFiltro);
    pagina_inicio($estadoFiltro === '' ? 'Eventos y retos de ruta' : 'Eventos y retos' . $en, ['zona' => 'publica']);
    ?>
    <section class="bloque" aria-labelledby="t-eventos">
        <h2 id="t-eventos">Eventos y retos de ruta</h2>
        <p>Rodadas, eventos y retos para los motoclubs del portal. Cada integrante o club que cumple un reto gana su parche o insignia, que queda en la vitrina de su ficha.</p>
        <?php if ($visitante === null): ?>
            <p><a class="boton" href="<?= e(url('login.php')) ?>"><?= icono('usuario') ?> Entra para participar</a> <a class="boton boton-secundario" href="<?= e(url('directorio.php')) ?>">Ver motoclubs</a></p>
        <?php else: ?>
            <p><a class="boton" href="<?= e(url('app/retos.php')) ?>"><?= icono('trofeo') ?> Participar desde mi panel</a></p>
        <?php endif; ?>
    </section>
    <?php if ($porEstado !== []): ?>
        <section class="bloque" id="por-estado" aria-labelledby="t-estados">
            <h2 id="t-estados">Por estado</h2>
            <div class="mapa-directorio">
                <figure class="mapa-figura">
                    <?= motoclub_mapa_svg($enMapa, $estadoFiltro, $irA, 'Mapa de eventos y retos por estado', ['evento o reto', 'eventos o retos']) ?>
                    <figcaption>
                        <?= motoclub_mapa_leyenda_html($enMapa, ['evento o reto', 'eventos o retos']) ?>
                        <p class="texto-suave">Elige un estado para ver sus eventos y retos<?= $estadoFiltro !== '' ? '; vuelve a elegirlo para quitar el filtro' : '' ?>. Una ruta cuenta en cada estado que recorre. Incluye los terminados.</p>
                    </figcaption>
                </figure>
                <div class="mapa-estados">
                    <h3 class="rotulo">Estados con eventos y retos</h3>
                    <ul>
                        <?php foreach ($listaEstados as $clave => $n): ?>
                            <li><a href="<?= e($irA((string) $clave)) ?>"<?= (string) $clave === $estadoFiltro ? ' aria-current="true" class="activo"' : '' ?>>
                                <span><?= e(reto_estado_nombre((string) $clave)) ?></span><strong><?= (int) $n ?></strong></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($estadoFiltro !== ''): ?><p><a class="boton boton-secundario boton-chico" href="<?= e(url('eventos.php')) ?>#por-estado">Ver todos los estados</a></p><?php endif; ?>
                </div>
            </div>
            <div class="mapa-tooltip" hidden></div>
        </section>
    <?php endif; ?>
    <div class="reto-columnas">
        <div>
            <section class="bloque" aria-labelledby="t-abiertos">
                <h2 id="t-abiertos">Abiertos<?= e($en) ?></h2>
                <?php if ($vigentes === []): ?>
                    <p class="texto-suave"><?= $estadoFiltro !== '' ? 'No hay eventos ni retos abiertos' . e($en) . '.' : 'Por ahora no hay eventos ni retos abiertos. Vuelve pronto.' ?></p>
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
        </div>
        <aside>
            <section class="bloque" aria-labelledby="t-tabla">
                <h2 id="t-tabla">Tabla de clubes</h2>
                <p class="texto-suave">Parches ganados por el club y por sus integrantes.</p>
                <?= $tablaHtml() ?>
            </section>
        </aside>
    </div>
    <?php
    pagina_fin();
    exit;
}

// ---------------------------------------------------------------- ficha del reto
$insignia = reto_insignia($reto);
$ganadores = reto_ganadores_por_club($id);
$texto = static fn (?string $t): string => nl2br(e((string) $t), false);
$abierto = $reto['estatus'] === 'publicado' && (string) $reto['fin'] >= date('Y-m-d H:i:s');

$conMapa = reto_ruta_tiene_mapa($reto);
pagina_inicio($reto['titulo'], ['zona' => 'publica', 'estilos' => $conMapa ? [LEAFLET_CSS] : []]);
?>
<p><a href="<?= e(url('eventos.php')) ?>">← Eventos y retos</a></p>
<section class="panel reto-cabecera">
    <div class="panel-cuerpo reto-cabecera-cuerpo">
        <?= $insignia !== null ? insignia_ampliable_html($insignia, 130, ['Se gana en «' . $reto['titulo'] . '»', $reto['modalidad'] === 'motoclub' ? 'Es para el club' : 'Es para cada integrante que lo cumpla']) : '' ?>
        <div>
            <p class="reto-etiquetas"><?= reto_fase_html($reto) ?> <span class="etiqueta etiqueta-primario"><?= e(RETO_TIPOS[$reto['tipo']]) ?></span> <span class="etiqueta"><?= e(RETO_MODALIDADES[$reto['modalidad']]) ?></span></p>
            <h2><?= e($reto['titulo']) ?></h2>
            <p><?= icono('calendario') ?> <?= e(reto_periodo($reto)) ?></p>
            <?php if (reto_ubicacion_texto($reto) !== ''): ?><p><?= icono('ubicacion') ?> <?= e(reto_ubicacion_texto($reto)) ?></p><?php endif; ?>
            <?php if ($insignia !== null): ?><p class="texto-suave">Se gana: <strong><?= e($insignia['nombre']) ?></strong><?= $reto['modalidad'] === 'motoclub' ? ' (para el club)' : ' (para cada integrante)' ?></p><?php endif; ?>
            <?php if ($abierto): ?>
                <p><a class="boton" href="<?= e(url($visitante === null ? 'login.php' : 'app/retos.php?id=' . $id)) ?>"><?= icono('bandera') ?> <?= $visitante === null ? 'Entra para inscribirte' : 'Inscribirme' ?></a></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="reto-columnas">
    <div>
        <?php if ($reto['descripcion']): ?>
            <section class="bloque" aria-labelledby="t-descripcion"><h2 id="t-descripcion">De qué se trata</h2><p><?= $texto($reto['descripcion']) ?></p></section>
        <?php endif; ?>
        <?= reto_ruta_html($reto) ?>
        <?php if ($reto['requisitos']): ?>
            <section class="bloque" aria-labelledby="t-requisitos"><h2 id="t-requisitos">Cómo se valida</h2><p><?= $texto($reto['requisitos']) ?></p></section>
        <?php endif; ?>
    </div>
    <aside>
        <section class="bloque" aria-labelledby="t-cumplieron">
            <h2 id="t-cumplieron">Lo cumplieron</h2>
            <?php if ($ganadores === []): ?>
                <p class="texto-suave">Todavía nadie. ¡Sé el primero!</p>
            <?php else: ?>
                <ul class="tabla-posiciones">
                    <?php foreach ($ganadores as $g): ?>
                        <?php $url = motoclub_ficha_url($g); ?>
                        <li><span><?= $url !== '' ? '<a href="' . e($url) . '">' . e($g['nombre']) . '</a>' : e($g['nombre']) ?></span>
                            <strong><?= (int) $g['como_club'] > 0 ? 'Club' : (int) $g['integrantes'] . ' ' . ((int) $g['integrantes'] === 1 ? 'integrante' : 'integrantes') ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>
<?php
pagina_fin($conMapa ? [LEAFLET_CDN] : []);
