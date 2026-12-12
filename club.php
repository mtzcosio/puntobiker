<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Ficha pública de un motoclub. Llega por su liga: /JAMC_BIKERS (el .htaccess
 * la reescribe a club.php?c=JAMC_BIKERS). Solo se publica con el club activo;
 * la administración del portal y los integrantes del club la ven también en
 * otro estatus, con un aviso. El punto de reunión respeta su visibilidad.
 *
 * Orden: portada (escudo, nombre, contacto y redes) → índice fijo → dos columnas:
 * a la izquierda lo que se lee (el club, rodadas, mesa, galería, comunidad,
 * capítulos) y a la derecha lo que se consulta (datos, contacto, reunión, QR).
 */

$slug = get_texto('c');
$club = $slug !== '' && !motoclub_slug_reservado($slug) ? motoclub_por_slug($slug) : null;
if ($club === null || $club['estatus'] === 'rechazado') {
    pagina_error(404, 'No encontramos ese motoclub. Revisa la liga o búscalo en el directorio.');
}
$visitante = Auth::user();
$id = (int) $club['id'];
$esDelClub = $visitante !== null && ($propio = motoclub_de_usuario((int) $visitante['id'])) !== null && (int) $propio['id'] === $id;
$vistaPrevia = $club['estatus'] !== 'activo';
if ($vistaPrevia && !$esDelClub && !($visitante !== null && Auth::tienePermiso('motoclubs.gestionar'))) {
    pagina_error(404, 'No encontramos ese motoclub. Revisa la liga o búscalo en el directorio.');
}

$logo = motoclub_logo_url($club);
$integrantes = integrante_conteo($id)['activos'];
$capitulos = motoclub_capitulos($id);
$fotos = motoclub_fotos($id);
$mesa = (int) $club['mostrar_mesa'] === 1 ? motoclub_mesa_directiva($id) : [];
$estilos = motoclub_etiquetas_claves((string) $club['estilos_moto'], MOTOCLUB_ESTILOS);
$enfoques = motoclub_etiquetas_claves((string) $club['enfoques'], MOTOCLUB_ENFOQUES);
$eventos = motoclub_renglones((string) $club['eventos'], 50, 500) ?? [];
$alianzas = motoclub_alianzas_enlazadas(motoclub_renglones((string) $club['alianzas'], 50, 500) ?? [], $id);
$videos = array_values(array_filter(motoclub_renglones((string) $club['videos'], 50, 500) ?? [], static fn (string $v): bool => motoclub_normalizar_video($v) !== null));
$reunionVisible = motoclub_reunion_visible($club, $visitante);
$hayReunion = ($club['punto_reunion'] !== '' || $club['reunion_horario'] !== '' || $club['reunion_mapa'] !== '') && $club['reunion_visibilidad'] !== 'oculta';
$redes = motoclub_redes_ficha($club);
$whatsapp = $club['whatsapp'] !== '' ? contacto_enlace_whatsapp((string) $club['whatsapp'], 'Hola, vi la ficha de ' . $club['nombre'] . ' en ' . portal_nombre() . '.') : '';
$hayContacto = $redes !== [] || $club['correo_publico'] !== '' || $whatsapp !== '';
$texto = static fn (string $t): string => nl2br(e($t), false);
$tipo = MOTOCLUB_TIPOS[$club['tipo']] ?? $club['tipo'];
$aceptaProspectos = (int) $club['acepta_prospectos'] === 1;
$portada = $fotos[0] ?? null;
$externo = 'target="_blank" rel="noopener noreferrer nofollow"';

