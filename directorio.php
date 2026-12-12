<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Directorio público de motoclubs activos, en lista o en mapa: el mundo por
 * país y, al elegir México, sus estados.
 * Cada tarjeta lleva a la ficha del club por su liga. Solo datos públicos.
 * Los mapas son SVG propios (sin servicios externos): un clic en un país o
 * estado filtra el directorio.
 */

$filtros = [
    'q' => mb_substr(get_texto('q'), 0, 80),
    'pais' => isset(motoclub_paises()[get_texto('pais')]) ? get_texto('pais') : '',
    'estado' => in_array(get_texto('estado'), MOTOCLUB_ESTADOS, true) ? get_texto('estado') : '',
    'tipo' => isset(MOTOCLUB_TIPOS[get_texto('tipo')]) ? get_texto('tipo') : '',
    'estilo' => isset(MOTOCLUB_ESTILOS[get_texto('estilo')]) ? get_texto('estilo') : '',
    'prospectos' => get_texto('prospectos') === '1' ? '1' : '',
];
$vista = get_texto('vista') === 'mapa' ? 'mapa' : 'lista';
$pagina = max(1, get_entero('p', 1));
$porPagina = 24;
$resultado = motoclub_directorio($filtros, $pagina, $porPagina);
$hayFiltros = array_filter($filtros, static fn (string $x): bool => $x !== '') !== [];

/** URL del directorio con los filtros actuales y cambios. */
$enlace = static function (array $cambios = []) use ($filtros, $vista): string {
    $params = array_filter(array_merge($filtros, ['vista' => $vista === 'mapa' ? 'mapa' : ''], $cambios), static fn (string $x): bool => $x !== '');
    return url('directorio.php') . ($params ? '?' . http_build_query($params) : '');
};

