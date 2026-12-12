<?php
declare(strict_types=1);

/*
 * Vista compartida del perfil (admin/perfil.php y app/perfil.php):
 * cambiar contraseña, alta/baja de 2FA y códigos de respaldo.
 */

/** Pinta el perfil y devuelve los scripts externos que necesita. */
function vista_perfil(array $usuario): array
{
    $scripts = [];
    $esAdmin = Auth::exigeDosPasos($usuario); // 2FA obligatorio para esta cuenta
    $tiene2fa = !empty($usuario['totp_activado_en']);
    $alta = $_SESSION['2fa_alta'] ?? null;
    $codigosNuevos = $_SESSION['codigos_respaldo'] ?? null;
    unset($_SESSION['codigos_respaldo']);
    $accion = e(url('auth/perfil.php'));
    $csrf = csrf_campo();
    ?>
<?php if (is_array($codigosNuevos)): ?>
<section class="bloque bloque-destacado" aria-labelledby="t-codigos">
    <h2 id="t-codigos">Tus códigos de respaldo</h2>
    <?= aviso('aviso', 'Guárdalos en un lugar seguro. Cada uno sirve una sola vez y no se volverán a mostrar.') ?>
    <ul class="codigos-respaldo">
        <?php foreach ($codigosNuevos as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?>
    </ul>
    <button type="button" class="boton boton-secundario" data-copiar="<?= e(implode("\n", $codigosNuevos)) ?>">Copiar códigos</button>
</section>
<?php endif; ?>

<section class="bloque" aria-labelledby="t-cuenta">
    <h2 id="t-cuenta">Mi cuenta</h2>
    <dl class="ficha">
        <div><dt>Nombre</dt><dd><?= e($usuario['nombre']) ?></dd></div>
        <div><dt>Correo</dt><dd><?= e($usuario['email']) ?></dd></div>
        <div><dt>Rol</dt><dd><?= e($usuario['rol_nombre']) ?></dd></div>
    </dl>
</section>

<section class="bloque" aria-labelledby="t-contrasena">
    <h2 id="t-contrasena">Cambiar contraseña</h2>
    <form method="post" action="<?= $accion ?>" class="formulario" novalidate>
        <?= $csrf ?>
        <input type="hidden" name="accion" value="cambiar_contrasena">
        <?= campo('actual', 'Contraseña actual', 'password', '', ['required' => true, 'autocomplete' => 'current-password', 'maxlength' => 200]) ?>
        <?= campo('nueva', 'Contraseña nueva', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'data-ayuda' => 'De 8 a 72 caracteres. No uses una contraseña común ni tu nombre o correo.']) ?>
        <?= campo('confirmar', 'Confirmar contraseña nueva', 'password', '', ['required' => true, 'autocomplete' => 'new-password', 'maxlength' => 72]) ?>
        <button type="submit" class="boton">Cambiar contraseña</button>
    </form>
</section>

<section class="bloque" aria-labelledby="t-2fa">
    <h2 id="t-2fa">Verificación en dos pasos (2FA)</h2>
    <?php if ($tiene2fa): ?>
        <?= aviso('exito', 'Activa desde el ' . date('d/m/Y', strtotime((string) $usuario['totp_activado_en'])) . '. Códigos de respaldo disponibles: ' . totp_respaldo_restantes((int) $usuario['id']) . '.') ?>
        <form method="post" action="<?= $accion ?>" class="formulario formulario-en-linea" novalidate>
            <?= $csrf ?>
            <input type="hidden" name="accion" value="respaldo_regenerar">
            <?= campo('codigo', 'Código de tu app', 'text', '', ['required' => true, 'inputmode' => 'numeric', 'pattern' => '[0-9]{6}', 'maxlength' => 6, 'autocomplete' => 'one-time-code']) ?>
            <button type="submit" class="boton boton-secundario">Generar códigos de respaldo nuevos</button>
        </form>
        <?php if (!$esAdmin): ?>
        <form method="post" action="<?= $accion ?>" class="formulario" novalidate data-confirmar="¿Desactivar la verificación en dos pasos?">
            <?= $csrf ?>
            <input type="hidden" name="accion" value="2fa_desactivar">
            <h3>Desactivar 2FA</h3>
            <?= campo('actual', 'Contraseña', 'password', '', ['id' => 'baja_actual', 'required' => true, 'autocomplete' => 'current-password', 'maxlength' => 200]) ?>
            <?= campo('codigo', 'Código de tu app o de respaldo', 'text', '', ['id' => 'baja_codigo', 'required' => true, 'maxlength' => 12, 'autocomplete' => 'one-time-code']) ?>
            <button type="submit" class="boton boton-peligro">Desactivar</button>
        </form>
        <?php else: ?>
            <p class="texto-suave">Tu rol exige 2FA, por eso no se puede desactivar. Si pierdes el teléfono, usa un código de respaldo o pide a un superadmin que lo restablezca.</p>
        <?php endif; ?>

    <?php elseif (is_array($alta)): ?>
        <?php
        $emisor = portal_nombre();
        $uri = totp_uri((string) $alta['secreto'], (string) $usuario['email'], $emisor);
        $scripts[] = QR_CDN;
        ?>
        <ol class="pasos">
            <li>Abre tu app de autenticación (Google Authenticator, Microsoft Authenticator, 1Password, Aegis…).</li>
            <li>Escanea este código QR:
                <div class="qr"><canvas id="qr_2fa" data-qr="<?= e($uri) ?>" width="220" height="220" role="img" aria-label="Código QR para la app de autenticación"></canvas></div>
                <p class="texto-suave">¿No puedes escanearlo? Escribe esta clave: <code class="clave-manual"><?= e(trim(chunk_split((string) $alta['secreto'], 4, ' '))) ?></code></p>
            </li>
            <li>Escribe el código de 6 dígitos que muestra la app:</li>
        </ol>
        <form method="post" action="<?= $accion ?>" class="formulario formulario-en-linea" novalidate>
            <?= $csrf ?>
            <input type="hidden" name="accion" value="2fa_activar">
            <?= campo('codigo', 'Código', 'text', '', ['required' => true, 'inputmode' => 'numeric', 'pattern' => '[0-9]{6}', 'maxlength' => 6, 'autocomplete' => 'one-time-code', 'autofocus' => true]) ?>
            <button type="submit" class="boton">Activar 2FA</button>
        </form>
        <?= totp_reloj_html() ?>
        <form method="post" action="<?= $accion ?>" class="formulario-en-linea">
            <?= $csrf ?>
            <input type="hidden" name="accion" value="2fa_cancelar">
            <button type="submit" class="boton boton-secundario boton-chico">Cancelar</button>
        </form>

    <?php else: ?>
        <?php if ($esAdmin): ?>
            <?= aviso('aviso', 'Tu rol exige la verificación en dos pasos. Actívala para poder usar el panel.') ?>
        <?php else: ?>
            <p>Agrega una capa extra de seguridad: además de tu contraseña, se pedirá un código de tu teléfono.</p>
        <?php endif; ?>
        <?php if (!cifrado_disponible()): ?>
            <?= aviso('error', 'El servidor no tiene APP_CLAVE configurada: no se puede activar 2FA todavía.') ?>
        <?php else: ?>
        <form method="post" action="<?= $accion ?>">
            <?= $csrf ?>
            <input type="hidden" name="accion" value="2fa_iniciar">
            <button type="submit" class="boton"><?= icono('llave') ?> Configurar 2FA</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php
    return $scripts;
}
