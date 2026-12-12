<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('motoclubs.gestionar');

$filtros = [
    'q' => mb_substr(get_texto('q'), 0, 100),
    'estatus' => validar_enum($_GET['estatus'] ?? null, array_keys(MOTOCLUB_ESTATUS)) ?? '',
    'estado' => validar_enum($_GET['estado'] ?? null, MOTOCLUB_ESTADOS) ?? '',
];
$pagina = max(1, get_entero('p', 1));
$porPagina = 20;
$resultado = motoclub_listar($filtros, $pagina, $porPagina);
$conteo = motoclub_conteo();

pagina_inicio('Motoclubs', ['zona' => 'admin', 'actual' => 'motoclubs']);
?>
<section class="tarjetas-datos" aria-label="Motoclubs por estatus">
    <?php foreach (MOTOCLUB_ESTATUS as $clave => $etiqueta): ?>
        <a class="dato dato-enlace<?= $clave === 'revision' && $conteo[$clave] > 0 ? ' dato-alerta' : '' ?><?= $filtros['estatus'] === $clave ? ' dato-actual' : '' ?>"
           href="<?= e(url('admin/motoclubs.php?estatus=' . $clave)) ?>">
            <span class="dato-etiqueta"><?= e($etiqueta) ?></span>
            <strong class="dato-valor"><?= (int) $conteo[$clave] ?></strong>
        </a>
    <?php endforeach; ?>
</section>

<?= aviso('info', 'Los clubes se dan de alta por solicitud desde el panel de cada usuario. Si el alta tiene costo, confirma el pago antes de aprobar: por ahora el cobro no se hace en línea.') ?>

<form method="get" class="filtros" role="search">
    <div class="campo"><label for="f_q">Buscar</label><input id="f_q" type="search" name="q" value="<?= e($filtros['q']) ?>" placeholder="Club, siglas, ciudad o solicitante" maxlength="100"></div>
    <div class="campo"><label for="f_estatus">Estatus</label>
        <select id="f_estatus" name="estatus">
            <option value="">Todos</option>
            <?php foreach (MOTOCLUB_ESTATUS as $clave => $etiqueta): ?>
                <option value="<?= e($clave) ?>"<?= $filtros['estatus'] === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo"><label for="f_estado">Estado</label>
        <select id="f_estado" name="estado">
            <option value="">Todos</option>
            <?php foreach (MOTOCLUB_ESTADOS as $estado): ?>
                <option value="<?= e($estado) ?>"<?= $filtros['estado'] === $estado ? ' selected' : '' ?>><?= e($estado) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filtros-acciones">
        <button type="submit" class="boton">Filtrar</button>
        <a class="boton boton-secundario" href="<?= e(url('admin/motoclubs.php')) ?>">Limpiar</a>
    </div>
</form>

<div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><th>Motoclub</th><th>Sede</th><th>Solicitante</th><th>Estatus</th><th>Solicitud</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($resultado['filas'] as $m): ?>
            <?php $logo = motoclub_logo_url($m); ?>
            <tr>
                <td>
                    <div class="club-celda">
                        <?php if ($logo !== ''): ?><img class="club-logo-mini" src="<?= e($logo) ?>" alt="" width="36" height="36" loading="lazy"><?php else: ?><span class="club-logo-mini club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span><?php endif; ?>
                        <span><strong><?= e($m['nombre']) ?></strong><?= $m['siglas'] !== '' ? '<br><small class="texto-suave">' . e($m['siglas']) . '</small>' : '' ?></span>
                    </div>
                </td>
                <td><?= e(motoclub_sede($m)) ?></td>
                <td><?= e($m['solicitante_nombre']) ?><br><small class="texto-suave"><?= e($m['solicitante_email']) ?></small></td>
                <td><?= motoclub_etiqueta((string) $m['estatus']) ?></td>
                <td><?= e(date('d/m/Y', strtotime((string) $m['fecha_creacion']))) ?></td>
                <td class="texto-derecha"><a class="boton boton-chico<?= $m['estatus'] === 'revision' ? '' : ' boton-secundario' ?>" href="<?= e(url('admin/motoclub.php?id=' . (int) $m['id'])) ?>"><?= $m['estatus'] === 'revision' ? 'Revisar' : 'Ver' ?></a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$resultado['filas']): ?>
            <tr><td colspan="6" class="texto-suave">No hay motoclubs con esos filtros.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?= paginacion_html($pagina, $resultado['total'], $porPagina, 'admin/motoclubs.php', array_filter($filtros, static fn ($v) => $v !== '')) ?>
<?php
pagina_fin();
