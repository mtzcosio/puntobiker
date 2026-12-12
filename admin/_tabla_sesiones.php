<?php
declare(strict_types=1);

/*
 * Parcial: tabla de sesiones. Espera $sesiones (list<array>) y opcionalmente
 * $mostrarUsuario (bool). Se incluye desde páginas que ya validaron permisos.
 */
if (!defined('RAIZ') || !isset($sesiones)) {
    http_response_code(404);
    exit;
}
$mostrarUsuario ??= false;
$volverSesiones = Auth::rutaActual() ?: 'admin/sesiones.php';
?>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><?php if ($mostrarUsuario): ?><th>Usuario</th><?php endif; ?><th>Dispositivo</th><th>Inicio</th><th>Último uso</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($sesiones as $s): ?>
            <tr>
                <?php if ($mostrarUsuario): ?><td><?= e($s['nombre']) ?><br><small class="texto-suave"><?= e($s['email']) ?></small></td><?php endif; ?>
                <td><?= e(sesiones_describir_agente((string) $s['agente'])) ?><?= $s['es_actual'] ? ' <span class="etiqueta etiqueta-activo">esta sesión</span>' : '' ?></td>
                <td><?= e(date('d/m/Y H:i', strtotime((string) $s['fecha_creacion']))) ?></td>
                <td><?= e(date('d/m/Y H:i', strtotime((string) $s['ultimo_uso']))) ?></td>
                <td>
                    <form method="post" action="<?= e(url('auth/sesiones.php')) ?>" data-confirmar="¿Cerrar esta sesión?">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="revocar">
                        <input type="hidden" name="sesion_id" value="<?= (int) $s['id'] ?>">
                        <input type="hidden" name="volver" value="<?= e($volverSesiones) ?>">
                        <button type="submit" class="boton boton-secundario boton-chico">Cerrar</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$sesiones): ?><tr><td colspan="<?= $mostrarUsuario ? 5 : 4 ?>" class="texto-suave">Sin sesiones activas.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
