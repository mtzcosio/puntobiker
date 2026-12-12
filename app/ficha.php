<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Ficha del motoclub: la captura su Administrador de Club (club.editar).
 * Siempre sobre el club de la SESIÓN. Lo que se guarda aquí es público en
 * la liga del club, salvo el punto de reunión según su visibilidad.
 *
 * Orden: resumen con avance → dos columnas. A la izquierda, el formulario
 * principal (un solo «Guardar», en el mismo orden que la ficha pública) y,
 * aparte, lo que se guarda al momento (galería, capítulos, liga y QR). A la
 * derecha, un índice fijo con lo que falta y el botón de guardar siempre a
 * la mano. Si hay cambios sin guardar, app.js avisa antes de salir.
 */

$usuario = Auth::requirePermiso('club.editar');
$club = motoclub_de_usuario((int) $usuario['id']);
$motivo = motoclub_ficha_puede_editar($club);

pagina_inicio('Ficha del club', ['zona' => 'app', 'actual' => 'ficha']);

if ($motivo !== null) {
    echo aviso('aviso', $motivo);
    pagina_fin();
    exit;
}

$id = (int) $club['id'];
// Si el último envío falló, se muestran los valores capturados en lugar de los guardados.
// (Clave propia: formulario_recordar() corta a 500 caracteres y la historia admite 3000.)
$viejo = is_array($_SESSION['_ficha_viejo'] ?? null) ? $_SESSION['_ficha_viejo'] : null;
unset($_SESSION['_ficha_viejo']);
$v = static function (string $campo) use ($club, $viejo): string {
    return $viejo !== null ? (string) ($viejo[$campo] ?? '') : (string) ($club[$campo] ?? '');
};
$casilla = static fn (string $campo): bool => $v($campo) === '1';
$area = static function (string $campo, string $etiqueta, int $max, int $filas = 4, string $ayuda = '') use ($v): string {
    $idCampo = 'campo_' . $campo;
    return '<div class="campo campo-completo"><label for="' . $idCampo . '">' . e($etiqueta) . '</label>'
        . '<textarea id="' . $idCampo . '" name="' . e($campo) . '" rows="' . $filas . '" maxlength="' . $max . '"'
        . ($ayuda !== '' ? ' aria-describedby="' . $idCampo . '_ayuda"' : '') . '>' . e($v($campo)) . '</textarea>'
        . ($ayuda !== '' ? '<small class="ayuda" id="' . $idCampo . '_ayuda">' . e($ayuda) . '</small>' : '') . '</div>';
};
$opciones = static function (array $catalogo, string $actual): string {
    $html = '';
    foreach ($catalogo as $clave => $etiqueta) {
        $html .= '<option value="' . e((string) $clave) . '"' . ((string) $clave === $actual ? ' selected' : '') . '>' . e($etiqueta) . '</option>';
    }
    return $html;
};
$capitulos = motoclub_capitulos($id);
$fotos = motoclub_fotos($id);
$fichaUrl = motoclub_ficha_url($club);
$logoActual = motoclub_logo_url($club);
$pais = $v('pais') !== '' ? $v('pais') : MOTOCLUB_PAIS_LOCAL;
$estado = $pais !== MOTOCLUB_PAIS_LOCAL && $v('estado_otro') !== '' ? $v('estado_otro') : $v('estado');

