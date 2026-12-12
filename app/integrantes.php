<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

// Directorio para todo integrante con club.directorio.ver; la gestión exige club.integrantes.gestionar.
$usuario = Auth::requirePermiso('club.directorio.ver');
$club = motoclub_de_usuario((int) $usuario['id']);
$motivo = integrante_puede_gestionar($club);
$gestiona = $motivo === null;
$accion = e(url('auth/integrantes.php'));

$filtros = [
    'q' => mb_substr(get_texto('q'), 0, 100),
    'estatus' => $gestiona ? (validar_enum($_GET['estatus'] ?? null, ['activo', 'inactivo', 'todos']) ?? 'activo') : 'activo',
];
$id = $gestiona ? get_entero('id') : 0;
$integrante = $id > 0 ? integrante_obtener($id, (int) $club['id']) : null;
if ($id > 0 && $integrante === null) {
    pagina_error(404, 'El integrante no existe en tu club.');
}
$lista = $club !== null && $integrante === null ? integrante_listar((int) $club['id'], $filtros) : [];
$conteo = $club !== null ? integrante_conteo((int) $club['id']) : null;
$roles = array_column(datos_roles(), 'nombre', 'clave');
// Expedientes: Administrador de Club y Oficial de Ruta (club.expedientes.ver), club activo.
$verExpedientes = $club !== null && expediente_puede_ver($club) === null;
$resumen = $verExpedientes && $lista ? expediente_resumen_club((int) $club['id']) : [];

/** Botón de acción POST con CSRF. */
function integrante_boton(int $id, string $accion, string $etiqueta, string $confirmar = '', string $clase = 'boton-secundario'): string
{
    return '<form method="post" action="' . e(url('auth/integrantes.php')) . '" class="formulario-en-linea"'
        . ($confirmar !== '' ? ' data-confirmar="' . e($confirmar) . '"' : '') . '>'
        . csrf_campo()
        . '<input type="hidden" name="accion" value="' . e($accion) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" class="boton ' . e($clase) . ' boton-chico">' . e($etiqueta) . '</button></form>';
}

/** Celda «Cuenta» de la lista. */
function integrante_celda_cuenta(array $i, array $roles): string
{
    return match (integrante_estado_cuenta($i)) {
        'ligada' => e((string) $i['email']) . '<br><small class="texto-suave">' . e($roles[$i['rol_clave']] ?? (string) $i['rol_clave']) . '</small>',
        'invitado' => '<span class="etiqueta etiqueta-pendiente">Invitación enviada</span><br><small class="texto-suave">' . e((string) $i['correo_invitacion']) . '</small>',
        'vencida' => '<span class="etiqueta etiqueta-suspendido">Invitación vencida</span><br><small class="texto-suave">' . e((string) $i['correo_invitacion']) . '</small>',
        default => '<span class="texto-suave">Sin cuenta</span>',
    };
}

pagina_inicio($integrante !== null ? 'Integrante: ' . $integrante['nombre'] : 'Integrantes', ['zona' => 'app', 'actual' => 'integrantes']);
?>
<?php if ($club === null): ?>
    <section class="bloque" aria-labelledby="t-sin-club">
        <h2 id="t-sin-club">Aún no perteneces a un motoclub</h2>
        <p>Cuando el administrador de tu club te registre como integrante, aquí verás el directorio del club.</p>
        <p><a class="boton boton-secundario" href="<?= e(url('app/motoclub.php')) ?>">Ir a Mi motoclub</a></p>
    </section>

