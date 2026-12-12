<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Etiquetas imprimibles del QR de emergencia: casco, pulsera o llavero y tarjeta
 * para la cartera. Mismo alcance que app/mi_expediente.php (?id=N para un integrante
 * sin cuenta). Solo con el QR activo. Los QR los dibuja app.js en el navegador.
 */

$usuario = Auth::requirePermiso('perfil.propio.editar');
$club = motoclub_de_usuario((int) $usuario['id']);
$idPedido = get_entero('id');
[$integrante, $motivo] = emergencia_objetivo($usuario, $club, max(0, $idPedido));
$actual = $idPedido > 0 ? 'integrantes' : 'mi_expediente';
$volver = 'app/mi_expediente.php' . ($idPedido > 0 ? '?id=' . $idPedido : '');
if ($integrante === null) {
    pagina_inicio('Etiquetas del QR', ['zona' => 'app', 'actual' => $actual]);
    echo aviso('aviso', (string) $motivo);
    pagina_fin();
    exit;
}
$ficha = emergencia_obtener((int) $integrante['id']);
if (!$ficha['qr_activo']) {
    flash('aviso', 'Activa primero el QR de emergencia.');
    redirigir($volver);
}
$url = emergencia_url($ficha['qr_codigo']);
$partes = preg_split('/\s+/', trim((string) $integrante['nombre'])) ?: [];
$nombreCorto = $integrante['apodo'] !== '' ? $integrante['apodo'] : trim(($partes[0] ?? '') . ' ' . ($partes[1] ?? ''));
$sangre = $ficha['qr_medica'] && $ficha['sangre'] !== '' ? $ficha['sangre'] : '';
$principal = $ficha['qr_contactos'] ? ($ficha['contactos'][0] ?? null) : null;
$qr = static fn (string $clase): string => '<canvas class="' . $clase . '" data-qr="' . e($url) . '" width="600" height="600" role="img" aria-label="Código QR de emergencia"></canvas>';

pagina_inicio('Etiquetas del QR de emergencia', ['zona' => 'app', 'actual' => $actual]);
?>
<div class="no-imprimir">
    <p><a href="<?= e(url($volver)) ?>">← Volver</a></p>
    <section class="bloque" aria-labelledby="t-instrucciones">
        <h2 id="t-instrucciones">Imprime y pega tus etiquetas</h2>
        <ul class="emergencia-consejos">
            <li>Imprime al <strong>100 % (tamaño real)</strong>, sin «ajustar a la página». De preferencia en <strong>papel adhesivo de vinil</strong> resistente al agua, o enmica las etiquetas.</li>
            <li><strong>Casco:</strong> pégala por fuera, atrás o a un lado, donde se vea con el casco puesto. No la pongas sobre la visera.</li>
            <li><strong>Pulsera o llavero:</strong> recorta la tira y enróllala o enmícala. <strong>Tarjeta:</strong> llévala en la cartera junto a tu identificación.</li>
            <li>Antes de salir a rodar, escanéala con tu teléfono para comprobar que abre tu ficha.</li>
        </ul>
        <button type="button" class="boton" data-imprimir><?= icono('documento') ?> Imprimir etiquetas</button>
    </section>
</div>

<div class="calcos">
    <?php for ($i = 0; $i < 2; $i++): ?>
        <div class="calco calco-casco">
            <p class="calco-banda">Emergencia</p>
            <?= $qr('calco-codigo') ?>
            <p class="calco-texto">Escanéame · ICE<?= $sangre !== '' ? '<br><strong>Sangre ' . e($sangre) . '</strong>' : '' ?></p>
        </div>
    <?php endfor; ?>

    <?php for ($i = 0; $i < 2; $i++): ?>
        <div class="calco calco-pulsera">
            <?= $qr('calco-codigo') ?>
            <div>
                <p class="calco-titulo">Emergencia</p>
                <p class="calco-nombre"><?= e($nombreCorto) ?><?= $sangre !== '' ? ' · ' . e($sangre) : '' ?></p>
                <p class="calco-texto">Escanea para ver mi ficha médica</p>
            </div>
        </div>
    <?php endfor; ?>

    <div class="calco calco-tarjeta">
        <p class="calco-banda">Información de emergencia</p>
        <div class="calco-tarjeta-cuerpo">
            <?= $qr('calco-codigo') ?>
            <div>
                <p class="calco-nombre"><?= e($integrante['nombre']) ?></p>
                <p class="calco-texto"><?= e($club['nombre']) ?></p>
                <?php if ($sangre !== ''): ?><p class="calco-texto">Tipo de sangre: <strong><?= e($sangre) ?></strong></p><?php endif; ?>
                <?php if ($principal !== null): ?>
                    <p class="calco-texto">Avisar a: <strong><?= e((string) $principal['nombre']) ?></strong><br><?= e((string) $principal['telefono']) ?></p>
                <?php endif; ?>
                <p class="calco-texto calco-suave">Escanea el código para ver mi ficha de emergencia.</p>
            </div>
        </div>
    </div>
</div>
<?php
pagina_fin([QR_CDN]);
