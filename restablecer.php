<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$token = get_texto('token');
$valido = $token !== '' && tokens_validar($token, 'recuperacion_password') !== null;

pagina_inicio('Restablecer contraseña', ['privada' => true]);
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Restablecer contraseña</h1>
    <?php if (!$valido): ?>
        <?= aviso('error', 'El enlace no es válido o ya venció. Solicita uno nuevo.') ?>
        <p><a class="boton" href="<?= e(url('recuperar.php')) ?>">Solicitar enlace nuevo</a></p>
    <?php else: ?>
        <form method="post" action="<?= e(url('auth/restablecer.php')) ?>" class="formulario" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <?= campo('contrasena', 'Contraseña nueva', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'autofocus' => true, 'data-ayuda' => 'De 8 a 72 caracteres. No uses una contraseña común ni tu nombre o correo.']) ?>
            <?= campo('confirmar', 'Confirmar contraseña', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'maxlength' => 72]) ?>
            <button type="submit" class="boton boton-bloque">Guardar contraseña</button>
        </form>
    <?php endif; ?>
</section>
<?php
pagina_fin();