pagina_inicio('Directorio de motoclubs', ['zona' => 'publica', 'privada' => false]);
?>
<section class="bloque" aria-labelledby="t-directorio">
    <div class="bloque-cabecera">
        <h2 id="t-directorio">Directorio de motoclubs</h2>
        <nav class="selector-vista" aria-label="Forma de ver el directorio">
            <a href="<?= e($enlace(['vista' => ''])) ?>"<?= $vista === 'lista' ? ' aria-current="page" class="activo"' : '' ?>><?= icono('lista') ?> Lista</a>
            <a href="<?= e($enlace(['vista' => 'mapa'])) ?>"<?= $vista === 'mapa' ? ' aria-current="page" class="activo"' : '' ?>><?= icono('ubicacion') ?> Mapa</a>
        </nav>
    </div>

    <form method="get" action="<?= e(url('directorio.php')) ?>" class="filtros">
        <?php if ($vista === 'mapa'): ?><input type="hidden" name="vista" value="mapa"><?php endif; ?>
        <?= campo('q', 'Buscar', 'search', $filtros['q'], ['maxlength' => 80, 'placeholder' => 'Nombre, siglas o ciudad']) ?>
        <div class="campo"><label for="campo_pais">País</label>
            <select id="campo_pais" name="pais"><option value="">Todos</option>
                <?php foreach (motoclub_paises() as $iso => $nombrePais): ?>
                    <option value="<?= e($iso) ?>"<?= $filtros['pais'] === $iso ? ' selected' : '' ?>><?= e($nombrePais) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="campo"><label for="campo_estado">Estado (México)</label>
            <select id="campo_estado" name="estado"><option value="">Todos</option>
                <?php foreach (MOTOCLUB_ESTADOS as $estado): ?>
                    <option value="<?= e($estado) ?>"<?= $filtros['estado'] === $estado ? ' selected' : '' ?>><?= e($estado) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="campo"><label for="campo_tipo">Tipo</label>
            <select id="campo_tipo" name="tipo"><option value="">Todos</option>
                <?php foreach (MOTOCLUB_TIPOS as $clave => $etiqueta): ?>
                    <option value="<?= e($clave) ?>"<?= $filtros['tipo'] === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="campo"><label for="campo_estilo">Estilo de moto</label>
            <select id="campo_estilo" name="estilo"><option value="">Todos</option>
                <?php foreach (MOTOCLUB_ESTILOS as $clave => $etiqueta): ?>
                    <?php if ($clave !== 'todas'): ?>
                        <option value="<?= e($clave) ?>"<?= $filtros['estilo'] === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select></div>
        <div class="campo campo-casilla"><label class="casilla"><input type="checkbox" name="prospectos" value="1"<?= $filtros['prospectos'] === '1' ? ' checked' : '' ?>> Aceptan prospectos</label></div>
        <div class="campo filtros-acciones">
            <button type="submit" class="boton">Filtrar</button>
            <?php if ($hayFiltros): ?>
                <a class="boton boton-secundario" href="<?= e(url('directorio.php' . ($vista === 'mapa' ? '?vista=mapa' : ''))) ?>">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($vista === 'mapa'): ?>
        <?php
        // México (o un estado elegido) baja al mapa por estados; si no, el mundo por país.
        $enMexico = $filtros['pais'] === MOTOCLUB_PAIS_LOCAL || $filtros['estado'] !== '';
        if ($enMexico) {
            $conteo = motoclub_directorio_por_estado($filtros);
            $irA = static fn (string $estado): string => $enlace(['pais' => MOTOCLUB_PAIS_LOCAL, 'estado' => $estado === $filtros['estado'] ? '' : $estado, 'p' => '']);
            $nombreDe = static fn (string $estado): string => $estado;
            $actual = $filtros['estado'];
        } else {
            $conteo = motoclub_directorio_por_pais($filtros);
            $irA = static fn (string $iso): string => $enlace(['pais' => $iso === $filtros['pais'] ? '' : $iso, 'estado' => '', 'p' => '']);
            $nombreDe = static fn (string $iso): string => motoclub_pais_nombre($iso);
            $actual = $filtros['pais'];
        }
        arsort($conteo);
        ?>
        <div class="mapa-migas">
            <?php if ($enMexico): ?>
                <a href="<?= e($enlace(['pais' => '', 'estado' => '', 'p' => ''])) ?>"><?= icono('flecha', 'icono icono-volver') ?> Ver el mundo</a>
                <span aria-current="page">México<?= $filtros['estado'] !== '' ? ' · ' . e($filtros['estado']) : '' ?></span>
            <?php else: ?>
                <span aria-current="page">Mundo<?= $filtros['pais'] !== '' ? ' · ' . e(motoclub_pais_nombre($filtros['pais'])) : '' ?></span>
            <?php endif; ?>
        </div>
        <div class="mapa-directorio">
            <figure class="mapa-figura">
                <?= $enMexico ? motoclub_mapa_svg($conteo, $actual, $irA) : motoclub_mapa_mundo_svg($conteo, $actual, $irA) ?>
                <figcaption>
                    <?= motoclub_mapa_leyenda_html($conteo) ?>
                    <p class="texto-suave">
                        <?= $enMexico ? 'Elige un estado para ver sus motoclubs' : 'Elige un país para ver sus motoclubs (México muestra sus estados)' ?><?= $actual !== '' ? '; vuelve a elegirlo para quitar el filtro' : '' ?>.
                        Cuenta la sede principal de cada club.
                    </p>
                </figcaption>
            </figure>
            <div class="mapa-estados">
                <h3 class="rotulo"><?= $enMexico ? 'Estados con motoclubs' : 'Países con motoclubs' ?></h3>
                <?php if ($conteo === []): ?>
                    <p class="texto-suave">Ninguno con los filtros elegidos.</p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($conteo as $clave => $n): ?>
                            <li><a href="<?= e($irA((string) $clave)) ?>"<?= (string) $clave === $actual ? ' aria-current="true" class="activo"' : '' ?>>
                                <span><?= e($nombreDe((string) $clave)) ?></span><strong><?= (int) $n ?></strong></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <div class="mapa-tooltip" hidden></div>
        <?php if ($filtros['estado'] !== '' || $filtros['pais'] !== ''): ?>
            <h3 class="directorio-subtitulo">Motoclubs en <?= e($filtros['estado'] !== '' ? $filtros['estado'] : motoclub_pais_nombre($filtros['pais'])) ?></h3>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($resultado['filas'] === []): ?>
        <p class="texto-suave">No hay motoclubs que coincidan con la búsqueda.</p>
    <?php else: ?>
        <ul class="directorio-clubs">
            <?php foreach ($resultado['filas'] as $c): ?>
                <?php $logo = motoclub_logo_url($c); ?>
                <li>
                    <a class="directorio-club" href="<?= e(url(rawurlencode((string) $c['slug']))) ?>">
                        <?php if ($logo !== ''): ?>
                            <img class="club-logo" src="<?= e($logo) ?>" alt="" width="72" height="72" loading="lazy">
                        <?php else: ?>
                            <span class="club-logo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
                        <?php endif; ?>
                        <span>
                            <strong><?= e($c['nombre']) ?></strong>
                            <small><?= e($c['tipo'] === 'independiente' ? 'Independiente' : $c['tipo']) ?> · <?= e(motoclub_sede($c)) ?></small>
                            <small><?= (int) $c['integrantes'] ?> integrante<?= (int) $c['integrantes'] === 1 ? '' : 's' ?><?= (int) $c['acepta_prospectos'] === 1 ? ' · Acepta prospectos' : '' ?></small>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?= paginacion_html($pagina, $resultado['total'], $porPagina, 'directorio.php',
            array_filter($filtros + ['vista' => $vista === 'mapa' ? 'mapa' : ''], static fn (string $x): bool => $x !== '')) ?>
    <?php endif; ?>
</section>
<?php
pagina_fin();
