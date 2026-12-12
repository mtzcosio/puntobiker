<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

publica_redirigir_si_hay_sesion();
$volver = volver_seguro($_GET['volver'] ?? null, '');

pagina_inicio('Iniciar sesión');
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Iniciar sesión</h1>
    <form method="post" action="<?= e(url('auth/login.php')) ?>" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <?= campo('email', 'Correo electrónico', 'email', formulario_viejo('email'), ['required' => true, 'autocomplete' => 'username', 'maxlength' => 190, 'autofocus' => true]) ?>
        <?= campo('contrasena', 'Contraseña', 'password', '', ['required' => true, 'autocomplete' => 'current-password', 'maxlength' => 200]) ?>
        <button type="submit" class="boton boton-bloque">Entrar</button>
    </form>
    <p class="enlaces-pie">
        <a href="<?= e(url('recuperar.php')) ?>">¿Olvidaste tu contraseña?</a>
        <?php if (configuracion_valor('portal.registro_abierto', '1') === '1'): ?>
            · <a href="<?= e(url('registro.php')) ?>">Crear cuenta</a>
        <?php endif; ?>
    </p>
</section>
<?php
pagina_fin();
