<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/* Vitrina: parches del integrante, los del club y la tabla interna del club. */

$usuario = Auth::requirePermiso('retos.participar');
$club = motoclub_de_usuario((int) $usuario['id']);
$integrante = $club !== null ? emergencia_integrante_de_usuario((int) $usuario['id'], (int) $club['id']) : null;
$mios = $integrante !== null ? insignia_de_integrante((int) $integrante['id']) : [];
$delClub = $club !== null ? insignia_de_club((int) $club['id']) : [];
$deIntegrantes = $club !== null ? insignia_de_integrantes_del_club((int) $club['id']) : [];
$tabla = $club !== null && Auth::tienePermiso('club.directorio.ver') ? insignia_tabla_integrantes((int) $club['id']) : [];

$vitrina = static function (array $lista, bool $conVeces = false): string {
    $html = '<ul class="parches-vitrina" data-parches-grupo>';
    foreach ($lista as $o) {
        $detalle = $conVeces
            ? ['Lo ' . ((int) $o['veces'] === 1 ? 'ha ganado 1 integrante' : 'han ganado ' . (int) $o['veces'] . ' integrantes') . ' del club']
            : [$o['reto_titulo'] ? 'En «' . $o['reto_titulo'] . '»' : '', 'Ganado el ' . date('d/m/Y', strtotime((string) $o['otorgada_en']))];
        $html .= '<li class="parches-pieza">' . insignia_ampliable_html($o, 104, $detalle)
            . '<strong>' . e($o['nombre']) . '</strong>'
            . ($conVeces ? '<small class="texto-suave">' . (int) $o['veces'] . ' ' . ((int) $o['veces'] === 1 ? 'integrante' : 'integrantes') . '</small>'
                : '<small class="texto-suave">' . e((string) ($o['reto_titulo'] ?? '')) . ($o['reto_titulo'] ? ' · ' : '') . e(date('d/m/Y', strtotime((string) $o['otorgada_en']))) . '</small>')
            . '</li>';
    }
    return $html . '</ul>';
};

pagina_inicio('Parches e insignias', ['zona' => 'app', 'actual' => 'insignias']);
?>
<section class="bloque" aria-labelledby="t-mios">
    <div class="bloque-cabecera">
        <h2 id="t-mios">Mis parches</h2>
        <span class="etiqueta"><?= count($mios) ?></span>
    </div>
    <?php if ($mios === []): ?>
        <div class="moto-vacia">
            <span class="moto-foto moto-foto-vacia" aria-hidden="true"><?= icono('medalla') ?></span>
            <div>
                <p><strong>Aún no ganas parches.</strong></p>
                <p class="texto-suave">Participa en los eventos y retos de ruta: al aprobarse tu evidencia, el parche aparece aquí.</p>
                <a class="boton" href="<?= e(url('app/retos.php')) ?>"><?= icono('trofeo') ?> Ver eventos y retos</a>
            </div>
        </div>
    <?php else: ?>
        <?= $vitrina($mios) ?>
    <?php endif; ?>
</section>

<?php if ($club !== null): ?>
    <section class="bloque" aria-labelledby="t-club">
        <div class="bloque-cabecera">
            <h2 id="t-club">Vitrina de <?= e($club['nombre']) ?></h2>
            <?php if ($club['estatus'] === 'activo' && motoclub_ficha_url($club) !== ''): ?>
                <a class="boton boton-secundario boton-chico" href="<?= e(motoclub_ficha_url($club)) ?>#parches"><?= icono('ojo') ?> Ver en la ficha pública</a>
            <?php endif; ?>
        </div>
        <?php if ($delClub === [] && $deIntegrantes === []): ?>
            <p class="texto-suave">El club aún no tiene parches. Los retos «por motoclub» los inscribe el administrador del club.</p>
        <?php endif; ?>
        <?php if ($delClub !== []): ?>
            <h3 class="rotulo">Ganados por el club</h3>
            <?= $vitrina($delClub) ?>
        <?php endif; ?>
        <?php if ($deIntegrantes !== []): ?>
            <h3 class="rotulo">Ganados por sus integrantes</h3>
            <?= $vitrina($deIntegrantes, true) ?>
        <?php endif; ?>
    </section>

    <?php if ($tabla !== []): ?>
        <section class="bloque" aria-labelledby="t-tabla">
            <h2 id="t-tabla">Tabla del club</h2>
            <p class="texto-suave">Integrantes con más parches. Solo la ven los integrantes del club.</p>
            <ol class="tabla-posiciones">
                <?php foreach ($tabla as $fila): ?>
                    <li<?= $integrante !== null && (int) $fila['id'] === (int) $integrante['id'] ? ' class="es-propio"' : '' ?>>
                        <span><?= e($fila['apodo'] !== '' ? $fila['apodo'] : $fila['nombre']) ?></span>
                        <strong><?= (int) $fila['parches'] ?></strong>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php
pagina_fin();
