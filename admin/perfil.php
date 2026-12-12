<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

// Única página del panel accesible con restricciones pendientes (2FA o contraseña).
$usuario = Auth::requirePermiso('panel.ver', true);
require RAIZ . '/includes/vista_perfil.php';

pagina_inicio('Mi perfil', ['zona' => 'admin', 'actual' => 'perfil']);
$restriccion = Auth::restriccionPendiente($usuario);
if ($restriccion !== null) {
    echo aviso('aviso', $restriccion);
}
$scripts = vista_perfil($usuario);
?>
<section class="bloque">
    <h2>Mis sesiones</h2>
    <p><a href="<?= e(url('admin/sesiones.php')) ?>">Ver y cerrar mis sesiones abiertas</a></p>
</section>
<?php
pagina_fin($scripts);