// Avance: secciones con contenido según lo GUARDADO (no lo capturado en un envío fallido).
$hayRed = false;
foreach (array_keys(MOTOCLUB_REDES) as $red) {
    $hayRed = $hayRed || (string) $club[$red] !== '';
}
$secciones = [
    // ancla => [título, ¿tiene contenido?, ¿se guarda al momento?]
    'basicos' => ['Datos básicos', $club['descripcion'] !== '' && $logoActual !== '', false],
    'identidad' => ['Identidad e historia', $club['historia'] !== '' || $club['significado_escudo'] !== '', false],
    'rodadas' => ['Rodadas e ingreso', $club['estilos_moto'] !== '' || $club['frecuencia_rodadas'] !== '', false],
    'reunion' => ['Punto de reunión', $club['punto_reunion'] !== '', false],
    'contacto' => ['Contacto y redes', $club['whatsapp'] !== '' || $club['correo_publico'] !== '' || $hayRed || $club['otras_redes'] !== '', false],
    'comunidad' => ['Comunidad', $club['eventos'] !== '' || $club['alianzas'] !== '' || $club['videos'] !== '', false],
    'galeria' => ['Galería', $fotos !== [], true],
    'capitulos' => ['Capítulos', $capitulos !== [], true],
    'liga' => ['Liga y QR', true, true],
];
$contables = array_diff_key($secciones, ['capitulos' => 1, 'liga' => 1]);   // opcionales: no cuentan
$listas = count(array_filter($contables, static fn (array $s): bool => $s[1]));
$porcentaje = (int) round($listas * 100 / count($contables));
$guardaAlMomento = '<span class="etiqueta">Se guarda al momento</span>';
?>
<header class="panel ficha-editor-resumen">
    <div class="panel-barra">
        <span class="insignia">Ficha pública</span>
        <span class="panel-migas"><?= e(MOTOCLUB_ESTATUS[$club['estatus']] ?? $club['estatus']) ?></span>
    </div>
    <div class="panel-cuerpo ficha-editor-cabecera">
        <?php if ($logoActual !== ''): ?>
            <img class="club-logo" src="<?= e($logoActual) ?>" alt="" width="88" height="88">
        <?php else: ?>
            <span class="club-logo club-logo-vacio" aria-hidden="true"><?= icono('bandera') ?></span>
        <?php endif; ?>
        <div class="ficha-editor-titulo">
            <h2 class="club-nombre"><?= e($club['nombre']) ?></h2>
            <p class="texto-suave">Lo que captures aquí lo ve cualquiera que abra la liga de tu club. El nombre solo lo cambia la administración del portal y el número de integrantes se calcula solo.</p>
            <div class="ficha-avance" role="group" aria-label="Avance de la ficha">
                <progress class="ficha-avance-barra" max="<?= count($contables) ?>" value="<?= $listas ?>" aria-labelledby="ficha-avance-texto"><?= $porcentaje ?>%</progress>
                <span id="ficha-avance-texto"><strong><?= $listas ?> de <?= count($contables) ?></strong> secciones con contenido</span>
            </div>
        </div>
        <div class="ficha-editor-acciones">
            <a class="boton boton-secundario" href="<?= e($fichaUrl) ?>" target="_blank" rel="noopener"><?= icono('ojo') ?> Ver ficha pública</a>
        </div>
    </div>
</header>

