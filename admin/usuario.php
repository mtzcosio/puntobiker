<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$actor = Auth::requirePermiso('usuarios.ver');

$id = get_entero('id');
$u = $id > 0 ? datos_usuario_por_id($id) : null;
if ($u === null) {
    pagina_error(404, 'El usuario no existe.');
}

$esMismo = (int) $actor['id'] === $id;
$roles = datos_roles();
$notas = datos_notas_usuario($id);
$sesiones = Auth::tienePermiso('sesiones.gestionar') ? sesiones_listar($id) : [];
$auditoria = Auth::tienePermiso('auditoria.ver') ? auditoria_listar(['entidad' => 'usuarios', 'entidad_id' => (string) $id], 1, 15)['filas'] : [];
// Un no-superadmin no gestiona cuentas de administración (los botones se ocultan y el endpoint lo vuelve a validar).
$gestionable = !((int) $u['es_admin'] === 1 && !$esMismo && !reglas_es_superadmin($actor));

/** Botón de acción POST con CSRF. */
function boton_accion(int $id, string $accion, string $etiqueta, string $confirmar = '', string $clase = 'boton-secundario'): string
{
    return '<form method="post" action="' . e(url('auth/usuarios.php')) . '" class="formulario-en-linea"'
        . ($confirmar !== '' ? ' data-confirmar="' . e($confirmar) . '"' : '') . '>'
        . csrf_campo()
        . '<input type="hidden" name="accion" value="' . e($accion) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" class="boton ' . e($clase) . ' boton-chico">' . e($etiqueta) . '</button></form>';
}

pagina_inicio('Usuario: ' . $u['nombre'], ['zona' => 'admin', 'actual' => 'usuarios']);
?>
<p><a href="<?= e(url('admin/usuarios.php')) ?>">← Volver a usuarios</a></p>

<section class="bloque">
    <dl class="ficha">
        <div><dt>Nombre</dt><dd><?= e($u['nombre']) ?></dd></div>
        <div><dt>Correo</dt><dd><?= e($u['email']) ?> <?= $u['email_verificado_en'] ? '<span class="etiqueta etiqueta-activo">verificado</span>' : '<span class="etiqueta etiqueta-pendiente">sin verificar</span>' ?></dd></div>
        <div><dt>Rol</dt><dd><?= e($u['rol_nombre']) ?></dd></div>
        <div><dt>Estatus</dt><dd><span class="etiqueta etiqueta-<?= e($u['estatus']) ?>"><?= e($u['estatus']) ?></span></dd></div>
        <div><dt>Verificación en dos pasos</dt><dd><?= $u['totp_activado_en'] ? 'Activa desde ' . e(date('d/m/Y', strtotime((string) $u['totp_activado_en']))) : 'No activada' ?></dd></div>
        <div><dt>Debe cambiar contraseña</dt><dd><?= (int) $u['debe_cambiar_contrasena'] === 1 ? 'Sí' : 'No' ?></dd></div>
        <div><dt>Último acceso</dt><dd><?= $u['ultimo_acceso'] ? e(date('d/m/Y H:i', strtotime((string) $u['ultimo_acceso']))) : '—' ?></dd></div>
        <div><dt>Alta</dt><dd><?= e(date('d/m/Y H:i', strtotime((string) $u['fecha_creacion']))) ?></dd></div>
    </dl>
</section>

<?php if (!$gestionable): ?>
    <?= aviso('info', 'Es una cuenta de administración: solo un superadmin puede gestionarla.') ?>