<?php elseif ($integrante !== null): ?>
    <?php
    $cuenta = integrante_estado_cuenta($integrante);
    $esYo = $integrante['usuario_id'] !== null && (int) $integrante['usuario_id'] === (int) $usuario['id'];
    $rolEditable = $cuenta === 'ligada' && integrante_validar_rol($usuario, $integrante, INTEGRANTE_ROL_INICIAL) === null;
    $activo = $integrante['estatus'] === 'activo';
    ?>
    <p class="fila-accion">
        <a href="<?= e(url('app/integrantes.php')) ?>">← Volver a integrantes</a>
        <?php if ($verExpedientes): ?><a class="boton boton-secundario boton-chico" href="<?= e(url('app/expediente.php?id=' . (int) $integrante['id'])) ?>"><?= icono('documento') ?> Ver expediente</a><?php endif; ?>
    </p>

    <section class="bloque" aria-labelledby="t-datos">
        <div class="bloque-cabecera">
            <h2 id="t-datos">Datos del integrante</h2>
            <span class="etiqueta etiqueta-<?= $activo ? 'activo' : 'suspendido' ?>"><?= $activo ? 'Activo' : 'Dado de baja' ?></span>
        </div>
        <form method="post" action="<?= $accion ?>" class="formulario formulario-rejilla" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="id" value="<?= (int) $integrante['id'] ?>">
            <?= campo('nombre', 'Nombre completo', 'text', (string) $integrante['nombre'], ['required' => true, 'maxlength' => 120]) ?>
            <?= campo('apodo', 'Apodo (opcional)', 'text', (string) $integrante['apodo'], ['maxlength' => 60]) ?>
            <?= campo('cargo', 'Cargo (opcional)', 'text', (string) $integrante['cargo'], ['maxlength' => 60, 'list' => 'cargos_integrante']) ?>
            <?php if ($rolEditable): ?>
                <div class="campo"><label for="c_rol">Rol en el portal</label>
                    <select id="c_rol" name="rol">
                        <?php foreach (INTEGRANTE_ROLES_ASIGNABLES as $clave): ?>
                            <option value="<?= e($clave) ?>"<?= $integrante['rol_clave'] === $clave ? ' selected' : '' ?>><?= e($roles[$clave] ?? $clave) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="formulario-pie"><button type="submit" class="boton">Guardar cambios</button></div>
        </form>
        <?php if ($rolEditable): ?>
            <p class="ayuda">Oficial de Ruta puede consultar los expedientes y fichas médicas del club. Al cambiar el rol se cierran sus sesiones.</p>
        <?php endif; ?>
    </section>

    <section class="bloque" aria-labelledby="t-cuenta">
        <h2 id="t-cuenta">Cuenta en el portal</h2>
        <?php if ($cuenta === 'ligada'): ?>
            <dl class="ficha">
                <div><dt>Correo</dt><dd><?= e((string) $integrante['email']) ?></dd></div>
                <div><dt>Rol</dt><dd><?= e($roles[$integrante['rol_clave']] ?? (string) $integrante['rol_clave']) ?></dd></div>
            </dl>
            <?php if (!$rolEditable && !$esYo): ?>
                <p class="ayuda">Es una cuenta de administración: su rol lo gestiona la administración del portal.</p>
            <?php endif; ?>
        <?php elseif (!$activo): ?>
            <p class="texto-suave">Reactívalo para invitarlo a ligar su cuenta.</p>
        <?php else: ?>
            <?php if ($cuenta === 'invitado' || $cuenta === 'vencida'): ?>
                <?= aviso($cuenta === 'invitado' ? 'info' : 'aviso', ($cuenta === 'invitado' ? 'Invitación enviada a ' : 'La invitación a ') . $integrante['correo_invitacion']
                    . ($cuenta === 'invitado' ? '; vence el ' . date('d/m/Y H:i', strtotime((string) $integrante['invitacion_vence'])) . '.' : ' venció. Puedes enviarla de nuevo.')) ?>
            <?php else: ?>
                <p class="texto-suave">No tiene cuenta. Si quiere entrar al portal para mantener al día su perfil, envíale una invitación: deberá aceptarla con la sesión iniciada en ese correo (si no tiene cuenta, la crea con ese mismo correo).</p>
            <?php endif; ?>
            <form method="post" action="<?= $accion ?>" class="formulario formulario-rejilla" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= (int) $integrante['id'] ?>">
                <?= campo('correo', 'Correo del integrante', 'email', (string) $integrante['correo_invitacion'], ['required' => true, 'maxlength' => 190, 'autocomplete' => 'off']) ?>
                <div class="formulario-pie">
                    <button type="submit" name="accion" value="invitar" class="boton"><?= icono('correo') ?> <?= $cuenta === 'sin_cuenta' ? 'Enviar invitación' : 'Enviar de nuevo' ?></button>
                    <?php if ($cuenta !== 'sin_cuenta'): ?>
                        <button type="submit" name="accion" value="cancelar_invitacion" class="boton boton-secundario" formnovalidate>Cancelar invitación</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <?php if (!$esYo): ?>
    <section class="bloque" aria-labelledby="t-baja">
        <h2 id="t-baja"><?= $activo ? 'Dar de baja' : 'Reactivar' ?></h2>
        <?php if ($activo): ?>
            <p class="texto-suave">Deja de contar como integrante del club (su registro se conserva y se puede reactivar).<?= $cuenta === 'ligada' ? ' Su cuenta vuelve a Prospecto, queda libre para unirse a otro club y se cierran sus sesiones.' : '' ?></p>
            <?= integrante_boton((int) $integrante['id'], 'baja', 'Dar de baja', '¿Dar de baja a ' . $integrante['nombre'] . '?', 'boton-peligro') ?>
        <?php else: ?>
            <p class="texto-suave">Vuelve a contar como integrante activo del club.</p>
            <?= integrante_boton((int) $integrante['id'], 'reactivar', 'Reactivar integrante', '¿Reactivar a ' . $integrante['nombre'] . '?', 'boton') ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

