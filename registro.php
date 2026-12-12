<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

publica_redirigir_si_hay_sesion();
if (configuracion_valor('portal.registro_abierto', '1') !== '1') {
    flash('info', 'El registro público está cerrado. Pide a tu motoclub que te dé de alta.');
    redirigir('login.php');
}

pagina_inicio('Crear cuenta');
?>
<section class="tarjeta tarjeta-centrada">
    <h1>Crear cuenta</h1>
    <p class="texto-suave">Tu cuenta inicia como <strong>Prospecto / Invitado</strong>. Tu motoclub te asignará el rol que corresponda.</p>
    <form method="post" action="<?= e(url('auth/registro.php')) ?>" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <?= campo('nombre', 'Nombre completo', 'text', formulario_viejo('nombre'), ['required' => true, 'autocomplete' => 'name', 'maxlength' => 120, 'autofocus' => true]) ?>
        <?= campo('email', 'Correo electrónico', 'email', formulario_viejo('email'), ['required' => true, 'autocomplete' => 'email', 'maxlength' => 190]) ?>
        <?= campo('contrasena', 'Contraseña', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'data-ayuda' => 'De 8 a 72 caracteres. No uses una contraseña común ni tu nombre o correo.']) ?>
        <?= campo('confirmar', 'Confirmar contraseña', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'maxlength' => 72]) ?>
        <?php $legales = legal_vigentes(); ?>
        <?php if ($legales): ?>
            <input type="hidden" name="legales_ids" value="<?= e(legal_ids_vigentes()) ?>">
            <label class="casilla"><input type="checkbox" name="acepto_legales" value="1" required>
                <?php
                $articulo = ['terminos' => 'los', 'privacidad' => 'el'];
                $enlaces = [];
                foreach (array_keys($legales) as $tipo) {
                    $enlaces[] = $articulo[$tipo] . ' <a href="' . e(url(LEGAL_TIPOS[$tipo][1])) . '" target="_blank" rel="noopener">' . e(LEGAL_TIPOS[$tipo][0]) . '</a>';
                }
                ?>
                <span>He leído y acepto <?= implode(' y ', $enlaces) ?>.</span></label>
        <?php endif; ?>
        <button type="submit" class="boton boton-bloque">Crear cuenta</button>
    </form>
    <p class="enlaces-pie"><a href="<?= e(url('login.php')) ?>">Ya tengo cuenta</a></p>
</section>
<?php
pagina_fin();