<?php else: ?>
<section class="bloque" aria-labelledby="t-acciones">
    <h2 id="t-acciones">Acciones</h2>
    <div class="acciones">
        <?php if (Auth::tienePermiso('usuarios.editar')): ?>
            <?php if ($u['estatus'] !== 'activo'): ?><?= boton_accion($id, 'activar', 'Activar') ?><?php endif; ?>
            <?php if ($u['estatus'] !== 'suspendido' && !$esMismo): ?><?= boton_accion($id, 'suspender', 'Suspender', '¿Suspender esta cuenta? Se cerrarán sus sesiones.', 'boton-peligro') ?><?php endif; ?>
            <?php if (!$u['email_verificado_en']): ?>
                <?= boton_accion($id, 'reenviar_verificacion', 'Reenviar verificación') ?>
                <?= boton_accion($id, 'verificar_manual', 'Verificar manualmente', '¿Marcar el correo como verificado?') ?>
            <?php endif; ?>
            <?php if (!$esMismo && (int) $u['debe_cambiar_contrasena'] === 0): ?><?= boton_accion($id, 'forzar_contrasena', 'Forzar cambio de contraseña') ?><?php endif; ?>
        <?php endif; ?>
        <?php if (Auth::tienePermiso('usuarios.seguridad')): ?>
            <?php if ($u['totp_activado_en'] && !$esMismo): ?><?= boton_accion($id, 'restablecer_2fa', 'Restablecer 2FA', '¿Restablecer 2FA? Deberá configurarlo de nuevo.') ?><?php endif; ?>
            <?= boton_accion($id, 'cerrar_sesiones', 'Cerrar todas sus sesiones', '¿Cerrar todas las sesiones de esta cuenta?') ?>
        <?php endif; ?>
    </div>

    <?php if (Auth::tienePermiso('usuarios.editar') && !$esMismo): ?>
    <form method="post" action="<?= e(url('auth/usuarios.php')) ?>" class="formulario formulario-en-linea" data-confirmar="¿Cambiar el rol? Se cerrarán sus sesiones.">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="cambiar_rol">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="campo"><label for="rol_id">Cambiar rol</label>
            <select id="rol_id" name="rol_id">
                <?php foreach ($roles as $r): ?>
                    <?php if ((int) $r['es_admin'] === 1 && !reglas_es_superadmin($actor)) { continue; } ?>
                    <option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === (int) $u['rol_id'] ? ' selected' : '' ?>><?= e($r['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="boton boton-chico">Guardar rol</button>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="bloque" aria-labelledby="t-notas">
    <h2 id="t-notas">Notas internas</h2>
    <?php if (Auth::tienePermiso('usuarios.notas')): ?>
    <form method="post" action="<?= e(url('auth/usuarios.php')) ?>" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="nota_agregar">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="campo"><label for="nota">Nueva nota</label><textarea id="nota" name="nota" rows="3" maxlength="2000" required></textarea></div>
        <button type="submit" class="boton boton-chico">Agregar nota</button>
    </form>
    <?php endif; ?>
    <?php foreach ($notas as $n): ?>
        <article class="nota">
            <p><?= nl2br(e($n['nota'])) ?></p>
            <small class="texto-suave"><?= e($n['autor'] ?? 'Sistema') ?> · <?= e(date('d/m/Y H:i', strtotime((string) $n['fecha_creacion']))) ?></small>
        </article>
    <?php endforeach; ?>
    <?php if (!$notas): ?><p class="texto-suave">Sin notas.</p><?php endif; ?>
</section>

<?php if (Auth::tienePermiso('sesiones.gestionar')): ?>
<section class="bloque" aria-labelledby="t-sesiones">
    <h2 id="t-sesiones">Sesiones activas</h2>
    <?php require RAIZ . '/admin/_tabla_sesiones.php'; ?>
</section>
<?php endif; ?>

<?php if (Auth::tienePermiso('auditoria.ver')): ?>
<section class="bloque" aria-labelledby="t-auditoria">
    <div class="bloque-cabecera">
        <h2 id="t-auditoria">Auditoría de la cuenta</h2>
        <a class="boton boton-secundario boton-chico" href="<?= e(url('admin/auditoria.php?entidad=usuarios&entidad_id=' . $id)) ?>">Ver todo</a>
    </div>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Quién</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($auditoria as $a): ?>
                <tr>
                    <td><?= e(date('d/m/Y H:i', strtotime((string) $a['fecha']))) ?></td>
                    <td><?= e($a['usuario_email'] ?? '—') ?></td>
                    <td><code><?= e($a['accion']) ?></code></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$auditoria): ?><tr><td colspan="3" class="texto-suave">Sin eventos.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php if (Auth::tienePermiso('usuarios.eliminar') && !$esMismo && $gestionable): ?>
    <?php $clubUsuario = motoclub_de_usuario($id); ?>
    <?= bloque_eliminar(url('auth/usuarios.php'), $id, 'cuenta', (string) $u['nombre'], array_values(array_filter([
        'La persona ya no podrá entrar y se cierran todas sus sesiones.',
        $clubUsuario !== null ? 'Queda dada de baja en ' . $clubUsuario['nombre'] . ': su expediente se conserva en el club como integrante sin cuenta.' : null,
        'El correo ' . $u['email'] . ' no se podrá volver a registrar.',
    ]))) ?>
<?php endif; ?>
<?php
pagina_fin();
