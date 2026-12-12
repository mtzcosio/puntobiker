<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

publica_redirigir_si_hay_sesion();

$pendiente = $_SESSION['2fa_pendiente'] ?? null;
if (!is_array($pendiente) || time() - (int) ($pendiente['inicio'] ?? 0) > 300) {
    unset($_SESSION['2fa_pendiente']);
    flash('info', 'Inicia sesión para continuar.');
    redirigir('login.php');
}

pagina_inicio('Verificación en dos pasos', ['privada' => true]);
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Verificación en dos pasos</h1>
    <p class="texto-suave">Escribe el código de 6 dígitos de tu app de autenticación, o uno de tus códigos de respaldo.</p>
    <form method="post" action="<?= e(url('auth/2fa.php')) ?>" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <?= campo('codigo', 'Código', 'text', '', ['required' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'text', 'maxlength' => 12, 'autofocus' => true, 'spellcheck' => 'false']) ?>
        <button type="submit" class="boton boton-bloque">Verificar</button>
    </form>
    <?= totp_reloj_html() ?>
    <p class="enlaces-pie"><a href="<?= e(url('login.php')) ?>">Cancelar</a></p>
</section>
<?php
pagina_fin();
