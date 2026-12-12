<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$usuario = Auth::requireUser(true);
if ((int) $usuario['es_admin'] === 1 && Auth::restriccionPendiente($usuario) !== null) {
    redirigir('admin/perfil.php');
}
require RAIZ . '/includes/vista_perfil.php';

pagina_inicio('Mi perfil', ['zona' => 'app', 'actual' => 'perfil']);
$restriccion = Auth::restriccionPendiente($usuario);
if ($restriccion !== null) {
    echo aviso('aviso', $restriccion);
}
$scripts = vista_perfil($usuario);
$sesiones = sesiones_listar((int) $usuario['id']);
$mostrarUsuario = false;
?>
<section class="bloque">
    <h2>Mis sesiones</h2>
    <?php require RAIZ . '/admin/_tabla_sesiones.php'; ?>
    <form method="post" action="<?= e(url('auth/sesiones.php')) ?>" data-confirmar="¿Cerrar tus sesiones en todos los demás dispositivos?">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="revocar_otras">
        <input type="hidden" name="volver" value="app/perfil.php">
        <button type="submit" class="boton boton-secundario">Cerrar las demás sesiones</button>
    </form>
</section>
<?php
pagina_fin($scripts);
