<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$actor = Auth::requirePermiso('roles.ver');

$roles = datos_roles();
$permisos = datos_permisos();
$matriz = datos_matriz_permisos();
$puedeEditar = Auth::tienePermiso('roles.editar') && reglas_es_superadmin($actor);

$grupos = [];
foreach ($permisos as $p) {
    $grupos[$p['grupo']][] = $p;
}

pagina_inicio('Roles y permisos', ['zona' => 'admin', 'actual' => 'roles']);
?>
<?php if (!$puedeEditar): ?>
    <?= aviso('info', 'Vista de solo lectura. Solo un superadmin puede editar la matriz de permisos.') ?>
<?php else: ?>
    <?= aviso('info', 'Cada columna se guarda por separado. Los cambios aplican de inmediato a los usuarios con ese rol. El rol superadmin siempre tiene todos los permisos.') ?>
<?php endif; ?>

<div class="tabla-contenedor">
    <table class="tabla matriz">
        <thead>
            <tr>
                <th scope="col">Permiso</th>
                <?php foreach ($roles as $r): ?>
                    <th scope="col"><?= e($r['nombre']) ?><?= (int) $r['es_admin'] === 1 ? '<br><small class="texto-suave">panel admin</small>' : '' ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($grupos as $grupo => $lista): ?>
            <tr class="matriz-grupo"><th colspan="<?= count($roles) + 1 ?>"><?= e($grupo) ?></th></tr>
            <?php foreach ($lista as $p): ?>
                <tr>
                    <th scope="row"><code><?= e($p['clave']) ?></code><br><small class="texto-suave"><?= e($p['descripcion']) ?></small></th>
                    <?php foreach ($roles as $r): ?>
                        <?php $editable = $puedeEditar && $r['clave'] !== 'superadmin'; ?>
                        <td class="centrado">
                            <input type="checkbox" name="permisos[]" value="<?= (int) $p['id'] ?>"
                                form="rol_<?= (int) $r['id'] ?>"
                                aria-label="<?= e($p['clave'] . ' para ' . $r['nombre']) ?>"
                                <?= isset($matriz[(int) $r['id']][(int) $p['id']]) ? 'checked' : '' ?>
                                <?= $editable ? '' : 'disabled' ?>>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
        <?php if ($puedeEditar): ?>
        <tfoot>
            <tr>
                <th></th>
                <?php foreach ($roles as $r): ?>
                    <td class="centrado">
                        <?php if ($r['clave'] !== 'superadmin'): ?>
                        <form method="post" action="<?= e(url('auth/roles.php')) ?>" id="rol_<?= (int) $r['id'] ?>" data-confirmar="¿Guardar los permisos de «<?= e($r['nombre']) ?>»?">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="rol_id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" class="boton boton-chico">Guardar</button>
                        </form>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>
</div>

<section class="bloque">
    <h2>Roles</h2>
    <?php if (!Auth::dosPasosObligatorio()): ?>
        <?= aviso('aviso', 'El 2FA obligatorio está desactivado en este entorno (APP_2FA_OBLIGATORIO=0): la columna se guarda pero no se exige.') ?>
    <?php endif; ?>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Rol</th><th>Alcance</th><th>Verificación en dos pasos</th></tr></thead>
            <tbody>
            <?php foreach ($roles as $r): ?>
                <?php $esAdminRol = (int) $r['es_admin'] === 1; $exige = $esAdminRol || (int) $r['exige_2fa'] === 1; ?>
                <tr>
                    <td><strong><?= e($r['nombre']) ?></strong><br><code><?= e($r['clave']) ?></code></td>
                    <td><?= e($r['descripcion']) ?></td>
                    <td>
                        <span class="etiqueta <?= $exige ? 'etiqueta-activo' : 'etiqueta-pendiente' ?>"><?= $exige ? 'Obligatoria' : 'Opcional' ?></span>
                        <?php if ($esAdminRol): ?>
                            <br><small class="texto-suave">Siempre, por ser de administración.</small>
                        <?php elseif ($puedeEditar): ?>
                            <form method="post" action="<?= e(url('auth/roles.php')) ?>" class="formulario-en-linea"
                                data-confirmar="<?= e($exige ? '¿Dejar de exigir la verificación en dos pasos a «' . $r['nombre'] . '»?' : '¿Exigir la verificación en dos pasos a «' . $r['nombre'] . '»? Quien no la tenga deberá activarla para seguir usando el portal.') ?>">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="dos_pasos">
                                <input type="hidden" name="rol_id" value="<?= (int) $r['id'] ?>">
                                <?php if (!$exige): ?><input type="hidden" name="exige_2fa" value="1"><?php endif; ?>
                                <button type="submit" class="boton boton-secundario boton-chico"><?= $exige ? 'Hacer opcional' : 'Hacer obligatoria' ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php
pagina_fin();
