<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('panel.ver');

$resumen = datos_resumen();
$alertas = datos_alertas_configuracion();
$etiquetasEstatus = ['pendiente' => 'Pendientes', 'activo' => 'Activos', 'suspendido' => 'Suspendidos'];

$solicitudes = Auth::tienePermiso('motoclubs.gestionar') ? motoclub_conteo()['revision'] : 0;

pagina_inicio('Resumen', ['zona' => 'admin', 'actual' => 'resumen']);
?>
<?php if ($solicitudes > 0): ?>
<section class="aviso aviso-aviso aviso-accion" role="status">
    <?= icono('bandera') ?>
    <p><strong><?= $solicitudes === 1 ? '1 solicitud de motoclub espera' : $solicitudes . ' solicitudes de motoclub esperan' ?> tu revisión.</strong></p>
    <a class="boton boton-chico" href="<?= e(url('admin/motoclubs.php?estatus=revision')) ?>">Revisar <?= icono('flecha') ?></a>
</section>
<?php endif; ?>
<?php if ($alertas): ?>
<section class="bloque" aria-labelledby="t-alertas">
    <h2 id="t-alertas">Alertas de configuración</h2>
    <?php foreach ($alertas as $a): ?>
        <?= aviso($a['tipo'], $a['mensaje']) ?>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="tarjetas-datos" aria-label="Indicadores">
    <?php foreach ($etiquetasEstatus as $clave => $etiqueta): ?>
        <div class="dato">
            <span class="dato-etiqueta">Usuarios <?= e(mb_strtolower($etiqueta)) ?></span>
            <strong class="dato-valor"><?= (int) $resumen['por_estatus'][$clave] ?></strong>
        </div>
    <?php endforeach; ?>
    <div class="dato">
        <span class="dato-etiqueta">Altas en 7 días</span>
        <strong class="dato-valor"><?= (int) $resumen['altas_7_dias'] ?></strong>
    </div>
    <div class="dato<?= $resumen['fallos_24h'] > 20 ? ' dato-alerta' : '' ?>">
        <span class="dato-etiqueta">Fallos de login (24 h)</span>
        <strong class="dato-valor"><?= (int) $resumen['fallos_24h'] ?></strong>
    </div>
    <div class="dato<?= $resumen['bloqueos_24h'] > 0 ? ' dato-alerta' : '' ?>">
        <span class="dato-etiqueta">Bloqueos por intentos (24 h)</span>
        <strong class="dato-valor"><?= (int) $resumen['bloqueos_24h'] ?></strong>
    </div>
</section>

<section class="bloque" aria-labelledby="t-recientes">
    <div class="bloque-cabecera">
        <h2 id="t-recientes">Altas recientes</h2>
        <?php if (Auth::tienePermiso('usuarios.ver')): ?>
            <a class="boton boton-secundario boton-chico" href="<?= e(url('admin/usuarios.php')) ?>">Ver todos</a>
        <?php endif; ?>
    </div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estatus</th><th>Alta</th></tr></thead>
            <tbody>
            <?php foreach ($resumen['recientes'] as $u): ?>
                <tr>
                    <td><?php if (Auth::tienePermiso('usuarios.ver')): ?><a href="<?= e(url('admin/usuario.php?id=' . (int) $u['id'])) ?>"><?= e($u['nombre']) ?></a><?php else: ?><?= e($u['nombre']) ?><?php endif; ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= e($u['rol_nombre']) ?></td>
                    <td><span class="etiqueta etiqueta-<?= e($u['estatus']) ?>"><?= e($u['estatus']) ?></span></td>
                    <td><?= e(date('d/m/Y H:i', strtotime((string) $u['fecha_creacion']))) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$resumen['recientes']): ?>
                <tr><td colspan="5" class="texto-suave">Sin usuarios todavía.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
pagina_fin();
