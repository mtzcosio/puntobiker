<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Ficha de emergencia pública: /e/CODIGO (el .htaccess reescribe a emergencia.php?c=CODIGO).
 * Es lo que ve quien escanea el QR del casco o la pulsera: sin sesión, sin índice de
 * buscadores ni caché, y solo las secciones que el integrante autorizó.
 * Los códigos que no existen cuentan como intento fallido por IP (evita adivinarlos).
 */

const EMERGENCIA_FALLOS_MAX = 30;          // códigos inválidos por IP en la ventana
const EMERGENCIA_FALLOS_MINUTOS = 15;

$codigo = strtolower(trim((string) ($_GET['c'] ?? '')));
$claveIp = limite_clave('ip', ip_hash());
$bloqueado = limite_excedido('emergencia', $claveIp, EMERGENCIA_FALLOS_MAX, EMERGENCIA_FALLOS_MINUTOS);
$ficha = $bloqueado ? null : emergencia_por_codigo($codigo);

header('X-Robots-Tag: noindex, nofollow, noarchive');
if ($ficha === null) {
    if (!$bloqueado) {
        limite_registrar_fallo('emergencia', $claveIp);
    }
    http_response_code($bloqueado ? 429 : 404);
    pagina_inicio('Información de emergencia', ['zona' => 'publica', 'privada' => true, 'indexar' => false]);
    ?>
    <article class="emergencia">
        <header class="emergencia-banda">
            <p class="emergencia-banda-titulo"><?= icono('alerta') ?> Información de emergencia</p>
            <p>Si alguien está herido, llama al 911.</p>
            <a class="boton emergencia-llamar" href="tel:911"><?= icono('telefono') ?> Llamar al 911</a>
        </header>
        <section class="bloque">
            <h1 class="emergencia-nombre">Este código no está disponible</h1>
            <p class="texto-suave">El QR fue desactivado o reemplazado por su dueño, o la dirección está incompleta. <?= $bloqueado ? 'Se hicieron demasiadas consultas desde esta conexión; intenta en unos minutos.' : '' ?></p>
        </section>
    </article>
    <?php
    pagina_fin();
    exit;
}

emergencia_registrar_consulta((int) $ficha['id']);
auditoria_registrar('emergencia_consultada', 'integrantes', (int) $ficha['integrante_id'], null, null);

$medicos = array_filter([
    'alergias' => $ficha['alergias'],
    'padecimientos' => $ficha['padecimientos'],
    'medicamentos' => $ficha['medicamentos'],
    'indicaciones' => $ficha['indicaciones'],
], static fn (string $v): bool => $v !== '');
$urlClub = $ficha['club_slug'] !== '' ? url(rawurlencode($ficha['club_slug'])) : '';
$actualizado = $ficha['fecha_modificacion'] !== '' ? $ficha['fecha_modificacion'] : $ficha['fecha_creacion'];

pagina_inicio('Información de emergencia', ['zona' => 'publica', 'privada' => true, 'indexar' => false]);
?>
<article class="emergencia">
    <header class="emergencia-banda">
        <p class="emergencia-banda-titulo"><?= icono('alerta') ?> Información de emergencia</p>
        <p>Si la persona está herida, llama primero al 911. No le retires el casco si no sabes hacerlo.</p>
        <a class="boton emergencia-llamar" href="tel:911"><?= icono('telefono') ?> Llamar al 911</a>
    </header>

    <section class="bloque emergencia-persona" aria-labelledby="t-persona">
        <h1 id="t-persona" class="emergencia-nombre"><?= e($ficha['nombre']) ?></h1>
        <p class="emergencia-sub">
            <?php if ($ficha['apodo'] !== ''): ?><span>«<?= e($ficha['apodo']) ?>»</span><?php endif; ?>
            <span><?= icono('bandera') ?> <?php if ($urlClub !== ''): ?><a href="<?= e($urlClub) ?>"><?= e($ficha['club_nombre']) ?></a><?php else: ?><?= e($ficha['club_nombre']) ?><?php endif; ?></span>
        </p>
    </section>

    <?php if ($ficha['qr_contactos'] && $ficha['contactos']): ?>
        <section class="bloque" aria-labelledby="t-contactos">
            <h2 id="t-contactos">Avisar a</h2>
            <ul class="emergencia-contactos">
                <?php foreach ($ficha['contactos'] as $i => $c): ?>
                    <li>
                        <div>
                            <strong><?= e((string) $c['nombre']) ?></strong>
                            <?php if (($c['parentesco'] ?? '') !== '' || $i === 0): ?>
                                <small class="texto-suave"><?= e(trim((string) ($c['parentesco'] ?? '') . ($i === 0 ? ' · contacto principal' : ''), ' ·')) ?></small>
                            <?php endif; ?>
                            <span class="emergencia-telefono"><?= e((string) $c['telefono']) ?></span>
                        </div>
                        <a class="boton<?= $i === 0 ? '' : ' boton-secundario' ?>" href="<?= e(contacto_enlace_telefono((string) $c['telefono'])) ?>"><?= icono('telefono') ?> Llamar</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($ficha['qr_medica']): ?>
        <section class="bloque" aria-labelledby="t-medica">
            <h2 id="t-medica">Datos médicos</h2>
            <div class="emergencia-claves">
                <div class="emergencia-sangre"><span class="rotulo">Tipo de sangre</span><strong><?= $ficha['sangre'] !== '' ? e($ficha['sangre']) : '—' ?></strong></div>
                <div><span class="rotulo">Donador de órganos</span><strong><?= e(EMERGENCIA_DONADOR[$ficha['donador']] ?? 'No indicado') ?></strong></div>
            </div>
            <?php if ($medicos): ?>
                <dl class="emergencia-datos">
                    <?php foreach ($medicos as $campo => $valor): ?>
                        <div class="<?= $campo === 'alergias' ? 'emergencia-alerta' : '' ?>">
                            <dt><?= $campo === 'alergias' ? icono('alerta') . ' ' : '' ?><?= e(emergencia_etiqueta($campo)) ?></dt>
                            <dd><?= nl2br(e($valor), false) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php else: ?>
                <p class="texto-suave">No registró alergias, padecimientos ni medicamentos.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($ficha['qr_seguro'] && $ficha['seguro'] !== ''): ?>
        <section class="bloque" aria-labelledby="t-seguro">
            <h2 id="t-seguro">Seguro médico</h2>
            <p><?= nl2br(e($ficha['seguro']), false) ?></p>
        </section>
    <?php endif; ?>

    <p class="texto-suave emergencia-pie">
        Información registrada por el integrante o su club<?= $actualizado !== '' ? ', actualizada el ' . e(expediente_fecha($actualizado)) : '' ?>.
        No sustituye la valoración de personal médico. Publicada en <?= e(portal_nombre()) ?> con su autorización.
    </p>
</article>
<?php
pagina_fin();
