<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * El enlace del correo llega aquí por GET. El token se consume solo al pulsar
 * el botón (POST): así los antivirus y vistas previas de correo que abren
 * enlaces no gastan el token.
 */
$token = get_texto('token');

pagina_inicio('Verificar correo', ['privada' => true]);
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Verificar correo</h1>
    <?php if (!tokens_formato_valido($token)): ?>
        <?= aviso('error', 'El enlace no es válido. Revisa que lo hayas copiado completo.') ?>
    <?php else: ?>
        <p>Pulsa el botón para confirmar tu correo y activar tu cuenta.</p>
        <form method="post" action="<?= e(url('auth/verificar.php')) ?>" class="formulario">
            <?= csrf_campo() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <button type="submit" class="boton boton-bloque">Confirmar mi correo</button>
        </form>
    <?php endif; ?>
    <p class="enlaces-pie"><a href="<?= e(url('login.php')) ?>">Ir a iniciar sesión</a></p>
</section>
<?php
pagina_fin();