$hayClub = $club['descripcion'] !== '' || $club['historia'] !== '' || $club['significado_escudo'] !== '' || $club['colores'] !== '' || $club['fundadores'] !== '';
$hayRodadas = $estilos || $enfoques || $club['frecuencia_rodadas'] !== '' || $club['requisitos_ingreso'] !== '';
$parchesClub = insignia_de_club((int) $club['id']);
$parchesIntegrantes = insignia_de_integrantes_del_club((int) $club['id']);
$secciones = array_filter([
    'club' => $hayClub ? 'El club' : null,
    'rodadas' => $hayRodadas ? 'Rodadas' : null,
    'mesa' => $mesa ? 'Mesa directiva' : null,
    'galeria' => $fotos || $videos ? 'Galería' : null,
    'comunidad' => $eventos || $alianzas ? 'Comunidad' : null,
    'parches' => $parchesClub || $parchesIntegrantes ? 'Parches' : null,
    'capitulos' => $capitulos ? 'Capítulos' : null,
    'contacto' => $hayContacto || $hayReunion ? 'Contacto' : null,
]);

pagina_inicio($club['nombre'], ['zona' => 'publica', 'privada' => true]);
?>
<?php if ($vistaPrevia): ?>
    <?= aviso('aviso', 'Vista previa: la ficha no es pública porque el club está «' . (MOTOCLUB_ESTATUS[$club['estatus']] ?? $club['estatus']) . '».') ?>
<?php endif; ?>

