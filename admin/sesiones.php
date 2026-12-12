<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$actor = Auth::requirePermiso('panel.ver');

$verTodas = Auth::tienePermiso('sesiones.gestionar') && get_texto('ver') === 'todas';

pagina_inicio('Sesiones', ['zona' => 'admin', 'actual' => 'sesiones']);
?>
<?php if (Auth::tienePermiso('sesiones.gestionar')): ?>
<nav class="pestanas" aria-label="Vista">
    <a href="<?= e(url('admin/sesiones.php')) ?>"<?= !$verTodas ? ' class="activo" aria-current="page"' : '' ?>>Mis sesiones</a>
    <a href="<?= e(url('admin/sesiones.php?ver=todas')) ?>"<?= $verTodas ? ' class="activo" aria-current="page"' : '' ?>>Todas las sesiones</a>
</nav>
<?php endif; ?>

<section class="bloque">
<?php if ($verTodas): ?>
    <?php $sesiones = sesiones_listar(null); $mostrarUsuario = true; ?>
    <?php require RAIZ . '/admin/_tabla_sesiones.php'; ?>
<?php else: ?>
    <?php $sesiones = sesiones_listar((int) $actor['id']); $mostrarUsuario = false; ?>
    <?php require RAIZ . '/admin/_tabla_sesiones.php'; ?>
    <form method="post" action="<?= e(url('auth/sesiones.php')) ?>" data-confirmar="¿Cerrar tus sesiones en todos los demás dispositivos?">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="revocar_otras">
        <input type="hidden" name="volver" value="admin/sesiones.php">
        <button type="submit" class="boton boton-secundario">Cerrar las demás sesiones</button>
    </form>
<?php endif; ?>
</section>
<?php
pagina_fin();
