<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$usuario = Auth::user();
$d = contacto_datos();
$redes = contacto_redes($d);
$correo = $d['correo'] !== '' ? validar_email($d['correo']) : null;
$tel = $d['telefono'] !== '' ? contacto_enlace_telefono($d['telefono']) : '';
$whatsapp = ctype_digit($d['whatsapp']) ? $d['whatsapp'] : '';
$mapa = $d['mapa_url'] !== '' ? contacto_normalizar_mapa($d['mapa_url']) : null;

pagina_inicio('Contacto', ['zona' => 'publica', 'privada' => $usuario !== null]);
?>
<section class="tarjeta contacto">
    <h1>Contacto</h1>
    <?php if (!contacto_hay_datos($d)): ?>
        <p class="texto-suave">Aún no hay información de contacto publicada.</p>
    <?php else: ?>
    <ul class="contacto-lista">
        <?php if ($correo !== null): ?>
            <li><?= icono('correo') ?><div><strong>Correo electrónico</strong><a href="mailto:<?= e($correo) ?>"><?= e($correo) ?></a></div></li>
        <?php endif; ?>
        <?php if ($tel !== ''): ?>
            <li><?= icono('telefono') ?><div><strong>Teléfono</strong><a href="<?= e($tel) ?>"><?= e($d['telefono']) ?></a></div></li>
        <?php endif; ?>
        <?php if ($whatsapp !== ''): ?>
            <li><?= icono('whatsapp') ?><div><strong>WhatsApp</strong>
                <a href="<?= e(contacto_enlace_whatsapp($whatsapp, $d['whatsapp_mensaje'])) ?>" target="_blank" rel="noopener noreferrer"><?= e(contacto_formato_whatsapp($whatsapp)) ?></a></div></li>
        <?php endif; ?>
        <?php if ($d['horario'] !== ''): ?>
            <li><?= icono('reloj') ?><div><strong>Horario de atención</strong><span class="texto-lineas"><?= e($d['horario']) ?></span></div></li>
        <?php endif; ?>
        <?php if ($d['domicilio'] !== '' || $mapa !== null): ?>
            <li><?= icono('ubicacion') ?><div><strong>Domicilio</strong>
                <?php if ($d['domicilio'] !== ''): ?><span class="texto-lineas"><?= e($d['domicilio']) ?></span><?php endif; ?>
                <?php if ($mapa !== null): ?><a href="<?= e($mapa) ?>" target="_blank" rel="noopener noreferrer">Ver en el mapa</a><?php endif; ?></div></li>
        <?php endif; ?>
    </ul>
    <?php if ($whatsapp !== ''): ?>
        <a class="boton" href="<?= e(contacto_enlace_whatsapp($whatsapp, $d['whatsapp_mensaje'])) ?>" target="_blank" rel="noopener noreferrer"><?= icono('whatsapp') ?> Escríbenos por WhatsApp</a>
    <?php endif; ?>
    <?php if ($redes): ?>
        <h2>Síguenos</h2>
        <div class="contacto-redes">
            <?php foreach ($redes as $red => [$nombre, $url]): ?>
                <a class="boton boton-secundario" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= icono($red) ?> <?= e($nombre) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php
pagina_fin();
