<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$actor = Auth::requirePermiso('usuarios.ver');

$filtros = [
    'q' => mb_substr(get_texto('q'), 0, 100),
    'estatus' => validar_enum($_GET['estatus'] ?? null, DATOS_ESTATUS_USUARIO) ?? '',
    'rol_id' => (string) (validar_entero($_GET['rol_id'] ?? null, 1) ?? ''),
    'orden' => validar_enum($_GET['orden'] ?? null, array_keys(DATOS_ORDEN_USUARIOS)) ?? 'fecha',
    'dir' => validar_enum($_GET['dir'] ?? null, ['asc', 'desc']) ?? 'desc',
];
$pagina = max(1, get_entero('p', 1));
$porPagina = 20;
$resultado = datos_usuarios_listar($filtros, $pagina, $porPagina);
$roles = datos_roles();
$puedeCrear = Auth::tienePermiso('usuarios.crear');

pagina_inicio('Usuarios', ['zona' => 'admin', 'actual' => 'usuarios']);
?>
<form method="get" class="filtros" role="search">
    <div class="campo"><label for="f_q">Buscar</label><input id="f_q" type="search" name="q" value="<?= e($filtros['q']) ?>" placeholder="Nombre o correo" maxlength="100"></div>
    <div class="campo"><label for="f_estatus">Estatus</label>
        <select id="f_estatus" name="estatus">
            <option value="">Todos</option>
            <?php foreach (DATOS_ESTATUS_USUARIO as $est): ?>
                <option value="<?= e($est) ?>"<?= $filtros['estatus'] === $est ? ' selected' : '' ?>><?= e(ucfirst($est)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo"><label for="f_rol">Rol</label>
        <select id="f_rol" name="rol_id">
            <option value="">Todos</option>
            <?php foreach ($roles as $r): ?>
                <option value="<?= (int) $r['id'] ?>"<?= $filtros['rol_id'] === (string) $r['id'] ? ' selected' : '' ?>><?= e($r['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo"><label for="f_orden">Ordenar por</label>
        <select id="f_orden" name="orden">
            <?php foreach (['fecha' => 'Fecha de alta', 'nombre' => 'Nombre', 'email' => 'Correo', 'acceso' => 'Último acceso'] as $clave => $etiqueta): ?>
                <option value="<?= e($clave) ?>"<?= $filtros['orden'] === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo"><label for="f_dir">Dirección</label>
        <select id="f_dir" name="dir">
            <option value="desc"<?= $filtros['dir'] === 'desc' ? ' selected' : '' ?>>Descendente</option>
            <option value="asc"<?= $filtros['dir'] === 'asc' ? ' selected' : '' ?>>Ascendente</option>
        </select>
    </div>
    <div class="filtros-acciones">
        <button type="submit" class="boton">Filtrar</button>
        <a class="boton boton-secundario" href="<?= e(url('admin/usuarios.php')) ?>">Limpiar</a>
    </div>
</form>

<div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estatus</th><th>2FA</th><th>Último acceso</th></tr></thead>
        <tbody>
        <?php foreach ($resultado['filas'] as $u): ?>
            <tr>
                <td><a href="<?= e(url('admin/usuario.php?id=' . (int) $u['id'])) ?>"><?= e($u['nombre']) ?></a></td>
                <td><?= e($u['email']) ?></td>
                <td><?= e($u['rol_nombre']) ?></td>
                <td><span class="etiqueta etiqueta-<?= e($u['estatus']) ?>"><?= e($u['estatus']) ?></span></td>
                <td><?= $u['totp_activado_en'] ? 'Sí' : '—' ?></td>
                <td><?= $u['ultimo_acceso'] ? e(date('d/m/Y H:i', strtotime((string) $u['ultimo_acceso']))) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$resultado['filas']): ?>
            <tr><td colspan="6" class="texto-suave">No hay usuarios con esos filtros.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?= paginacion_html($pagina, $resultado['total'], $porPagina, 'admin/usuarios.php', array_filter($filtros, static fn ($v) => $v !== '')) ?>

<?php if ($puedeCrear): ?>
<section class="bloque" aria-labelledby="t-crear">
    <details<?= formulario_viejo('email') !== '' ? ' open' : '' ?>>
        <summary><h2 id="t-crear">Crear usuario</h2></summary>
        <form method="post" action="<?= e(url('auth/usuarios.php')) ?>" class="formulario formulario-rejilla" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="crear">
            <?= campo('nombre', 'Nombre completo', 'text', formulario_viejo('nombre'), ['required' => true, 'maxlength' => 120]) ?>
            <?= campo('email', 'Correo', 'email', formulario_viejo('email'), ['required' => true, 'maxlength' => 190]) ?>
            <div class="campo"><label for="c_rol">Rol</label>
                <select id="c_rol" name="rol_id" required>
                    <?php foreach ($roles as $r): ?>
                        <?php if ((int) $r['es_admin'] === 1 && !reglas_es_superadmin($actor)) { continue; } ?>
                        <option value="<?= (int) $r['id'] ?>"<?= $r['clave'] === 'miembro' ? ' selected' : '' ?>><?= e($r['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?= campo('contrasena', 'Contraseña inicial', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'data-ayuda' => 'Deberá cambiarla en su primer acceso.']) ?>
            <div class="formulario-pie"><button type="submit" class="boton">Crear usuario</button></div>
        </form>
    </details>
</section>
<?php endif; ?>
<?php
pagina_fin();
