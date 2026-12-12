<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$actor = Auth::requirePermiso('motoclubs.gestionar');

$id = get_entero('id');
$club = $id > 0 ? motoclub_obtener($id) : null;
if ($club === null) {
    pagina_error(404, 'El motoclub no existe.');
}
$integrantes = motoclub_integrantes($id);
$auditoria = Auth::tienePermiso('auditoria.ver') ? auditoria_listar(['entidad' => 'motoclubs', 'entidad_id' => (string) $id], 1, 15)['filas'] : [];
$logo = motoclub_logo_url($club);
$estatus = (string) $club['estatus'];
$accion = e(url('auth/motoclubs.php'));

pagina_inicio('Motoclub: ' . $club['nombre'], ['zona' => 'admin', 'actual' => 'motoclubs']);
?>
<p><a href="<?= e(url('admin/motoclubs.php')) ?>">← Volver a motoclubs</a></p>

<section class="panel club-panel" aria-labelledby="t-club">
    <div class="panel-barra">
        <span class="insignia"><?= e(MOTOCLUB_ESTATUS[$estatus] ?? $estatus) ?></span>
        <span class="panel-migas">Solicitud del <?= e(date('d/m/Y H:i', strtotime((string) $club['fecha_creacion']))) ?></span>
    </div>
    <div class="panel-cuerpo club-cabecera">
        <?php if ($logo !== ''): ?>
            <img class="club-logo" src="<?= e($logo) ?>" alt="Logo de <?= e($club['nombre']) ?>" width="120" height="120">
        <?php else: ?>
            <span class="club-logo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
        <?php endif; ?>
        <div>
            <h2 id="t-club" class="club-nombre"><?= e($club['nombre']) ?><?= $club['siglas'] !== '' ? ' <small>' . e($club['siglas']) . '</small>' : '' ?></h2>
            <?php if ($club['lema'] !== ''): ?><p class="club-lema">«<?= e($club['lema']) ?>»</p><?php endif; ?>
            <p class="texto-suave"><?= icono('ubicacion') ?> <?= e(motoclub_sede($club)) ?><?= $club['anio_fundacion'] !== null ? ' · Fundado en ' . (int) $club['anio_fundacion'] : '' ?></p>
        </div>
    </div>
    <div class="panel-cuerpo">
        <dl class="ficha">
            <div><dt>Solicitante</dt><dd><a href="<?= e(url('admin/usuario.php?id=' . (int) $club['solicitante_id'])) ?>"><?= e($club['solicitante_nombre']) ?></a></dd></div>
            <div><dt>Correo</dt><dd><?= e($club['solicitante_email']) ?></dd></div>
            <div><dt>Teléfono</dt><dd><?= $club['telefono'] !== '' ? e($club['telefono']) : '—' ?></dd></div>
            <div><dt>Cargo del solicitante</dt><dd><?= e($club['cargo_solicitante']) ?></dd></div>
            <?php if ($club['slug'] !== null): ?>
                <div><dt>Ficha pública<?= $estatus !== 'activo' ? ' (no publicada)' : '' ?></dt><dd><a href="<?= e(motoclub_ficha_url($club)) ?>" target="_blank" rel="noopener"><?= e($club['slug']) ?></a></dd></div>
            <?php endif; ?>
            <?php if ($club['fecha_revision'] !== null): ?>
                <div><dt>Revisó</dt><dd><?= e((string) ($club['revisor_nombre'] ?? '—')) ?> · <?= e(date('d/m/Y H:i', strtotime((string) $club['fecha_revision']))) ?></dd></div>
            <?php endif; ?>
            <?php if ($club['revision_nota'] !== ''): ?>
                <div><dt><?= $estatus === 'activo' ? 'Nota de aprobación' : 'Motivo' ?></dt><dd><?= e($club['revision_nota']) ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($club['descripcion'] !== ''): ?>
            <p class="club-descripcion"><?= nl2br(e($club['descripcion'])) ?></p>
        <?php endif; ?>
    </div>
</section>

<?php if ($estatus === 'revision'): ?>
<section class="paneles-dobles" aria-label="Revisión de la solicitud">
    <article class="panel">
        <div class="panel-barra"><span class="insignia">Aprobar</span></div>
        <form method="post" action="<?= $accion ?>" class="panel-cuerpo formulario"
              data-confirmar="¿Aprobar «<?= e($club['nombre']) ?>»? <?= e($club['solicitante_nombre']) ?> pasará a Administrador de Club y sus sesiones se cerrarán.">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="aprobar">
            <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
            <p class="texto-suave">El club queda activo, el solicitante pasa a <strong>Administrador de Club</strong> y queda registrado como su primer integrante (<?= e($club['cargo_solicitante']) ?>). Se le avisa por correo.</p>
            <?= campo('nota', 'Nota interna (opcional)', 'text', '', ['maxlength' => 500, 'data-ayuda' => 'Por ejemplo, la referencia o fecha del pago recibido.']) ?>
            <button type="submit" class="boton"><?= icono('exito') ?> Aprobar motoclub</button>
        </form>
    </article>
    <article class="panel">
        <div class="panel-barra"><span class="insignia">Rechazar</span></div>
        <form method="post" action="<?= $accion ?>" class="panel-cuerpo formulario" data-confirmar="¿Rechazar la solicitud de «<?= e($club['nombre']) ?>»?">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="rechazar">
            <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
            <p class="texto-suave">El motivo se envía al solicitante; podrá corregir y enviar una nueva solicitud.</p>
            <div class="campo"><label for="motivo_rechazo">Motivo</label>
                <textarea id="motivo_rechazo" name="motivo" rows="3" required minlength="5" maxlength="500"></textarea></div>
            <button type="submit" class="boton boton-peligro">Rechazar solicitud</button>
        </form>
    </article>