<article class="ficha-club">
    <header class="panel ficha-portada<?= $portada ? ' con-foto' : '' ?>">
        <div class="ficha-portada-fondo">
            <?php if ($portada): ?>
                <img src="<?= e(archivo_url((string) $portada['archivo'])) ?>" alt="" width="<?= (int) $portada['ancho'] ?>" height="<?= (int) $portada['alto'] ?>">
            <?php endif; ?>
            <span class="insignia"><?= e($tipo) ?></span>
        </div>
        <div class="ficha-portada-cuerpo">
            <?php if ($logo !== ''): ?>
                <img class="ficha-portada-escudo" src="<?= e($logo) ?>" alt="Escudo de <?= e($club['nombre']) ?>" width="160" height="160">
            <?php else: ?>
                <span class="ficha-portada-escudo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
            <?php endif; ?>
            <div class="ficha-portada-texto">
                <?php if ($club['siglas'] !== ''): ?><p class="rotulo ficha-portada-siglas"><?= e($club['siglas']) ?></p><?php endif; ?>
                <h1 class="club-nombre"><?= e($club['nombre']) ?></h1>
                <?php if ($club['lema'] !== ''): ?><p class="club-lema">«<?= e($club['lema']) ?>»</p><?php endif; ?>
                <ul class="ficha-portada-datos">
                    <li><?= icono('ubicacion') ?> <?= e(motoclub_sede($club)) ?></li>
                    <?php if ($club['anio_fundacion'] !== null): ?><li><?= icono('calendario') ?> Desde <?= (int) $club['anio_fundacion'] ?></li><?php endif; ?>
                    <li><?= icono('usuarios') ?> <?= (int) $integrantes ?> <?= $integrantes === 1 ? 'integrante' : 'integrantes' ?></li>
                    <li><span class="etiqueta <?= $aceptaProspectos ? 'etiqueta-activo' : 'etiqueta-pendiente' ?>"><?= $aceptaProspectos ? 'Acepta prospectos' : 'Cupo cerrado' ?></span></li>
                </ul>
            </div>
        </div>
        <div class="ficha-portada-acciones">
            <?php if ($whatsapp !== ''): ?>
                <a class="boton" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= icono('whatsapp') ?> Escríbenos</a>
            <?php endif; ?>
            <?php if ($redes): ?>
                <ul class="ficha-redes" aria-label="Redes sociales">
                    <?php foreach (array_slice($redes, 0, 6) as $r): ?>
                        <li><a href="<?= e($r['url']) ?>" <?= $externo ?> title="<?= e($r['etiqueta']) ?>"><?= icono($r['icono']) ?> <?= e($r['nombre']) ?></a></li>
                    <?php endforeach; ?>
                    <?php if (count($redes) > 6): ?>
                        <li><a href="#contacto">+<?= count($redes) - 6 ?> más</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
            <a class="boton boton-secundario ficha-compartir" href="#compartir" data-compartir="<?= e(motoclub_ficha_url($club)) ?>" data-compartir-titulo="<?= e($club['nombre']) ?>"><?= icono('compartir') ?> Compartir</a>
            <?php if ($esDelClub && Auth::tienePermiso('club.editar')): ?>
                <a class="boton boton-secundario" href="<?= e(url('app/ficha.php')) ?>"><?= icono('editar') ?> Editar</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (count($secciones) > 1): ?>
        <nav class="ficha-indice" aria-label="Secciones de la ficha">
            <?php foreach ($secciones as $ancla => $nombreSeccion): ?>
                <a href="#<?= e($ancla) ?>"><?= e($nombreSeccion) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="ficha-columnas">
        <div class="ficha-principal">
            <?php if ($hayClub): ?>
            <section class="bloque" id="club" aria-labelledby="t-club">
                <h2 id="t-club">El club</h2>
                <?php if ($club['descripcion'] !== ''): ?>
                    <p class="ficha-club-entrada"><?= $texto((string) $club['descripcion']) ?></p>
                <?php endif; ?>
                <?php if ($club['colores'] !== '' || $club['fundadores'] !== ''): ?>
                    <dl class="ficha">
                        <?php if ($club['colores'] !== ''): ?><div><dt>Colores</dt><dd><?= e($club['colores']) ?></dd></div><?php endif; ?>
                        <?php if ($club['fundadores'] !== ''): ?><div><dt>Fundadores</dt><dd><?= $texto((string) $club['fundadores']) ?></dd></div><?php endif; ?>
                    </dl>
                <?php endif; ?>
                <?php if ($club['historia'] !== ''): ?>
                    <h3 class="rotulo">Historia y trayectoria</h3>
                    <p class="ficha-club-texto"><?= $texto((string) $club['historia']) ?></p>
                <?php endif; ?>
                <?php if ($club['significado_escudo'] !== ''): ?>
                    <h3 class="rotulo">Significado del escudo y los colores</h3>
                    <p class="ficha-club-texto"><?= $texto((string) $club['significado_escudo']) ?></p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($hayRodadas): ?>
            <section class="bloque" id="rodadas" aria-labelledby="t-rodadas">
                <h2 id="t-rodadas">Rodadas</h2>
                <div class="ficha-par">
                    <?php if ($estilos): ?>
                        <div>
                            <h3 class="rotulo">Motos que admiten</h3>
                            <ul class="chips"><?php foreach ($estilos as $x): ?><li><?= icono('moto') ?> <?= e($x) ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($enfoques): ?>
                        <div>
                            <h3 class="rotulo">Enfoque del club</h3>
                            <ul class="chips"><?php foreach ($enfoques as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($club['frecuencia_rodadas'] !== ''): ?>
                    <h3 class="rotulo">Frecuencia de rodadas</h3>
                    <p class="ficha-club-texto"><?= $texto((string) $club['frecuencia_rodadas']) ?></p>
                <?php endif; ?>
                <?php if ($club['requisitos_ingreso'] !== '' || $aceptaProspectos): ?>
                    <div class="ficha-requisitos<?= $aceptaProspectos ? '' : ' cerrado' ?>">
                        <h3 class="rotulo">¿Quieres unirte?</h3>
                        <p><strong><?= $aceptaProspectos ? 'El club acepta nuevos prospectos.' : 'Por ahora el club no recibe prospectos.' ?></strong></p>
                        <?php if ($club['requisitos_ingreso'] !== ''): ?><p class="ficha-club-texto"><?= $texto((string) $club['requisitos_ingreso']) ?></p><?php endif; ?>
                        <?php if ($aceptaProspectos && $whatsapp !== ''): ?>
                            <p><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= icono('whatsapp') ?> Pregunta por WhatsApp</a></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($mesa): ?>
            <section class="bloque" id="mesa" aria-labelledby="t-mesa">
                <h2 id="t-mesa">Mesa directiva</h2>
                <ul class="ficha-club-mesa">
                    <?php foreach ($mesa as $m): ?>
                        <li><span class="rotulo"><?= e($m['cargo']) ?></span><strong><?= e($m['nombre']) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if ($fotos || $videos): ?>
            <section class="bloque" id="galeria" aria-labelledby="t-galeria">
                <h2 id="t-galeria">Galería</h2>
                <?php if ($fotos): ?>
                    <ul class="galeria-club">
                        <?php foreach ($fotos as $f): ?>
                            <li>
                                <a href="<?= e(archivo_url((string) $f['archivo'])) ?>" target="_blank" rel="noopener">
                                    <img src="<?= e(archivo_url((string) $f['archivo'])) ?>" alt="<?= e($f['titulo'] !== '' ? $f['titulo'] : 'Foto de ' . $club['nombre']) ?>" loading="lazy"
                                        <?= $f['ancho'] ? 'width="' . (int) $f['ancho'] . '" height="' . (int) $f['alto'] . '"' : '' ?>>
                                </a>
                                <?php if ($f['titulo'] !== ''): ?><span><?= e($f['titulo']) ?></span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($videos): ?>
                    <h3 class="rotulo">Videos de rodadas</h3>
                    <ul class="ficha-videos">
                        <?php foreach ($videos as $v): ?>
                            <li><a href="<?= e($v) ?>" <?= $externo ?>><span class="ficha-video-sitio"><?= e(motoclub_video_sitio($v)) ?></span> <?= e(mb_strimwidth(preg_replace('#^https://(www\.)?#', '', $v) ?? $v, 0, 60, '…')) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($eventos || $alianzas): ?>
            <section class="bloque" id="comunidad" aria-labelledby="t-comunidad">
                <h2 id="t-comunidad">Comunidad</h2>
                <div class="ficha-par">
                    <?php if ($eventos): ?>
                        <div>
                            <h3 class="rotulo">Eventos</h3>
                            <ul class="ficha-club-lista"><?php foreach ($eventos as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($alianzas): ?>
                        <div>
                            <h3 class="rotulo">Alianzas y hermandades</h3>
                            <ul class="chips">
                                <?php foreach ($alianzas as $a): ?>
                                    <li><?php if ($a['url'] !== ''): ?><a href="<?= e($a['url']) ?>"><?= e($a['texto']) ?> <?= icono('flecha') ?></a><?php else: ?><?= e($a['texto']) ?><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($parchesClub || $parchesIntegrantes): ?>
            <section class="bloque" id="parches" aria-labelledby="t-parches">
                <h2 id="t-parches">Parches e insignias</h2>
                <?php if ($parchesClub): ?>
                    <h3 class="rotulo">Ganados por el club</h3>
                    <ul class="parches-vitrina" data-parches-grupo>
                        <?php foreach ($parchesClub as $o): ?>
                            <li class="parches-pieza"><?= insignia_ampliable_html($o, 96, ['Ganado por ' . $club['nombre'], $o['reto_titulo'] ? 'En «' . $o['reto_titulo'] . '»' : '', 'El ' . date('d/m/Y', strtotime((string) $o['otorgada_en']))]) ?><strong><?= e($o['nombre']) ?></strong>
                                <small class="texto-suave"><?= $o['reto_id'] ? '<a href="' . e(url('eventos.php?id=' . (int) $o['reto_id'])) . '">' . e((string) $o['reto_titulo']) . '</a> · ' : '' ?><?= e(date('Y', strtotime((string) $o['otorgada_en']))) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($parchesIntegrantes): ?>
                    <h3 class="rotulo">Ganados por sus integrantes</h3>
                    <ul class="parches-vitrina" data-parches-grupo>
                        <?php foreach ($parchesIntegrantes as $o): ?>
                            <li class="parches-pieza"><?= insignia_ampliable_html($o, 96, ['Lo ' . ((int) $o['veces'] === 1 ? 'ha ganado 1 integrante' : 'han ganado ' . (int) $o['veces'] . ' integrantes') . ' de ' . $club['nombre']]) ?><strong><?= e($o['nombre']) ?></strong>
                                <small class="texto-suave"><?= (int) $o['veces'] ?> <?= (int) $o['veces'] === 1 ? 'integrante' : 'integrantes' ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p><a href="<?= e(url('eventos.php')) ?>">Eventos y retos de ruta <?= icono('flecha') ?></a></p>
            </section>
            <?php endif; ?>

            <?php if ($capitulos): ?>
            <section class="bloque" id="capitulos" aria-labelledby="t-capitulos">
                <h2 id="t-capitulos">Capítulos</h2>
                <ul class="ficha-capitulos">
                    <li class="principal"><span class="rotulo">Sede principal</span><strong><?= e(motoclub_sede($club)) ?></strong></li>
                    <?php foreach ($capitulos as $cap): ?>
                        <li><span class="rotulo"><?= e($cap['nombre']) ?></span><strong><?= e(motoclub_sede($cap)) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>
        </div>

        <aside class="ficha-lateral" aria-label="Datos y contacto">
            <section class="bloque">
                <h2>Datos</h2>
                <dl class="ficha-datos">
                    <div><dt>Tipo</dt><dd><?= e($tipo) ?></dd></div>
                    <div><dt>Integrantes</dt><dd><?= (int) $integrantes ?></dd></div>
                    <div><dt>Fundado en</dt><dd><?= $club['anio_fundacion'] !== null ? (int) $club['anio_fundacion'] : '—' ?></dd></div>
                    <div><dt>Sedes</dt><dd><?= count($capitulos) + 1 ?></dd></div>
                </dl>
            </section>

            <?php if ($hayContacto || $hayReunion): ?>
            <section class="bloque" id="contacto" aria-labelledby="t-contacto">
                <h2 id="t-contacto">Contacto</h2>
                <?php if ($whatsapp !== '' || $club['correo_publico'] !== '' || $redes): ?>
                    <ul class="ficha-contacto">
                        <?php if ($whatsapp !== ''): ?>
                            <li><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= icono('whatsapp') ?><span><small>WhatsApp</small><?= e(contacto_formato_whatsapp((string) $club['whatsapp'])) ?></span></a></li>
                        <?php endif; ?>
                        <?php if ($club['correo_publico'] !== ''): ?>
                            <li><a href="mailto:<?= e($club['correo_publico']) ?>"><?= icono('correo') ?><span><small>Correo</small><?= e($club['correo_publico']) ?></span></a></li>
                        <?php endif; ?>
                        <?php foreach ($redes as $r): ?>
                            <li><a href="<?= e($r['url']) ?>" <?= $externo ?>><?= icono($r['icono']) ?><span><small><?= e($r['nombre']) ?></small><?= e($r['etiqueta']) ?></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($hayReunion): ?>
                    <div class="ficha-reunion">
                        <h3 class="rotulo"><?= icono('ubicacion') ?> Punto de reunión</h3>
                        <?php if ($reunionVisible): ?>
                            <?php if ($club['punto_reunion'] !== ''): ?><p><?= $texto((string) $club['punto_reunion']) ?></p><?php endif; ?>
                            <?php if ($club['reunion_horario'] !== ''): ?><p class="texto-suave"><?= icono('reloj') ?> <?= e($club['reunion_horario']) ?></p><?php endif; ?>
                            <?php if ($club['reunion_mapa'] !== ''): ?>
                                <p><a href="<?= e($club['reunion_mapa']) ?>" <?= $externo ?>>Ver en el mapa <?= icono('flecha') ?></a></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p><a href="<?= e(url('login.php?volver=' . rawurlencode('club.php?c=' . $club['slug']))) ?>">Entra al portal</a> para ver dónde se reúnen.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="bloque ficha-qr" id="compartir" aria-labelledby="t-compartir">
                <h2 id="t-compartir">Comparte la ficha</h2>
                <?= motoclub_qr_html($club, 180) ?>
                <p class="texto-suave ficha-liga-texto"><?= e(motoclub_ficha_url($club)) ?></p>
            </section>
        </aside>
    </div>

    <p class="enlaces-pie"><a href="<?= e(url('directorio.php')) ?>">Ver el directorio de motoclubs</a></p>
</article>
<?php
pagina_fin([QR_CDN]);
