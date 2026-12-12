<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$usuario = Auth::requireUser();

$tiene2fa = !empty($usuario['totp_activado_en']);
$club = motoclub_de_usuario((int) $usuario['id']);
$solicitud = $club === null ? motoclub_ultima_solicitud((int) $usuario['id']) : null;
$invitaciones = $club === null ? integrante_invitaciones_para($usuario) : [];
$estadoClub = match (true) {
    $club !== null => $club['nombre'],
    $invitaciones !== [] => 'Invitación pendiente',
    $solicitud !== null && $solicitud['estatus'] === 'revision' => 'Solicitud en revisión',
    Auth::tienePermiso('motoclubs.solicitar') => 'Solicitar alta',
    default => 'Sin club',
};
// Ficha de emergencia: disponible para quien es integrante activo de un club activo.
$fichaEmergencia = null;
$misMotos = null;
if ($club !== null && $club['estatus'] === 'activo' && Auth::tienePermiso('perfil.propio.editar')) {
    $propio = emergencia_integrante_de_usuario((int) $usuario['id'], (int) $club['id']);
    $fichaEmergencia = $propio !== null ? emergencia_obtener((int) $propio['id']) : null;
    $misMotos = $propio !== null ? moto_listar((int) $propio['id']) : null;
}
$metaMotos = match (true) {
    $misMotos === null => 'Al unirte a un club',
    $misMotos === [] => 'Sin registrar',
    default => count($misMotos) === 1 ? moto_nombre($misMotos[0]) : count($misMotos) . ' motos',
};
$metaEmergencia = match (true) {
    $fichaEmergencia === null => 'Al unirte a un club',
    $fichaEmergencia['qr_activo'] => 'QR activo',
    $fichaEmergencia['existe'] => 'QR sin activar',
    default => 'Sin capturar',
};
// Módulos del panel: [icono, título, texto, ruta ('' = aún no existe), meta]
$modulos = [
    ['bandera', 'Mi motoclub', 'Tu club, su sede y su mesa directiva. Si eres presidente, solicita aquí el alta de tu club.', 'app/motoclub.php', $estadoClub],
    ['corazon', 'Ficha médica SOS', 'Tipo de sangre, alergias y contactos de emergencia, con un QR para tu casco o pulsera.', $fichaEmergencia !== null ? 'app/mi_expediente.php' : '', $metaEmergencia],
    ['moto', 'Mis motos', 'Marca, modelo, placa, número de serie, seguro y foto de cada una de tus motos.', $misMotos !== null ? 'app/mis_motos.php' : '', $metaMotos],
];

pagina_inicio('Inicio', ['zona' => 'app', 'actual' => 'inicio']);
?>
<?php if ($invitaciones): ?>
<section class="aviso aviso-info aviso-accion" role="status">
    <?= icono('bandera') ?>
    <p><strong><?= e($invitaciones[0]['club_nombre']) ?> te invitó a unirte como integrante.</strong></p>
    <a class="boton boton-chico" href="<?= e(url('app/motoclub.php')) ?>">Ver invitación <?= icono('flecha') ?></a>
</section>
<?php endif; ?>
<section class="bloque bienvenida" aria-labelledby="t-bienvenida">
    <span class="paso">01</span>
    <h2 id="t-bienvenida" class="bienvenida-titulo">Hola, <?= e(strtok((string) $usuario['nombre'], ' ') ?: (string) $usuario['nombre']) ?></h2>
    <p class="texto-suave">Entraste como <strong><?= e($usuario['rol_nombre']) ?></strong>. Aquí tienes tu motoclub, tu ficha médica de emergencia con QR y tus motos.</p>
</section>

<section class="tarjetas-modulos tarjetas-modulos-panel" aria-label="Próximos módulos">
    <?php foreach ($modulos as [$ico, $titulo, $texto, $ruta, $meta]): ?>
        <article class="modulo">
            <div class="modulo-arte" aria-hidden="true"><?= icono($ico) ?></div>
            <h3><?= e($titulo) ?></h3>
            <p><?= e($texto) ?></p>
            <div class="modulo-linea"></div>
            <div class="modulo-pie">
                <span class="modulo-meta"><?= e($meta) ?></span>
                <?php if ($ruta !== ''): ?><a class="boton boton-chico" href="<?= e(url($ruta)) ?>">Abrir <?= icono('flecha') ?></a><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<section class="panel" aria-label="Tu cuenta">
    <div class="panel-barra">
        <span class="insignia">Tu cuenta</span>
        <span class="panel-migas">Perfil · Contraseña · 2FA</span>
    </div>
    <div class="panel-cuerpo">
        <dl class="ficha">
            <div><dt>Nombre</dt><dd><?= e($usuario['nombre']) ?></dd></div>
            <div><dt>Correo</dt><dd><?= e($usuario['email']) ?></dd></div>
            <div><dt>Verificación en dos pasos</dt><dd><?= $tiene2fa ? '<span class="etiqueta etiqueta-activo">Activa</span>' : '<span class="etiqueta etiqueta-pendiente">Sin activar</span>' ?></dd></div>
        </dl>
    </div>
    <div class="panel-pie">
        <div class="panel-metrica">
            <span class="rotulo">Seguridad</span>
            <strong><?= $tiene2fa ? 'Cuenta protegida' : 'Activa el 2FA' ?></strong>
        </div>
        <a class="boton" href="<?= e(url('app/perfil.php')) ?>">Mi perfil <?= icono('flecha') ?></a>
    </div>
</section>
<?php
pagina_fin();
