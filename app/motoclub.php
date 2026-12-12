<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$usuario = Auth::requireUser();
$uid = (int) $usuario['id'];

$club = motoclub_de_usuario($uid);
$integrante = $club !== null ? motoclub_integrante_de_usuario($uid) : null;
$solicitud = $club === null ? motoclub_ultima_solicitud($uid) : null;
$enRevision = $solicitud !== null && $solicitud['estatus'] === 'revision';
$puedeSolicitar = $club === null && !$enRevision && Auth::tienePermiso('motoclubs.solicitar');
// Invitaciones de clubes para su correo verificado: se aceptan aquí mismo, sin volver al enlace del correo.
$invitaciones = $club === null ? integrante_invitaciones_para($usuario) : [];

$valores = [];
foreach (['nombre', 'siglas', 'lema', 'descripcion', 'ciudad', 'estado', 'estado_otro', 'pais', 'anio_fundacion', 'cargo', 'telefono'] as $c) {
    $valores[$c] = formulario_viejo($c);
}

pagina_inicio('Mi motoclub', ['zona' => 'app', 'actual' => 'motoclub']);
?>
<?php foreach ($invitaciones as $inv): ?>
    <?php $logoInv = motoclub_logo_url(['logo' => (string) $inv['club_logo']]); ?>
    <section class="panel club-panel" aria-labelledby="t-inv-<?= (int) $inv['id'] ?>">
        <div class="panel-barra">
            <span class="insignia">Invitación</span>
            <span class="panel-migas">Vence el <?= e(date('d/m/Y', strtotime((string) $inv['invitacion_vence']))) ?></span>
        </div>
        <div class="panel-cuerpo club-cabecera">
            <?php if ($logoInv !== ''): ?>
                <img class="club-logo" src="<?= e($logoInv) ?>" alt="" width="120" height="120">
            <?php else: ?>
                <span class="club-logo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
            <?php endif; ?>
            <div>
                <p class="rotulo">Te invitan a unirte a</p>
                <h2 id="t-inv-<?= (int) $inv['id'] ?>" class="club-nombre"><?= e($inv['club_nombre']) ?></h2>
                <p class="texto-suave">Como <strong><?= e($inv['nombre']) ?></strong><?= $inv['cargo'] !== '' ? ' · ' . e($inv['cargo']) : '' ?>. Al aceptar, el administrador del club verá tus datos de integrante y tú verás el directorio del club.</p>
            </div>
        </div>
        <div class="panel-pie">
            <form method="post" action="<?= e(url('auth/unirse.php')) ?>" class="formulario-en-linea">
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= (int) $inv['id'] ?>">
                <button type="submit" name="accion" value="aceptar" class="boton"><?= icono('exito') ?> Aceptar y unirme</button>
                <button type="submit" name="accion" value="rechazar" class="boton boton-secundario">Rechazar</button>
            </form>
        </div>
    </section>
<?php endforeach; ?>
<?php if ($club !== null): ?>
    <?php $logo = motoclub_logo_url($club); ?>
    <?php if ($club['estatus'] === 'suspendido'): ?>
        <?= aviso('aviso', 'Tu motoclub está suspendido por la administración del portal. Motivo: ' . ($club['revision_nota'] !== '' ? $club['revision_nota'] : 'no indicado') . '.') ?>
    <?php endif; ?>
    <section class="panel club-panel" aria-labelledby="t-club">
        <div class="panel-barra">
            <span class="insignia"><?= e(MOTOCLUB_ESTATUS[$club['estatus']] ?? $club['estatus']) ?></span>
            <span class="panel-migas"><?= e($integrante !== null && $integrante['cargo'] !== '' ? $integrante['cargo'] : 'Integrante') ?></span>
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
        <?php if ($club['descripcion'] !== ''): ?>
            <div class="panel-cuerpo"><p class="club-descripcion"><?= nl2br(e($club['descripcion'])) ?></p></div>
        <?php endif; ?>
        <div class="panel-pie">
            <div class="panel-metrica">
                <span class="rotulo">Integrantes activos</span>
                <strong><?= (int) integrante_conteo((int) $club['id'])['activos'] ?></strong>
            </div>
            <div class="acciones ficha-club-contacto">
                <?php if ($club['slug'] !== null): ?>
                    <a class="boton boton-secundario" href="<?= e(motoclub_ficha_url($club)) ?>" target="_blank" rel="noopener"><?= icono('ojo') ?> Ver ficha pública</a>
                <?php endif; ?>
                <?php if ($club['estatus'] === 'activo' && Auth::tienePermiso('club.editar')): ?>
                    <a class="boton boton-secundario" href="<?= e(url('app/ficha.php')) ?>"><?= icono('editar') ?> Editar ficha</a>
                <?php endif; ?>
                <?php if (Auth::tienePermiso('club.directorio.ver')): ?>
                    <a class="boton" href="<?= e(url('app/integrantes.php')) ?>"><?= Auth::tienePermiso('club.integrantes.gestionar') ? 'Gestionar integrantes' : 'Ver directorio' ?> <?= icono('flecha') ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

