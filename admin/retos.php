<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/* Eventos y retos de ruta: lista para la administración (filtro por estatus). */

Auth::requirePermiso('retos.gestionar');

$estatus = validar_enum($_GET['estatus'] ?? null, array_keys(RETO_ESTATUS)) ?? '';
$estado = reto_filtro_estado($_GET['estado'] ?? null);
$retos = reto_listar_admin($estatus, $estado);
$conEstado = static fn (string $ruta): string => $estado === '' ? $ruta : $ruta . (str_contains($ruta, '?') ? '&' : '?') . 'estado=' . rawurlencode($estado);
$conteo = reto_conteo();

pagina_inicio('Eventos y retos', ['zona' => 'admin', 'actual' => 'retos']);
?>
<section class="tarjetas-datos" aria-label="Eventos y retos por estatus">
    <?php foreach (RETO_ESTATUS as $clave => $etiqueta): ?>
        <a class="dato dato-enlace<?= $estatus === $clave ? ' dato-actual' : '' ?>" href="<?= e(url($conEstado('admin/retos.php?estatus=' . $clave))) ?>">
            <span class="dato-etiqueta"><?= e($etiqueta) ?></span>
            <strong class="dato-valor"><?= (int) $conteo[$clave] ?></strong>
        </a>
    <?php endforeach; ?>
    <div class="dato<?= $conteo['pendientes'] > 0 ? ' dato-alerta' : '' ?>">
        <span class="dato-etiqueta">Evidencias por revisar</span>
        <strong class="dato-valor"><?= (int) $conteo['pendientes'] ?></strong>
    </div>
</section>

<section class="bloque" aria-labelledby="t-retos">
    <div class="bloque-cabecera">
        <h2 id="t-retos"><?= $estatus !== '' ? e(RETO_ESTATUS[$estatus]) . 's' : 'Eventos y retos' ?><?= $estado !== '' ? ' · ' . e(reto_estado_nombre($estado)) : '' ?></h2>
        <span>
            <?php if ($estatus !== '' || $estado !== ''): ?><a class="boton boton-secundario boton-chico" href="<?= e(url('admin/retos.php')) ?>">Ver todos</a><?php endif; ?>
            <a class="boton boton-chico" href="<?= e(url('admin/reto.php?nuevo=1')) ?>"><?= icono('mas') ?> Nuevo evento o reto</a>
        </span>
    </div>
    <p class="texto-suave">Publica eventos y retos de ruta. Los integrantes (o el club, según la modalidad) se inscriben y envían su evidencia; al aprobarla se otorga el parche. <a href="<?= e(url('admin/insignias.php')) ?>">Catálogo de parches</a>.</p>
    <form method="get" action="<?= e(url('admin/retos.php')) ?>" class="formulario-en-linea reto-filtro-estado">
        <?php if ($estatus !== ''): ?><input type="hidden" name="estatus" value="<?= e($estatus) ?>"><?php endif; ?>
        <label for="filtro_estado">Estado</label>
        <select id="filtro_estado" name="estado">
            <option value="">Todos los estados</option>
            <?php foreach (MOTOCLUB_ESTADOS as $e): ?>
                <option value="<?= e($e) ?>"<?= $estado === $e ? ' selected' : '' ?>><?= e($e) ?></option>
            <?php endforeach; ?>
            <option value="<?= e(RETO_SIN_ESTADO) ?>"<?= $estado === RETO_SIN_ESTADO ? ' selected' : '' ?>><?= e(RETO_SIN_ESTADO_ETIQUETA) ?></option>
        </select>
        <button type="submit" class="boton boton-secundario boton-chico">Filtrar</button>
    </form>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Evento o reto</th><th>Fechas</th><th>Modalidad</th><th>Parche</th><th>Estatus</th><th>Participaciones</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($retos as $r): ?>
                <?php $insignia = reto_insignia($r); ?>
                <tr>
                    <td><strong><?= e($r['titulo']) ?></strong><br><small class="texto-suave"><?= e(RETO_TIPOS[$r['tipo']]) ?> · <?= e(reto_estados_texto($r, 3)) ?></small></td>
                    <td><?= e(reto_periodo($r)) ?></td>
                    <td><?= e(RETO_MODALIDADES[$r['modalidad']]) ?></td>
                    <td><?= $insignia !== null ? '<span class="insignia-celda">' . insignia_html($insignia, 36) . ' ' . e($insignia['nombre']) . '</span>' : '<span class="texto-suave">Sin parche</span>' ?></td>
                    <td><?= e(RETO_ESTATUS[$r['estatus']]) ?><br><?= reto_fase_html($r) ?></td>
                    <td>
                        <?= (int) $r['participaciones'] ?> · <?= (int) $r['aprobadas'] ?> aprobadas
                        <?php if ((int) $r['pendientes'] > 0): ?><br><span class="etiqueta etiqueta-pendiente"><?= (int) $r['pendientes'] ?> por revisar</span><?php endif; ?>
                    </td>
                    <td class="texto-derecha"><a class="boton boton-chico<?= (int) $r['pendientes'] > 0 ? '' : ' boton-secundario' ?>" href="<?= e(url('admin/reto.php?id=' . (int) $r['id'])) ?>"><?= (int) $r['pendientes'] > 0 ? 'Revisar' : 'Ver' ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$retos): ?>
                <tr><td colspan="7" class="texto-suave">No hay eventos ni retos<?= $estatus !== '' || $estado !== '' ? ' con esos filtros' : '' ?>.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
pagina_fin();