<div class="ficha-editor">
    <div class="ficha-editor-principal">
        <form method="post" action="<?= e(url('auth/ficha.php')) ?>" enctype="multipart/form-data" class="formulario" id="ficha-form" novalidate data-avisar-cambios>
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="guardar">

            <section class="bloque" id="basicos" aria-labelledby="t-basicos">
                <h2 id="t-basicos">Datos básicos</h2>
                <div class="formulario-rejilla">
                    <div class="campo"><label for="campo_tipo">Tipo de agrupación</label>
                        <select id="campo_tipo" name="tipo" required><?= $opciones(MOTOCLUB_TIPOS, $v('tipo')) ?></select></div>
                    <?= campo('siglas', 'Siglas (opcional)', 'text', $v('siglas'), ['maxlength' => 20]) ?>
                    <?= campo('anio_fundacion', 'Año de fundación (opcional)', 'number', $v('anio_fundacion'), ['min' => 1900, 'max' => (int) date('Y'), 'inputmode' => 'numeric']) ?>
                    <?= campo('lema', 'Lema (opcional)', 'text', $v('lema'), ['maxlength' => 160]) ?>
                    <?= $area('descripcion', 'Presentación del club', 1000, 4, 'Dos o tres líneas: quiénes son y qué los distingue. Es lo primero que se lee en la ficha.') ?>
                </div>

                <h3 class="rotulo">Sede principal</h3>
                <div class="formulario-rejilla">
                    <?= motoclub_ubicacion_html($pais, $estado) ?>
                    <?= campo('ciudad', 'Ciudad o municipio', 'text', $v('ciudad'), ['required' => true, 'maxlength' => 80]) ?>
                </div>

                <h3 class="rotulo">Escudo</h3>
                <div class="ficha-editor-logo">
                    <?php if ($logoActual !== ''): ?>
                        <img class="club-logo-previa" src="<?= e($logoActual) ?>" alt="Escudo actual" width="96" height="96">
                    <?php endif; ?>
                    <div class="campo">
                        <label for="campo_logo"><?= $logoActual !== '' ? 'Reemplazar escudo' : 'Subir escudo' ?></label>
                        <input id="campo_logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif" aria-describedby="campo_logo_ayuda">
                        <small class="ayuda" id="campo_logo_ayuda">PNG, JPG, WEBP o GIF; máximo 2 MB. Mejor cuadrado y con fondo transparente.</small>
                        <?php if ($logoActual !== ''): ?>
                            <label class="casilla"><input type="checkbox" name="quitar_logo" value="1"> Quitar el escudo</label>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="bloque" id="identidad" aria-labelledby="t-identidad">
                <h2 id="t-identidad">Identidad e historia</h2>
                <div class="formulario-rejilla">
                    <?= campo('colores', 'Colores oficiales', 'text', $v('colores'), ['maxlength' => 200, 'data-ayuda' => 'Por ejemplo: negro, naranja y blanco.']) ?>
                    <?= campo('fundadores', 'Fundadores', 'text', $v('fundadores'), ['maxlength' => 300]) ?>
                    <?= $area('historia', 'Historia y trayectoria', 3000, 8, 'Cómo nació el club, anécdotas e hitos en carretera. Hasta 3000 caracteres.') ?>
                    <?= $area('significado_escudo', 'Significado del escudo, parche y colores', 1000, 3) ?>
                </div>
                <div class="ficha-editor-opcion">
                    <label class="casilla"><input type="checkbox" name="mostrar_mesa" value="1"<?= $casilla('mostrar_mesa') ? ' checked' : '' ?>> Mostrar la mesa directiva en la ficha</label>
                    <p class="texto-suave">Aparecen los integrantes activos con cargo (su apodo o, si no tiene, su nombre; nunca su correo). Los cargos se asignan en <a href="<?= e(url('app/integrantes.php')) ?>">Integrantes</a>.</p>
                </div>
            </section>

            <section class="bloque" id="rodadas" aria-labelledby="t-rodadas">
                <h2 id="t-rodadas">Rodadas e ingreso</h2>
                <fieldset class="grupo-casillas">
                    <legend>Motos que admiten</legend>
                    <?= motoclub_casillas_html('estilos_moto', MOTOCLUB_ESTILOS, $v('estilos_moto')) ?>
                </fieldset>
                <fieldset class="grupo-casillas">
                    <legend>Enfoque del club</legend>
                    <?= motoclub_casillas_html('enfoques', MOTOCLUB_ENFOQUES, $v('enfoques')) ?>
                </fieldset>
                <div class="formulario-rejilla">
                    <?= $area('frecuencia_rodadas', 'Frecuencia de rodadas', 300, 2, 'Salidas de fin de semana, nocturnas, viajes largos (nacionales o internacionales).') ?>
                </div>
                <div class="ficha-editor-opcion">
                    <label class="casilla"><input type="checkbox" name="acepta_prospectos" value="1"<?= $casilla('acepta_prospectos') ? ' checked' : '' ?>> El club acepta nuevos prospectos</label>
                    <?= $area('requisitos_ingreso', 'Requisitos de ingreso', 1000, 4, 'Asistencia mínima, periodo de prueba (prospect o hangaround), cilindrada, documentos, etc.') ?>
                </div>
            </section>

            <section class="bloque" id="reunion" aria-labelledby="t-reunion">
                <h2 id="t-reunion">Punto de reunión</h2>
                <div class="formulario-rejilla">
                    <div class="campo campo-completo"><label for="campo_reunion_visibilidad">¿Quién puede verlo?</label>
                        <select id="campo_reunion_visibilidad" name="reunion_visibilidad"><?= $opciones(MOTOCLUB_REUNION_VISIBILIDAD, $v('reunion_visibilidad')) ?></select></div>
                    <?= $area('punto_reunion', 'Lugar', 300, 2, 'Por ejemplo: gasolinera, cafetería o sede del club.') ?>
                    <?= campo('reunion_horario', 'Días y horario', 'text', $v('reunion_horario'), ['maxlength' => 200, 'data-ayuda' => 'Por ejemplo: sábados 8:00 h.']) ?>
                    <?= campo('reunion_mapa', 'Enlace del mapa (opcional)', 'url', $v('reunion_mapa'), ['maxlength' => 500, 'data-ayuda' => 'Google Maps u OpenStreetMap.']) ?>
                </div>
            </section>

            <section class="bloque" id="contacto" aria-labelledby="t-contacto">
                <h2 id="t-contacto">Contacto y redes sociales</h2>
                <p class="texto-suave">Aparecen en la portada de la ficha y en «Contacto», cada red con un icono genérico y su nombre. Deja vacío lo que no uses.</p>
                <div class="formulario-rejilla">
                    <?= campo('whatsapp', 'WhatsApp del club', 'tel', $v('whatsapp'), ['_icono' => 'whatsapp', 'maxlength' => 20, 'data-ayuda' => '10 dígitos; es el botón principal de la ficha.']) ?>
                    <?= campo('correo_publico', 'Correo de contacto', 'email', $v('correo_publico'), ['_icono' => 'correo', 'maxlength' => 190, 'data-ayuda' => 'Público: usa uno del club, no el personal.']) ?>
                </div>
                <h3 class="rotulo">Redes sociales</h3>
                <div class="formulario-rejilla">
                    <?php foreach (MOTOCLUB_REDES as $red => [$nombreRed, $ayudaRed]): ?>
                        <?= campo($red, $nombreRed, 'text', $v($red), ['_icono' => $red, 'maxlength' => 255, 'data-ayuda' => $ayudaRed, 'inputmode' => 'url', 'autocomplete' => 'off', 'spellcheck' => 'false']) ?>
                    <?php endforeach; ?>
                    <?= $area('otras_redes', 'Otras redes o ligas (una por renglón)', 3000, 3, 'Telegram, Twitch, Spotify, Strava, Discord, Linktree… Hasta ' . MOTOCLUB_OTRAS_REDES_MAX . ' direcciones completas con https://. Se reconoce la red y se muestra con su icono.') ?>
                </div>
            </section>

            <section class="bloque" id="comunidad" aria-labelledby="t-comunidad">
                <h2 id="t-comunidad">Comunidad</h2>
                <div class="formulario-rejilla">
                    <?= $area('eventos', 'Eventos (uno por renglón)', 2000, 4, 'Aniversario, bendición de cascos, rodadas con causa…') ?>
                    <?= $area('alianzas', 'Alianzas y hermandades (una por renglón)', 1000, 3, 'Si escribes el nombre exacto de un motoclub del portal, la ficha enlaza a la suya.') ?>
                    <?= $area('videos', 'Videos de rodadas (un enlace por renglón)', 2000, 3, 'Enlaces https de YouTube, Facebook, Instagram, TikTok o Vimeo; hasta ' . MOTOCLUB_VIDEOS_MAX . '.') ?>
                </div>
            </section>

            <div class="ficha-editor-guardar">
                <button type="submit" class="boton">Guardar ficha <?= icono('flecha') ?></button>
                <span class="texto-suave">Galería, capítulos y liga se guardan aparte, cada uno con su botón.</span>
            </div>
        </form>

        <section class="bloque" id="galeria" aria-labelledby="t-galeria">
            <div class="bloque-cabecera"><h2 id="t-galeria">Galería de fotos</h2><?= $guardaAlMomento ?></div>
            <p class="texto-suave">Rodadas, parches, playeras. <strong>La primera foto es la portada de la ficha.</strong> Son públicas; se reducen a <?= MOTOCLUB_FOTO_LADO ?> px y se les quitan los datos de ubicación. Llevas <?= count($fotos) ?> de <?= MOTOCLUB_FOTOS_MAX ?>.</p>
            <?php if (count($fotos) < MOTOCLUB_FOTOS_MAX): ?>
                <form method="post" action="<?= e(url('auth/ficha.php')) ?>" enctype="multipart/form-data" class="formulario formulario-rejilla ficha-editor-subir">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="fotos_subir">
                    <div class="campo"><label for="campo_fotos">Fotos</label>
                        <input id="campo_fotos" type="file" name="fotos[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple required aria-describedby="campo_fotos_ayuda">
                        <small class="ayuda" id="campo_fotos_ayuda">JPG, PNG, WEBP o GIF; hasta <?= MOTOCLUB_FOTOS_POR_ENVIO ?> por envío, 10 MB c/u.</small></div>
                    <?= campo('titulo', 'Pie de foto (opcional)', 'text', '', ['maxlength' => 150]) ?>
                    <div class="campo campo-boton"><button type="submit" class="boton boton-secundario"><?= icono('subir') ?> Subir fotos</button></div>
                </form>
            <?php endif; ?>
            <?php if ($fotos): ?>
                <ul class="galeria-club galeria-editor">
                    <?php foreach ($fotos as $i => $f): ?>
                        <li>
                            <img src="<?= e(archivo_url((string) $f['archivo'])) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy" <?= $f['ancho'] ? 'width="' . (int) $f['ancho'] . '" height="' . (int) $f['alto'] . '"' : '' ?>>
                            <?php if ($i === 0): ?><span class="etiqueta etiqueta-primario galeria-portada">Portada</span><?php endif; ?>
                            <?php if ($f['titulo'] !== ''): ?><span><?= e($f['titulo']) ?></span><?php endif; ?>
                            <form method="post" action="<?= e(url('auth/ficha.php')) ?>" data-confirmar="¿Eliminar esta foto?">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="foto_eliminar">
                                <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                                <button type="submit" class="boton boton-secundario boton-chico">Eliminar</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="bloque" id="capitulos" aria-labelledby="t-capitulos">
            <div class="bloque-cabecera"><h2 id="t-capitulos">Capítulos</h2><?= $guardaAlMomento ?></div>
            <p class="texto-suave">Sedes del club en otras ciudades. La sede principal es <strong><?= e(motoclub_sede($club)) ?></strong> (se cambia en Datos básicos).</p>
            <?php if ($capitulos): ?>
                <ul class="ficha-club-lista">
                    <?php foreach ($capitulos as $cap): ?>
                        <li class="fila-accion">
                            <span><strong><?= e($cap['nombre']) ?></strong> · <?= e(motoclub_sede($cap)) ?></span>
                            <form method="post" action="<?= e(url('auth/ficha.php')) ?>" class="formulario-en-linea" data-confirmar="¿Quitar el capítulo <?= e($cap['nombre']) ?>?">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="capitulo_eliminar">
                                <input type="hidden" name="id" value="<?= (int) $cap['id'] ?>">
                                <button type="submit" class="boton boton-secundario boton-chico">Quitar</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (count($capitulos) < MOTOCLUB_CAPITULOS_MAX): ?>
                <details class="ficha-editor-agregar"<?= $capitulos ? '' : ' open' ?>>
                    <summary class="boton boton-secundario"><?= icono('mas') ?> Agregar capítulo</summary>
                    <form method="post" action="<?= e(url('auth/ficha.php')) ?>" class="formulario formulario-rejilla">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="capitulo_agregar">
                        <?= campo('capitulo_nombre', 'Nombre del capítulo', 'text', '', ['required' => true, 'maxlength' => 120]) ?>
                        <?= motoclub_ubicacion_html(MOTOCLUB_PAIS_LOCAL, '', 'capitulo_') ?>
                        <?= campo('capitulo_ciudad', 'Ciudad o municipio', 'text', '', ['required' => true, 'maxlength' => 80]) ?>
                        <div class="campo campo-boton"><button type="submit" class="boton"><?= icono('mas') ?> Agregar</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </section>

        <section class="bloque" id="liga" aria-labelledby="t-liga">
            <div class="bloque-cabecera"><h2 id="t-liga">Liga y QR</h2><?= $guardaAlMomento ?></div>
            <div class="ficha-liga">
                <?= motoclub_qr_html($club, 160) ?>
                <div>
                    <p>Dirección de la ficha de tu club. Compártela o imprime el QR para otros motoclubs:</p>
                    <p><a class="ficha-liga-url" href="<?= e($fichaUrl) ?>" target="_blank" rel="noopener"><?= e($fichaUrl) ?></a></p>
                    <details class="ficha-editor-agregar">
                        <summary class="boton boton-secundario boton-chico"><?= icono('editar') ?> Cambiar la liga</summary>
                        <?= aviso('aviso', 'Si cambias la liga, la anterior y los QR que ya compartiste o imprimiste dejan de funcionar.') ?>
                        <form method="post" action="<?= e(url('auth/ficha.php')) ?>" class="formulario-en-linea"
                              data-confirmar="La liga anterior y sus QR dejarán de funcionar. ¿Continuar?">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="liga">
                            <?= campo('slug', 'Nueva liga', 'text', (string) $club['slug'], ['required' => true, 'minlength' => 3, 'maxlength' => 60,
                                'pattern' => '[A-Za-z0-9][A-Za-z0-9_\-]{2,59}', 'data-ayuda' => 'Letras sin acento, números, guion y guion bajo.']) ?>
                            <button type="submit" class="boton boton-secundario">Cambiar</button>
                        </form>
                    </details>
                </div>
            </div>
        </section>
    </div>

    <aside class="ficha-editor-lateral" aria-label="Índice de la ficha">
        <nav class="bloque ficha-editor-indice">
            <h2>Secciones</h2>
            <ol>
                <?php foreach ($secciones as $ancla => [$titulo, $lista, $alMomento]): ?>
                    <?php if ($ancla === 'galeria'): ?><li class="separador" aria-hidden="true"></li><?php endif; ?>
                    <li class="<?= $lista ? 'lista' : 'pendiente' ?>">
                        <a href="#<?= e($ancla) ?>">
                            <?= $lista ? icono('exito') : '<span class="punto" aria-hidden="true"></span>' ?>
                            <span><?= e($titulo) ?><?php if (!$lista && $ancla !== 'capitulos'): ?> <span class="solo-lectores">(sin contenido)</span><?php endif; ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
            <button type="submit" form="ficha-form" class="boton ficha-editor-boton">Guardar ficha</button>
            <p class="texto-suave ficha-editor-nota" data-aviso-cambios hidden>Tienes cambios sin guardar.</p>
        </nav>
    </aside>
</div>
<?php
pagina_fin([QR_CDN]);