<?php elseif ($enRevision): ?>
    <section class="panel" aria-labelledby="t-revision">
        <div class="panel-barra">
            <span class="insignia">En revisión</span>
            <span class="panel-migas">Enviada el <?= e(date('d/m/Y H:i', strtotime((string) $solicitud['fecha_creacion']))) ?></span>
        </div>
        <div class="panel-cuerpo">
            <h2 id="t-revision" class="club-nombre"><?= e($solicitud['nombre']) ?></h2>
            <p>Tu solicitud de alta está en manos de la administración del portal. Cuando la aprueben serás el administrador del club y te avisaremos por correo a <strong><?= e($usuario['email']) ?></strong>.</p>
            <dl class="ficha">
                <div><dt>Sede</dt><dd><?= e(motoclub_sede($solicitud)) ?></dd></div>
                <div><dt>Tu cargo</dt><dd><?= e($solicitud['cargo_solicitante']) ?></dd></div>
                <div><dt>Teléfono de contacto</dt><dd><?= e($solicitud['telefono']) ?></dd></div>
            </dl>
        </div>
    </section>

<?php else: ?>
    <?php if ($solicitud !== null && $solicitud['estatus'] === 'rechazado'): ?>
        <?= aviso('aviso', 'Tu solicitud de «' . $solicitud['nombre'] . '» no fue aprobada. Motivo: ' . $solicitud['revision_nota']) ?>
    <?php endif; ?>
    <?php if ($invitaciones): ?>
        <p class="texto-suave">Si en lugar de unirte prefieres dar de alta tu propio motoclub, primero rechaza la invitación.</p>
    <?php elseif ($puedeSolicitar): ?>
        <section class="bloque bienvenida" aria-labelledby="t-alta">
            <span class="paso">01</span>
            <h2 id="t-alta" class="bienvenida-titulo">Da de alta tu motoclub</h2>
            <p class="texto-suave">Si eres presidente o secretario de un motoclub, envía la solicitud. La administración del portal la revisa y, al aprobarla, quedas como administrador del club para registrar a sus integrantes. Una cuenta solo puede pertenecer a un motoclub.</p>
        </section>
        <section class="bloque" aria-labelledby="t-solicitud">
            <h2 id="t-solicitud">Solicitud de alta</h2>
            <form method="post" action="<?= e(url('auth/motoclubs.php')) ?>" enctype="multipart/form-data" class="formulario formulario-rejilla" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="solicitar">
                <?= motoclub_campos_html($valores, true) ?>
                <div class="formulario-pie"><button type="submit" class="boton">Enviar solicitud <?= icono('flecha') ?></button></div>
            </form>
        </section>
    <?php else: ?>
        <section class="bloque" aria-labelledby="t-sin-club">
            <h2 id="t-sin-club">Aún no perteneces a un motoclub</h2>
            <p>Cuando el administrador de tu club te registre como integrante, aquí verás la información del club.</p>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php
pagina_fin();