<?php else: ?>
    <?php if (!$gestiona && Auth::tienePermiso('club.integrantes.gestionar')): ?>
        <?= aviso('aviso', $motivo) ?>
    <?php endif; ?>

    <?php if ($gestiona): ?>
    <section class="tarjetas-datos" aria-label="Integrantes del club">
        <div class="dato"><span class="dato-etiqueta">Activos</span><strong class="dato-valor"><?= (int) $conteo['activos'] ?></strong></div>
        <div class="dato"><span class="dato-etiqueta">Con cuenta</span><strong class="dato-valor"><?= (int) $conteo['con_cuenta'] ?></strong></div>
        <div class="dato"><span class="dato-etiqueta">Invitaciones pendientes</span><strong class="dato-valor"><?= (int) $conteo['invitaciones'] ?></strong></div>
        <div class="dato"><span class="dato-etiqueta">Dados de baja</span><strong class="dato-valor"><?= (int) $conteo['inactivos'] ?></strong></div>
    </section>

    <form method="get" class="filtros" role="search">
        <div class="campo"><label for="f_q">Buscar</label><input id="f_q" type="search" name="q" value="<?= e($filtros['q']) ?>" placeholder="Nombre, apodo o cargo" maxlength="100"></div>
        <div class="campo"><label for="f_estatus">Estatus</label>
            <select id="f_estatus" name="estatus">
                <?php foreach (['activo' => 'Activos', 'inactivo' => 'Dados de baja', 'todos' => 'Todos'] as $clave => $etiqueta): ?>
                    <option value="<?= e($clave) ?>"<?= $filtros['estatus'] === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filtros-acciones">
            <button type="submit" class="boton">Filtrar</button>
            <a class="boton boton-secundario" href="<?= e(url('app/integrantes.php')) ?>">Limpiar</a>
        </div>
    </form>
    <?php endif; ?>

    <section class="bloque" aria-labelledby="t-lista">
        <div class="bloque-cabecera">
            <h2 id="t-lista"><?= $gestiona ? 'Integrantes' : 'Directorio' ?> · <?= e($club['nombre']) ?></h2>
        </div>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Nombre</th><th>Apodo</th><th>Cargo</th><?php if ($verExpedientes): ?><th>Etapa</th><?php endif; ?><?php if ($gestiona): ?><th>Cuenta</th><th>Estatus</th><?php endif; ?><?php if ($gestiona || $verExpedientes): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($lista as $i): ?>
                    <tr>
                        <td><strong><?= e($i['nombre']) ?></strong></td>
                        <td><?= $i['apodo'] !== '' ? e($i['apodo']) : '—' ?></td>
                        <td><?= $i['cargo'] !== '' ? e($i['cargo']) : '—' ?></td>
                        <?php if ($verExpedientes): ?>
                            <?php $r = $resumen[(int) $i['id']] ?? ['etapa' => EXPEDIENTE_ETAPA_INICIAL, 'vencidos' => 0]; ?>
                            <td><?= e(explode(' (', EXPEDIENTE_ETAPAS[$r['etapa']] ?? $r['etapa'])[0]) ?><?= $r['vencidos'] > 0 ? ' <span class="etiqueta etiqueta-suspendido" title="Licencia o documentos vencidos">' . (int) $r['vencidos'] . ' vencido' . ($r['vencidos'] === 1 ? '' : 's') . '</span>' : '' ?></td>
                        <?php endif; ?>
                        <?php if ($gestiona): ?>
                            <td><?= integrante_celda_cuenta($i, $roles) ?></td>
                            <td><span class="etiqueta etiqueta-<?= $i['estatus'] === 'activo' ? 'activo' : 'suspendido' ?>"><?= $i['estatus'] === 'activo' ? 'Activo' : 'Baja' ?></span></td>
                        <?php endif; ?>
                        <?php if ($gestiona || $verExpedientes): ?>
                            <td class="texto-derecha celda-acciones">
                                <?php if ($verExpedientes): ?><a class="boton boton-secundario boton-chico" href="<?= e(url('app/expediente.php?id=' . (int) $i['id'])) ?>"><?= icono('documento') ?> Expediente</a><?php endif; ?>
                                <?php if ($gestiona): ?><a class="boton boton-secundario boton-chico" href="<?= e(url('app/integrantes.php?id=' . (int) $i['id'])) ?>"><?= icono('editar') ?> Editar</a><?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$lista): ?>
                    <tr><td colspan="<?= 3 + ($verExpedientes ? 1 : 0) + ($gestiona ? 2 : 0) + ($gestiona || $verExpedientes ? 1 : 0) ?>" class="texto-suave">No hay integrantes con esos filtros.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($gestiona): ?>
    <section class="bloque" aria-labelledby="t-alta">
        <details<?= formulario_viejo('nombre') !== '' ? ' open' : '' ?>>
            <summary><h2 id="t-alta">Dar de alta un integrante</h2></summary>
            <form method="post" action="<?= $accion ?>" class="formulario formulario-rejilla" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="crear">
                <?= campo('nombre', 'Nombre completo', 'text', formulario_viejo('nombre'), ['required' => true, 'maxlength' => 120]) ?>
                <?= campo('apodo', 'Apodo (opcional)', 'text', formulario_viejo('apodo'), ['maxlength' => 60]) ?>
                <?= campo('cargo', 'Cargo (opcional)', 'text', formulario_viejo('cargo'), ['maxlength' => 60, 'list' => 'cargos_integrante']) ?>
                <?= campo('correo', 'Correo para invitarlo (opcional)', 'email', formulario_viejo('correo'), ['maxlength' => 190, 'autocomplete' => 'off',
                    'data-ayuda' => 'Déjalo vacío si no usará el portal. Si lo escribes, le enviamos una invitación para ligar su cuenta.']) ?>
                <div class="formulario-pie"><button type="submit" class="boton"><?= icono('mas') ?> Dar de alta</button></div>
            </form>
        </details>
    </section>
    <?php endif; ?>
<?php endif; ?>
<datalist id="cargos_integrante">
    <option value="Presidente"><option value="Vicepresidente"><option value="Secretario"><option value="Tesorero">
    <option value="Capitán de ruta"><option value="Sargento de armas"><option value="Road captain"><option value="Prospecto">
</datalist>
<?php
pagina_fin();
