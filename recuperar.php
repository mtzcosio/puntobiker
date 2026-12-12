<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

publica_redirigir_si_hay_sesion();

pagina_inicio('Recuperar contraseña');
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Recuperar contraseña</h1>
    <p class="texto-suave">Escribe tu correo. Si existe una cuenta, te enviaremos un enlace que vence en 1 hora.</p>
    <form method="post" action="<?= e(url('auth/recuperar.php')) ?>" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <?= campo('email', 'Correo electrónico', 'email', '', ['required' => true, 'autocomplete' => 'email', 'maxlength' => 190, 'autofocus' => true]) ?>
        <button type="submit" class="boton boton-bloque">Enviar enlace</button>
    </form>
    <p class="enlaces-pie"><a href="<?= e(url('login.php')) ?>">Volver a iniciar sesión</a></p>
</section>
<?php
pagina_fin();