</section>
<?php elseif ($estatus === 'activo'): ?>
<section class="bloque" aria-labelledby="t-suspender">
    <h2 id="t-suspender">Suspender</h2>
    <form method="post" action="<?= $accion ?>" class="formulario formulario-rejilla" data-confirmar="¿Suspender «<?= e($club['nombre']) ?>»?">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="suspender">
        <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
        <?= campo('motivo', 'Motivo de la suspensión', 'text', '', ['required' => true, 'minlength' => 5, 'maxlength' => 500]) ?>
        <div class="formulario-pie"><button type="submit" class="boton boton-peligro">Suspender motoclub</button></div>
    </form>
</section>
<?php elseif ($estatus === 'suspendido'): ?>
<section class="bloque" aria-labelledby="t-reactivar">
    <h2 id="t-reactivar">Reactivar</h2>
    <form method="post" action="<?= $accion ?>" data-confirmar="¿Reactivar «<?= e($club['nombre']) ?>»?">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="reactivar">
        <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
        <button type="submit" class="boton">Reactivar motoclub</button>
    </form>
</section>
<?php endif; ?>

<?php if ($estatus !== 'revision' && $estatus !== 'rechazado'): ?>
<section class="bloque" aria-labelledby="t-integrantes">
    <h2 id="t-integrantes">Integrantes</h2>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Cargo</th><th>Cuenta</th><th>Estatus</th></tr></thead>
            <tbody>
            <?php foreach ($integrantes as $i): ?>
                <tr>
                    <td><?= e($i['nombre']) ?><?= $i['apodo'] !== '' ? ' <small class="texto-suave">«' . e($i['apodo']) . '»</small>' : '' ?></td>
                    <td><?= $i['cargo'] !== '' ? e($i['cargo']) : '—' ?></td>
                    <td><?= $i['usuario_id'] !== null ? e((string) $i['email']) : '<span class="texto-suave">Sin cuenta</span>' ?></td>
                    <td><span class="etiqueta etiqueta-<?= $i['estatus'] === 'activo' ? 'activo' : 'suspendido' ?>"><?= e($i['estatus']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$integrantes): ?>
                <tr><td colspan="4" class="texto-suave">Sin integrantes.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($estatus !== 'rechazado'): ?>
<section class="bloque" aria-labelledby="t-editar">
    <details>
        <summary><h2 id="t-editar">Editar datos del club</h2></summary>
        <form method="post" action="<?= $accion ?>" enctype="multipart/form-data" class="formulario formulario-rejilla" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="editar">
            <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
            <?= motoclub_campos_html($club, false) ?>
            <div class="formulario-pie"><button type="submit" class="boton">Guardar cambios</button></div>
        </form>
        <form method="post" action="<?= $accion ?>" class="formulario-en-linea" data-confirmar="Si cambias la liga, la anterior y los QR ya compartidos dejarán de funcionar. ¿Continuar?">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="liga">
            <input type="hidden" name="id" value="<?= (int) $club['id'] ?>">
            <?= campo('slug', 'Liga de la ficha', 'text', (string) $club['slug'], ['required' => true, 'minlength' => 3, 'maxlength' => 60, 'pattern' => '[A-Za-z0-9][A-Za-z0-9_\-]{2,59}']) ?>
            <button type="submit" class="boton boton-secundario">Cambiar liga</button>
        </form>
    </details>
</section>
<?php endif; ?>

<?php if ($auditoria): ?>
<section class="bloque" aria-labelledby="t-historial">
    <h2 id="t-historial">Historial</h2>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Acción</th><th>Usuario</th></tr></thead>
            <tbody>
            <?php foreach ($auditoria as $a): ?>
                <tr>
                    <td><?= e(date('d/m/Y H:i', strtotime((string) $a['fecha']))) ?></td>
                    <td><code><?= e($a['accion']) ?></code></td>
                    <td><?= e((string) ($a['usuario_nombre'] ?? '—')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php if (reglas_es_superadmin($actor)): ?>
    <?php $impacto = motoclub_impacto_eliminar($id); ?>
    <?= bloque_eliminar(url('auth/motoclubs.php'), $id, 'motoclub', (string) $club['nombre'], [
        'Su ficha pública, su liga /' . ($club['slug'] ?? '') . ', su QR y su lugar en el directorio dejan de existir.',
        $impacto['integrantes'] . ' integrante(s) activo(s) quedan dados de baja; ' . $impacto['cuentas'] . ' cuenta(s) vuelven a Prospecto y quedan libres para unirse a otro club.',
        'Los expedientes, fichas de emergencia y motos dejan de ser accesibles y los QR de emergencia dejan de funcionar.',
        $impacto['parches'] . ' parche(s) ganado(s) dejan de mostrarse en la vitrina y en la tabla de clubes.',
    ]) ?>
<?php endif; ?>
<?php
pagina_fin();
