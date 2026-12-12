<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Invitación de un motoclub a ligar la cuenta de un integrante. El enlace del
 * correo llega aquí por GET y solo muestra; se acepta con un POST (los antivirus
 * y vistas previas que abren enlaces no la consumen). Hay que entrar con la
 * cuenta del mismo correo al que se envió.
 */
$token = get_texto('token');
$usuario = Auth::user();
$invitacion = integrante_invitacion($token);
$volver = 'unirse.php?token=' . (tokens_formato_valido($token) ? $token : '');
$correoCoincide = $usuario !== null && $invitacion !== null
    && hash_equals((string) $invitacion['correo_invitacion'], mb_strtolower((string) $usuario['email']));
$logo = $invitacion !== null ? motoclub_logo_url(['logo' => (string) $invitacion['club_logo']]) : '';

pagina_inicio('Invitación a un motoclub', ['privada' => true]);
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Invitación a un motoclub</h1>
    <?php if ($invitacion === null || $invitacion['club_estatus'] !== 'activo'): ?>
        <?= aviso('error', 'La invitación no es válida, ya se usó o venció. Pide al administrador de tu club que te envíe otra.') ?>
    <?php else: ?>
        <div class="invitacion-club">
            <?php if ($logo !== ''): ?>
                <img class="club-logo" src="<?= e($logo) ?>" alt="" width="96" height="96">
            <?php else: ?>
                <span class="club-logo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
            <?php endif; ?>
            <div>
                <p class="rotulo">Te invitan a unirte a</p>
                <h2 class="club-nombre"><?= e($invitacion['club_nombre']) ?></h2>
                <p class="texto-suave">Como <strong><?= e($invitacion['nombre']) ?></strong><?= $invitacion['cargo'] !== '' ? ' · ' . e($invitacion['cargo']) : '' ?></p>
            </div>
        </div>

        <?php if ($usuario === null): ?>
            <p>Para aceptar, entra con la cuenta del correo al que llegó la invitación. Si aún no tienes cuenta, créala con ese mismo correo y confírmalo: al entrar verás la invitación en tu panel, en Mi motoclub.</p>
            <div class="acciones">
                <a class="boton" href="<?= e(url('login.php?volver=' . rawurlencode($volver))) ?>">Entrar</a>
                <a class="boton boton-secundario" href="<?= e(url('registro.php')) ?>">Crear cuenta</a>
            </div>
        <?php elseif (!$correoCoincide): ?>
            <?= aviso('aviso', 'La invitación es para otro correo. Cierra sesión y entra con la cuenta de ese correo, o pide al club que la envíe a ' . $usuario['email'] . '.') ?>
        <?php elseif (motoclub_integrante_de_usuario((int) $usuario['id']) !== null): ?>
            <?= aviso('aviso', 'Ya perteneces a un motoclub: una cuenta solo puede pertenecer a un club.') ?>
        <?php else: ?>
            <p>Al aceptar, tu cuenta queda ligada a este club: su administrador verá tu nombre y tus datos de integrante, y tú verás el directorio del club.</p>
            <form method="post" action="<?= e(url('auth/unirse.php')) ?>" class="formulario">
                <?= csrf_campo() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <button type="submit" class="boton boton-bloque">Aceptar y unirme</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <p class="enlaces-pie"><a href="<?= e(url($usuario !== null ? Auth::rutaInicio($usuario) : 'index.php')) ?>">Ir al inicio</a></p>
</section>
<?php
pagina_fin();
