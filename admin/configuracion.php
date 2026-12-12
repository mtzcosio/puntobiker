<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('configuracion.ver');

$puedeEditar = Auth::tienePermiso('configuracion.editar');
$secciones = ['identidad' => 'Identidad y tema', 'contacto' => 'Contacto', 'legales' => 'Documentos legales', 'smtp' => 'Correo (SMTP)', 'plantillas' => 'Plantillas de correo', 'pagos' => 'Pasarelas de pago'];
// 'plantilla' y 'tema' son alias de enlaces anteriores.
$seccion = validar_enum($_GET['seccion'] ?? null, array_keys($secciones + ['plantilla' => '', 'tema' => ''])) ?? 'identidad';
$seccion = ['plantilla' => 'plantillas', 'tema' => 'identidad'][$seccion] ?? $seccion;
$cfg = configuracion_activa();
$deshabilitado = $puedeEditar ? [] : ['disabled' => true];

pagina_inicio('Configuración', ['zona' => 'admin', 'actual' => 'configuracion']);
?>
<nav class="pestanas" aria-label="Secciones">
    <?php foreach ($secciones as $clave => $etiqueta): ?>
        <a href="<?= e(url('admin/configuracion.php?seccion=' . $clave)) ?>"<?= $seccion === $clave ? ' class="activo" aria-current="page"' : '' ?>><?= e($etiqueta) ?></a>
    <?php endforeach; ?>
</nav>
<?php if (!$puedeEditar): ?><?= aviso('info', 'Vista de solo lectura.') ?><?php endif; ?>
<?php if (!cifrado_disponible()): ?><?= aviso('error', 'Falta APP_CLAVE: los secretos (contraseña SMTP) no se pueden guardar.') ?><?php endif; ?>

<section class="bloque">
<?php if ($seccion === 'identidad'): ?>
    <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" enctype="multipart/form-data" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="seccion" value="identidad">
        <h3>Identidad</h3>
        <?= campo('portal_nombre', 'Nombre del portal', 'text', $cfg['portal.nombre'] ?? '', ['required' => true, 'maxlength' => 80] + $deshabilitado) ?>
        <div class="campo">
            <label for="logo">Logo (PNG, JPG, WEBP o GIF; máx. 2 MB)</label>
            <?php if (($cfg['portal.logo'] ?? '') !== '' && archivo_nombre_valido($cfg['portal.logo'])): ?>
                <img class="logo-vista" src="<?= e(archivo_url($cfg['portal.logo'])) ?>" alt="Logo actual">
                <label class="casilla"><input type="checkbox" name="quitar_logo" value="1"<?= $puedeEditar ? '' : ' disabled' ?>> Quitar logo</label>
            <?php endif; ?>
            <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif"<?= $puedeEditar ? '' : ' disabled' ?>>
        </div>
        <div class="campo">
            <label for="favicon">Favicon: ícono de la pestaña del navegador (PNG, JPG, WEBP o GIF; máx. 2 MB)</label>
            <div class="favicon-vista">
                <img src="<?= e(favicon_archivo() !== '' ? archivo_url(favicon_archivo()) : 'data:image/svg+xml,' . rawurlencode(favicon_svg())) ?>" alt="Favicon actual" width="32" height="32">
                <small><?= favicon_archivo() !== '' ? 'Favicon subido.' : 'Predeterminado: la moto con el color primario del tema.' ?></small>
            </div>
            <?php if (favicon_archivo() !== ''): ?>
                <label class="casilla"><input type="checkbox" name="quitar_favicon" value="1"<?= $puedeEditar ? '' : ' disabled' ?>> Quitar favicon (usar el predeterminado)</label>
            <?php endif; ?>
            <input id="favicon" type="file" name="favicon" accept="image/png,image/jpeg,image/webp,image/gif" aria-describedby="favicon-ayuda"<?= $puedeEditar ? '' : ' disabled' ?>>
            <small id="favicon-ayuda" class="ayuda">Usa una imagen cuadrada de al menos 192×192 px. Si no es cuadrada se recorta al centro. Se guarda como PNG de 192×192.</small>
        </div>
        <?php
        $imagenesRepositorio = repositorio_listar(['tipo' => 'imagen'], 1, 200)['filas'];
        $portadaActual = repositorio_portada();
        ?>
        <div class="campo">
            <label for="portal_portada">Imagen de portada del inicio</label>
            <?php if ($portadaActual !== null): ?>
                <img class="portada-vista" src="<?= e(repositorio_url($portadaActual)) ?>" alt="Portada actual">
            <?php endif; ?>
            <select id="portal_portada" name="portal_portada" aria-describedby="portal_portada_ayuda"<?= $puedeEditar ? '' : ' disabled' ?>>
                <option value="0">Ilustración predeterminada (moto con el color primario)</option>
                <?php foreach ($imagenesRepositorio as $img): ?>
                    <option value="<?= (int) $img['id'] ?>"<?= $portadaActual !== null && (int) $portadaActual['id'] === (int) $img['id'] ? ' selected' : '' ?>><?= e($img['titulo']) ?> (<?= (int) $img['ancho'] ?>×<?= (int) $img['alto'] ?>)</option>
                <?php endforeach; ?>
            </select>
            <small class="ayuda" id="portal_portada_ayuda">Se elige de las imágenes de <a href="<?= e(url('admin/archivos.php?tipo=imagen')) ?>">Archivos</a>. Se recorta en proporción 4:3; una foto horizontal de al menos 1000 px se ve mejor.</small>
        </div>
        <label class="casilla"><input type="checkbox" name="portal_registro_abierto" value="1"<?= ($cfg['portal.registro_abierto'] ?? '1') === '1' ? ' checked' : '' ?><?= $puedeEditar ? '' : ' disabled' ?>> Permitir el registro público (las cuentas nuevas son «Prospecto»)</label>

        <h3>Tema</h3>
        <div class="formulario-rejilla">
            <?= campo('tema_color_primario', 'Color primario', 'color', $cfg['tema.color_primario'] ?? TEMA_PRIMARIO_DEFECTO, $deshabilitado) ?>
            <?= campo('tema_color_acento', 'Color de acento', 'color', $cfg['tema.color_acento'] ?? '#0f766e', $deshabilitado) ?>
            <div class="campo"><label for="tema_modo">Modo por defecto</label>
                <select id="tema_modo" name="tema_modo"<?= $puedeEditar ? '' : ' disabled' ?>>
                    <?php foreach (['auto' => 'Automático (según el dispositivo)', 'claro' => 'Claro', 'oscuro' => 'Oscuro'] as $v => $t): ?>
                        <option value="<?= e($v) ?>"<?= ($cfg['tema.modo'] ?? 'auto') === $v ? ' selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if ($puedeEditar): ?><div class="formulario-pie"><button type="submit" class="boton">Guardar</button></div><?php endif; ?>
    </form>

<?php elseif ($seccion === 'contacto'): ?>
    <p class="texto-suave">Información de atención a clientes. Es <strong>pública</strong>: se muestra en la página <a href="<?= e(url('contacto.php')) ?>" target="_blank" rel="noopener">Contacto</a> y en el pie de las páginas públicas. Deja vacío lo que no quieras mostrar.</p>
    <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" class="formulario" novalidate autocomplete="off">
        <?= csrf_campo() ?>
        <input type="hidden" name="seccion" value="contacto">
        <h3><?= icono('correo') ?> Atención a clientes</h3>
        <div class="formulario-rejilla">
            <?= campo('contacto_correo', 'Correo electrónico', 'email', $cfg['contacto.correo'] ?? '', ['maxlength' => 190, 'placeholder' => 'contacto@puntobiker.com'] + $deshabilitado) ?>
            <?= campo('contacto_telefono', 'Teléfono', 'tel', $cfg['contacto.telefono'] ?? '', ['maxlength' => 40, 'placeholder' => '55 1234 5678 ext. 10'] + $deshabilitado) ?>
            <?= campo('contacto_whatsapp', 'WhatsApp', 'tel', ($cfg['contacto.whatsapp'] ?? '') !== '' ? contacto_formato_whatsapp($cfg['contacto.whatsapp']) : '', ['maxlength' => 25, 'placeholder' => '55 1234 5678', 'data-ayuda' => '10 dígitos (México) o con lada internacional.'] + $deshabilitado) ?>
            <?= campo('contacto_whatsapp_mensaje', 'Mensaje inicial de WhatsApp (opcional)', 'text', $cfg['contacto.whatsapp_mensaje'] ?? '', ['maxlength' => 200, 'placeholder' => 'Hola, quiero información sobre…'] + $deshabilitado) ?>
        </div>
        <div class="campo">
            <label for="contacto_horario"><?= icono('reloj') ?> Horario de atención</label>
            <textarea id="contacto_horario" name="contacto_horario" rows="3" maxlength="400" placeholder="Lunes a viernes de 9:00 a 18:00&#10;Sábados de 10:00 a 14:00"<?= $puedeEditar ? '' : ' disabled' ?>><?= e($cfg['contacto.horario'] ?? '') ?></textarea>
        </div>
        <h3><?= icono('ubicacion') ?> Domicilio</h3>
        <div class="campo">
            <label for="contacto_domicilio">Dirección</label>
            <textarea id="contacto_domicilio" name="contacto_domicilio" rows="3" maxlength="400" placeholder="Calle y número, colonia&#10;Alcaldía o municipio, estado, C.P."<?= $puedeEditar ? '' : ' disabled' ?>><?= e($cfg['contacto.domicilio'] ?? '') ?></textarea>
        </div>
        <?= campo('contacto_mapa_url', 'Enlace al mapa (opcional)', 'url', $cfg['contacto.mapa_url'] ?? '', ['maxlength' => 500, 'placeholder' => 'https://maps.app.goo.gl/…', 'data-ayuda' => 'En Google Maps: Compartir → Copiar vínculo.'] + $deshabilitado) ?>
        <h3>Redes sociales</h3>
        <div class="formulario-rejilla">
            <?php foreach (CONTACTO_REDES as $red => [$nombreRed]): ?>
                <?= campo('contacto_' . $red, $nombreRed, 'text', $cfg['contacto.' . $red] ?? '', ['maxlength' => 300, 'spellcheck' => 'false', 'placeholder' => $red === 'facebook' ? 'https://www.facebook.com/tu.pagina' : ($red === 'tiktok' ? '@tu.usuario o enlace' : '@tu_usuario o enlace')] + $deshabilitado) ?>
            <?php endforeach; ?>
        </div>
        <?php if ($puedeEditar): ?><div class="formulario-pie"><button type="submit" class="boton">Guardar contacto</button></div><?php endif; ?>
    </form>

<?php elseif ($seccion === 'legales'): ?>
    <?php
    $docActual = validar_enum($_GET['doc'] ?? null, array_keys(LEGAL_TIPOS)) ?? 'terminos';
    $puedePublicar = Auth::tienePermiso('legales.publicar');
    $vigenteLegal = legal_vigente($docActual);
    $historialLegal = legal_historial($docActual);
    $verVersion = get_entero('ver');
    $docVer = $verVersion > 0 ? legal_version($docActual, $verVersion) : null;
    $borrador = $_SESSION['_legal_borrador'][$docActual] ?? null;
    unset($_SESSION['_legal_borrador'][$docActual]);
    $tituloForm = (string) ($borrador['titulo'] ?? $vigenteLegal['titulo'] ?? legal_nombre($docActual));
    $contenidoForm = (string) ($borrador['contenido'] ?? $vigenteLegal['contenido'] ?? legal_plantilla($docActual));
    $siguiente = $vigenteLegal !== null ? (int) $vigenteLegal['version'] + 1 : 1;
    ?>
    <nav class="pestanas pestanas-chicas" aria-label="Documentos">
        <?php foreach (LEGAL_TIPOS as $clave => [$nombreDoc]): ?>
            <a href="<?= e(url('admin/configuracion.php?seccion=legales&doc=' . $clave)) ?>"<?= $docActual === $clave ? ' class="activo" aria-current="page"' : '' ?>><?= e($nombreDoc) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($docVer !== null): ?>
        <h3>Versión <?= (int) $docVer['version'] ?> · <?= e(date('d/m/Y H:i', strtotime((string) $docVer['fecha_creacion']))) ?>
            <?= (int) $docVer['id'] === (int) ($vigenteLegal['id'] ?? 0) ? '<span class="etiqueta etiqueta-activo">Vigente</span>' : '<span class="etiqueta etiqueta-pendiente">Histórica</span>' ?></h3>
        <?php if ($docVer['resumen_cambios'] !== ''): ?><p><strong>Cambios:</strong> <?= e($docVer['resumen_cambios']) ?></p><?php endif; ?>
        <div class="legal-contenido legal-vista"><h1><?= e($docVer['titulo']) ?></h1><?= legal_a_html((string) $docVer['contenido']) ?></div>
        <p><a class="boton boton-secundario" href="<?= e(url('admin/configuracion.php?seccion=legales&doc=' . $docActual)) ?>">Volver</a></p>
    <?php else: ?>
        <p>
            <?php if ($vigenteLegal !== null): ?>
                Vigente: <strong>versión <?= (int) $vigenteLegal['version'] ?></strong>, publicada el <?= e(date('d/m/Y H:i', strtotime((string) $vigenteLegal['fecha_creacion']))) ?>.
                <a href="<?= e(url(LEGAL_TIPOS[$docActual][1])) ?>" target="_blank" rel="noopener">Ver página pública</a>
            <?php else: ?>
                <span class="etiqueta etiqueta-pendiente">Sin publicar</span> El formulario tiene un borrador inicial: completa los apartados marcados con «<?= e(LEGAL_MARCADOR) ?> …]». <strong>Haz que lo revise un abogado antes de publicarlo.</strong>
            <?php endif; ?>
        </p>

        <?php if ($puedePublicar): ?>
        <form method="post" action="<?= e(url('auth/legales.php')) ?>" class="formulario" data-confirmar="¿Publicar la versión <?= $siguiente ?> de <?= e(legal_nombre($docActual)) ?>? Será la vigente de inmediato y la anterior pasará al historial.">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="publicar">
            <input type="hidden" name="tipo" value="<?= e($docActual) ?>">
            <?= campo('titulo', 'Título', 'text', $tituloForm, ['id' => 'legal_titulo', 'required' => true, 'maxlength' => 150]) ?>
            <div class="campo">
                <label for="legal_contenido">Contenido</label>
                <textarea id="legal_contenido" name="contenido" class="legal-editor" rows="24" required aria-describedby="legal_formato"><?= e($contenidoForm) ?></textarea>
                <small class="ayuda" id="legal_formato">Formato: <code># Título</code> · <code>## Subtítulo</code> · <code>- elemento de lista</code> · <code>1. lista numerada</code> · <code>**negritas**</code> · línea en blanco = párrafo nuevo · los enlaces <code>https://…</code> se activan solos. No se admite HTML.</small>
            </div>
            <?= campo('resumen_cambios', $siguiente > 1 ? 'Resumen de cambios (obligatorio)' : 'Resumen de cambios (opcional en la primera versión)', 'text', (string) ($borrador['resumen'] ?? ''), ['maxlength' => 500, 'placeholder' => 'Ej. Se agregó el apartado de pagos y reembolsos.'] + ($siguiente > 1 ? ['required' => true] : [])) ?>
            <div class="formulario-pie"><button type="submit" class="boton">Publicar versión <?= $siguiente ?></button></div>
        </form>
        <?php else: ?>
            <?= aviso('info', 'Solo el Super Administrador puede publicar versiones (permiso legales.publicar).') ?>
        <?php endif; ?>

        <h3>Historial</h3>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Versión</th><th>Publicada</th><th>Publicó</th><th>Cambios</th><th>Aceptaciones</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($historialLegal as $h): ?>
                    <tr>
                        <td><strong><?= (int) $h['version'] ?></strong><?= (int) $h['id'] === (int) ($vigenteLegal['id'] ?? 0) ? ' <span class="etiqueta etiqueta-activo">Vigente</span>' : '' ?></td>
                        <td class="sin-salto"><?= e(date('d/m/Y H:i', strtotime((string) $h['fecha_creacion']))) ?></td>
                        <td><?= e($h['publico'] ?? '—') ?></td>
                        <td><?= $h['resumen_cambios'] !== '' ? e($h['resumen_cambios']) : '<span class="texto-suave">—</span>' ?></td>
                        <td><?= (int) $h['aceptaciones'] ?></td>
                        <td><a class="boton boton-secundario boton-chico" href="<?= e(url('admin/configuracion.php?seccion=legales&doc=' . $docActual . '&ver=' . (int) $h['version'])) ?>">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$historialLegal): ?><tr><td colspan="6" class="texto-suave">Aún no hay versiones publicadas.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php elseif ($seccion === 'smtp'): ?>
    <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" class="formulario formulario-rejilla" novalidate autocomplete="off">
        <?= csrf_campo() ?>
        <input type="hidden" name="seccion" value="smtp">
        <?= campo('smtp_host', 'Servidor', 'text', $cfg['smtp.host'] ?? '', ['maxlength' => 253, 'placeholder' => 'smtp.hostinger.com'] + $deshabilitado) ?>
        <?= campo('smtp_puerto', 'Puerto', 'number', $cfg['smtp.puerto'] ?? '587', ['min' => 1, 'max' => 65535] + $deshabilitado) ?>
        <div class="campo"><label for="smtp_seguridad">Seguridad</label>
            <select id="smtp_seguridad" name="smtp_seguridad"<?= $puedeEditar ? '' : ' disabled' ?>>
                <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'ninguna' => 'Ninguna (no recomendado)'] as $v => $t): ?>
                    <option value="<?= e($v) ?>"<?= ($cfg['smtp.seguridad'] ?? 'tls') === $v ? ' selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?= campo('smtp_usuario', 'Usuario', 'text', $cfg['smtp.usuario'] ?? '', ['maxlength' => 190, 'autocomplete' => 'off'] + $deshabilitado) ?>
        <?= campo('smtp_contrasena', 'Contraseña', 'password', '', ['maxlength' => 255, 'autocomplete' => 'new-password',
            'placeholder' => ($cfg['smtp.contrasena'] ?? '') !== '' ? 'Guardada: ' . $cfg['smtp.contrasena'] . ' (escribe para reemplazar)' : 'Sin guardar'] + $deshabilitado) ?>
        <?= campo('smtp_remitente', 'Correo remitente', 'email', $cfg['smtp.remitente'] ?? '', ['maxlength' => 190] + $deshabilitado) ?>
        <?= campo('smtp_remitente_nombre', 'Nombre del remitente', 'text', $cfg['smtp.remitente_nombre'] ?? '', ['maxlength' => 80] + $deshabilitado) ?>
        <?php if (($cfg['smtp.contrasena'] ?? '') !== '' && $puedeEditar): ?>
            <label class="casilla"><input type="checkbox" name="smtp_borrar_contrasena" value="1"> Borrar la contraseña guardada</label>
        <?php endif; ?>
        <?php if ($puedeEditar): ?><div class="formulario-pie"><button type="submit" class="boton">Guardar</button></div><?php endif; ?>
    </form>
    <?php if ($puedeEditar): ?>
    <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" class="formulario-en-linea">
        <?= csrf_campo() ?>
        <input type="hidden" name="seccion" value="smtp_prueba">
        <button type="submit" class="boton boton-secundario"><?= icono('correo') ?> Enviarme un correo de prueba</button>
    </form>
    <?php endif; ?>

<?php elseif ($seccion === 'plantillas'): ?>
    <?php
    // Vistas: lista (por defecto) · nueva · editar · ver. ?plantilla=clave sin vista = editar (enlaces anteriores).
    $plantillaClave = get_texto('plantilla');
    $vista = validar_enum($_GET['vista'] ?? null, ['lista', 'nueva', 'editar', 'ver']) ?? ($plantillaClave !== '' ? 'editar' : 'lista');
    $actual = in_array($vista, ['editar', 'ver'], true) ? datos_plantilla($plantillaClave) : null;
    if ($vista === 'nueva' && !$puedeEditar) {
        $vista = 'lista';
    }
    if (in_array($vista, ['editar', 'ver'], true) && $actual === null) {
        echo aviso('error', 'La plantilla no existe.');
        $vista = 'lista';
    }
    $smtpListo = correo_smtp_configurado();
    $urlPlantillas = 'admin/configuracion.php?seccion=plantillas';
    $botonProbar = static function (array $p, bool $chico = true, string $volver = '') use ($puedeEditar, $smtpListo): string {
        if (!$puedeEditar) {
            return '';
        }
        $html = '<form method="post" action="' . e(url('auth/configuracion.php')) . '" class="formulario-en-linea">'
            . csrf_campo()
            . '<input type="hidden" name="seccion" value="plantilla">'
            . '<input type="hidden" name="accion" value="probar">'
            . '<input type="hidden" name="clave" value="' . e($p['clave']) . '">'
            . ($volver !== '' ? '<input type="hidden" name="volver" value="' . e($volver) . '">' : '')
            . '<button type="submit" class="boton boton-secundario' . ($chico ? ' boton-chico' : '') . '"'
            . ($smtpListo ? ' title="Enviarme este correo con datos de ejemplo"' : ' disabled title="Configura primero el SMTP"') . '>'
            . icono('correo') . ' Probar</button></form>';
        return $html;
    };
    ?>

    <?php if ($vista === 'lista'): ?>
        <?php $plantillas = datos_plantillas(); ?>
        <div class="filtros-acciones">
            <p class="texto-suave">Los correos que envía el portal. Las de <strong>sistema</strong> las usa el código: puedes cambiar su texto, pero no su clave, sus variables ni eliminarlas.<?= $smtpListo ? '' : ' Para probarlas, configura primero el SMTP.' ?></p>
            <?php if ($puedeEditar): ?>
                <a class="boton" href="<?= e(url($urlPlantillas . '&vista=nueva')) ?>"><?= icono('mas') ?> Nueva plantilla</a>
            <?php endif; ?>
        </div>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Clave</th><th>Nombre</th><th>Para qué se usa</th><th class="texto-derecha">Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($plantillas as $p): ?>
                    <tr>
                        <td><code><?= e($p['clave']) ?></code><?php if ((int) $p['sistema'] === 1): ?> <span class="etiqueta">Sistema</span><?php endif; ?></td>
                        <td><?= e($p['nombre']) ?></td>
                        <td class="texto-suave"><?= $p['descripcion'] !== '' ? e($p['descripcion']) : '—' ?></td>
                        <td>
                            <div class="acciones-fila">
                                <?php if ($puedeEditar): ?>
                                    <a class="boton boton-secundario boton-chico" href="<?= e(url($urlPlantillas . '&vista=editar&plantilla=' . rawurlencode((string) $p['clave']))) ?>"><?= icono('editar') ?> Editar</a>
                                <?php endif; ?>
                                <a class="boton boton-secundario boton-chico" href="<?= e(url($urlPlantillas . '&vista=ver&plantilla=' . rawurlencode((string) $p['clave']))) ?>"><?= icono('ojo') ?> Visualizar</a>
                                <?= $botonProbar($p) ?>
                                <?php if ($puedeEditar && (int) $p['sistema'] === 0): ?>
                                    <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" class="formulario-en-linea" data-confirmar="¿Eliminar la plantilla «<?= e($p['nombre']) ?>»? Si algún proceso la usa, dejará de enviarse.">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="seccion" value="plantilla">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="clave" value="<?= e($p['clave']) ?>">
                                        <button type="submit" class="boton boton-peligro boton-chico">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$plantillas): ?>
                    <tr><td colspan="4" class="texto-suave">No hay plantillas.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($vista === 'ver'): ?>
        <?php $ejemplo = correo_datos_ejemplo($actual); ?>
        <p><a href="<?= e(url($urlPlantillas)) ?>">← Plantillas de correo</a></p>
        <h3><?= e($actual['nombre']) ?> <code><?= e($actual['clave']) ?></code></h3>
        <?php if ($actual['descripcion'] !== ''): ?><p class="texto-suave"><?= e($actual['descripcion']) ?></p><?php endif; ?>
        <p class="texto-suave">Vista con datos de ejemplo:
            <?php foreach ($ejemplo as $var => $valor): ?>
                <code><?= e('{{' . $var . '}}') ?></code> = <?= e($valor) ?><?= $var === array_key_last($ejemplo) ? '' : ' · ' ?>
            <?php endforeach; ?>
        </p>
        <div class="vista-previa-correo">
            <p class="vista-previa-asunto"><span class="rotulo">Asunto</span> <?= e(correo_renderizar((string) $actual['asunto'], $ejemplo, false)) ?></p>
            <!-- El correo exacto que se envía (maqueta del portal + estilos en línea), con CSP propia y sin scripts. -->
            <iframe class="vista-previa-marco" src="<?= e(url('admin/correo_vista.php?plantilla=' . rawurlencode((string) $actual['clave']))) ?>" title="Vista previa del correo «<?= e($actual['nombre']) ?>»" sandbox="allow-same-origin" loading="lazy" data-autoalto></iframe>
        </div>
        <div class="acciones acciones-separadas">
            <?php if ($puedeEditar): ?>
                <a class="boton" href="<?= e(url($urlPlantillas . '&vista=editar&plantilla=' . rawurlencode((string) $actual['clave']))) ?>"><?= icono('editar') ?> Editar</a>
            <?php endif; ?>
            <?= $botonProbar($actual, false, $urlPlantillas . '&vista=ver&plantilla=' . rawurlencode((string) $actual['clave'])) ?>
        </div>

    <?php else: /* nueva | editar */ ?>
        <?php
        $nueva = $vista === 'nueva';
        $esSistema = !$nueva && (int) $actual['sistema'] === 1;
        // Si el guardado falló, el endpoint deja lo escrito en sesión para no perderlo.
        $viejo = $_SESSION['_plantilla_borrador'] ?? null;
        unset($_SESSION['_plantilla_borrador']);
        $valor = static fn (string $campo, string $defecto = ''): string => (string) ($viejo[$campo] ?? ($nueva ? $defecto : ($actual[$campo] ?? $defecto)));
        $soloLectura = $puedeEditar ? [] : ['disabled' => true];
        ?>
        <p><a href="<?= e(url($urlPlantillas)) ?>">← Plantillas de correo</a></p>
        <h3><?= $nueva ? 'Nueva plantilla' : 'Editar «' . e($actual['nombre']) . '»' ?></h3>
        <form method="post" action="<?= e(url('auth/configuracion.php')) ?>" class="formulario" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="seccion" value="plantilla">
            <input type="hidden" name="accion" value="<?= $nueva ? 'crear' : 'editar' ?>">
            <div class="formulario-rejilla">
                <?php if ($nueva): ?>
                    <?= campo('clave', 'Clave', 'text', $valor('clave'), ['required' => true, 'maxlength' => 60, 'pattern' => '[a-z][a-z0-9_]{2,59}', 'data-ayuda' => 'Con ella el código busca la plantilla. Minúsculas, números y guion bajo (ej. bienvenida_club). No se puede cambiar después.']) ?>
                <?php else: ?>
                    <input type="hidden" name="clave" value="<?= e($actual['clave']) ?>">
                    <div class="campo"><label for="clave_fija">Clave</label><input id="clave_fija" type="text" value="<?= e($actual['clave']) ?>" disabled aria-describedby="clave_fija_ayuda"><small class="ayuda" id="clave_fija_ayuda">La clave no se cambia: el código la usa para encontrar la plantilla.</small></div>
                <?php endif; ?>
                <?= campo('nombre', 'Nombre', 'text', $valor('nombre'), ['required' => true, 'maxlength' => 120] + $soloLectura) ?>
            </div>
            <?= campo('descripcion', 'Para qué se usa', 'text', $valor('descripcion'), ['maxlength' => 255, 'data-ayuda' => 'Cuándo se envía y a quién. Solo informativo.'] + $soloLectura) ?>
            <?php if ($esSistema): ?>
                <p class="texto-suave">Variables disponibles (las define el código):
                    <?php foreach (correo_variables_lista((string) $actual['variables']) as $variable): ?>
                        <code><?= e('{{' . $variable . '}}') ?></code>
                    <?php endforeach; ?>
                </p>
            <?php else: ?>
                <?= campo('variables', 'Variables', 'text', $valor('variables', 'nombre, enlace'), ['maxlength' => 255, 'data-ayuda' => 'Separadas por coma; en el texto se escriben como {{nombre}}. {{portal}} siempre está disponible. Quien envíe la plantilla debe proporcionar sus valores.'] + $soloLectura) ?>
            <?php endif; ?>
            <?= campo('asunto', 'Asunto', 'text', $valor('asunto'), ['required' => true, 'maxlength' => 200] + $soloLectura) ?>
            <div class="campo">
                <label for="cuerpo_html">Cuerpo (HTML con lista blanca de etiquetas)</label>
                <textarea id="cuerpo_html" name="cuerpo_html" rows="12" maxlength="<?= CORREO_MAX_CUERPO ?>" aria-describedby="cuerpo_html_ayuda"<?= $puedeEditar ? '' : ' disabled' ?>><?= e($valor('cuerpo_html', '<p>Hola {{nombre}}:</p>' . "\n" . '<p></p>' . "\n" . '<p><a href="{{enlace}}">Abrir {{portal}}</a></p>')) ?></textarea>
                <small class="ayuda" id="cuerpo_html_ayuda">Se permiten etiquetas básicas (p, a, strong, em, ul, ol, li, h1–h4, table…); scripts, estilos y eventos se eliminan al guardar. Un enlace se escribe <code>&lt;a href="{{enlace}}"&gt;texto&lt;/a&gt;</code>.</small>
            </div>
            <?php if ($puedeEditar): ?>
                <div class="acciones">
                    <button type="submit" class="boton"><?= $nueva ? 'Crear plantilla' : 'Guardar plantilla' ?></button>
                    <a class="boton boton-secundario" href="<?= e(url($urlPlantillas)) ?>">Cancelar</a>
                </div>
            <?php endif; ?>
        </form>
        <?php if (!$nueva): ?>
            <h3>Vista previa de lo guardado (datos de ejemplo)</h3>
            <?php $ejemplo = correo_datos_ejemplo($actual); ?>
            <div class="vista-previa-correo">
                <p class="vista-previa-asunto"><span class="rotulo">Asunto</span> <?= e(correo_renderizar((string) $actual['asunto'], $ejemplo, false)) ?></p>
                <!-- El correo exacto que se envía (maqueta del portal + estilos en línea), con CSP propia y sin scripts. -->
                <iframe class="vista-previa-marco" src="<?= e(url('admin/correo_vista.php?plantilla=' . rawurlencode((string) $actual['clave']))) ?>" title="Vista previa del correo «<?= e($actual['nombre']) ?>»" sandbox="allow-same-origin" loading="lazy" data-autoalto></iframe>
            </div>
            <div class="acciones acciones-separadas"><?= $botonProbar($actual, false, $urlPlantillas . '&vista=editar&plantilla=' . rawurlencode((string) $actual['clave'])) ?></div>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($seccion === 'pagos'): ?>
    <?php
    $puedePagos = Auth::tienePermiso('pagos.configurar');
    $sinPermisoPagos = $puedePagos ? [] : ['disabled' => true];
    $pasarelaActual = validar_enum($_GET['pasarela'] ?? null, array_keys(PAGOS_PASARELAS)) ?? 'stripe';
    $predeterminada = pagos_predeterminada();
    $disponibles = pagos_disponibles();
    ?>
    <?php if (!$puedePagos): ?><?= aviso('info', 'Solo el Super Administrador puede cambiar las pasarelas de pago (permiso pagos.configurar).') ?><?php endif; ?>
    <p class="texto-suave">Los cobros se harán con los formularios de cada pasarela: el portal nunca recibe ni guarda datos de tarjeta. Las llaves secretas se guardan cifradas y no se vuelven a mostrar.</p>

    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Pasarela</th><th>Estado</th><th>Modo</th><th>Última verificación</th></tr></thead>
            <tbody>
            <?php foreach (PAGOS_PASARELAS as $clave => $def): ?>
                <?php $est = pagos_estado($clave); ?>
                <tr>
                    <td><a href="<?= e(url('admin/configuracion.php?seccion=pagos&pasarela=' . $clave)) ?>"><strong><?= e($def['nombre']) ?></strong></a>
                        <?php if ($predeterminada === $clave): ?> <span class="etiqueta etiqueta-activo">Predeterminada</span><?php endif; ?></td>
                    <td><?php if ($est['activa'] && $est['completa']): ?><span class="etiqueta etiqueta-activo">Activa</span>
                        <?php elseif ($est['completa']): ?><span class="etiqueta etiqueta-pendiente">Configurada, inactiva</span>
                        <?php else: ?><span class="etiqueta etiqueta-suspendido">Sin configurar</span><?php endif; ?></td>
                    <td><?= $est['modo'] === 'produccion' ? '<strong>Producción</strong>' : 'Pruebas' ?></td>
                    <td><?= $est['verificada_en'] !== '' ? e(date('d/m/Y H:i', strtotime($est['verificada_en']))) . ($est['cuenta'] !== '' ? ' · ' . e($est['cuenta']) : '') : '<span class="texto-suave">—</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($puedePagos): ?>
    <form method="post" action="<?= e(url('auth/pagos.php')) ?>" class="formulario-en-linea">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="predeterminada">
        <div class="campo"><label for="pago_predeterminada">Pasarela predeterminada para cobrar</label>
            <select id="pago_predeterminada" name="pasarela">
                <option value="">Ninguna</option>
                <?php foreach ($disponibles as $clave): ?>
                    <option value="<?= e($clave) ?>"<?= $predeterminada === $clave ? ' selected' : '' ?>><?= e(PAGOS_PASARELAS[$clave]['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="boton boton-secundario"<?= $disponibles ? '' : ' disabled' ?>>Guardar</button>
    </form>
    <?php endif; ?>

    <nav class="pestanas pestanas-chicas" aria-label="Pasarelas">
        <?php foreach (PAGOS_PASARELAS as $clave => $def): ?>
            <a href="<?= e(url('admin/configuracion.php?seccion=pagos&pasarela=' . $clave)) ?>"<?= $pasarelaActual === $clave ? ' class="activo" aria-current="page"' : '' ?>><?= e($def['nombre']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
    $def = PAGOS_PASARELAS[$pasarelaActual];
    $est = pagos_estado($pasarelaActual);
    ?>
    <h3><?= e($def['nombre']) ?></h3>
    <p class="texto-suave"><?= e($def['descripcion']) ?> Obtén las llaves en <a href="<?= e($def['panel']) ?>" target="_blank" rel="noopener noreferrer">el panel de <?= e($def['nombre']) ?></a>.</p>
    <?php if ($est['activa'] && $est['modo'] === 'produccion'): ?><?= aviso('aviso', 'Modo producción: los cobros con esta pasarela serán reales.') ?><?php endif; ?>
    <form method="post" action="<?= e(url('auth/pagos.php')) ?>" class="formulario formulario-rejilla" novalidate autocomplete="off">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="pasarela" value="<?= e($pasarelaActual) ?>">
        <div class="campo"><label for="pago_modo">Modo</label>
            <select id="pago_modo" name="modo"<?= $puedePagos ? '' : ' disabled' ?>>
                <?php foreach (PAGOS_MODOS as $v => $t): ?>
                    <option value="<?= e($v) ?>"<?= $est['modo'] === $v ? ' selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php foreach ($def['campos'] as $campo => $c): ?>
            <?php if (!empty($c['multilinea'])): ?>
                <div class="campo">
                    <label for="pago_<?= e($campo) ?>"><?= e($c['etiqueta']) ?><?= !empty($c['opcional']) ? ' (opcional)' : '' ?></label>
                    <textarea id="pago_<?= e($campo) ?>" name="<?= e($campo) ?>" rows="5" maxlength="4000" spellcheck="false" placeholder="<?= e($c['ejemplo']) ?>"<?= $puedePagos ? '' : ' disabled' ?>><?= e($est['publicos'][$campo] ?? '') ?></textarea>
                </div>
            <?php elseif (empty($c['secreto'])): ?>
                <?= campo($campo, $c['etiqueta'], 'text', $est['publicos'][$campo] ?? '', ['id' => 'pago_' . $campo, 'maxlength' => 300, 'placeholder' => $c['ejemplo'], 'spellcheck' => 'false'] + $sinPermisoPagos) ?>
            <?php else: ?>
                <?php $guardado = $est['secretos'][$campo] ?? ''; ?>
                <?= campo($campo, $c['etiqueta'] . (!empty($c['opcional']) ? ' (opcional)' : ''), 'password', '', ['id' => 'pago_' . $campo, 'maxlength' => 300, 'autocomplete' => 'new-password',
                    'placeholder' => $guardado !== '' ? 'Guardada: ' . $guardado . ' (escribe para reemplazar)' : $c['ejemplo']] + $sinPermisoPagos) ?>
                <?php if ($guardado !== '' && $puedePagos): ?>
                    <label class="casilla"><input type="checkbox" name="borrar[]" value="<?= e($campo) ?>"> Borrar «<?= e($c['etiqueta']) ?>» guardada</label>
                <?php endif; ?>
            <?php endif; ?>
        <?php endforeach; ?>
        <label class="casilla"><input type="checkbox" name="activa" value="1"<?= $est['activa'] ? ' checked' : '' ?><?= $puedePagos ? '' : ' disabled' ?>> Activar <?= e($def['nombre']) ?> como forma de pago</label>
        <?php if ($puedePagos): ?><div class="formulario-pie"><button type="submit" class="boton">Guardar <?= e($def['nombre']) ?></button></div><?php endif; ?>
    </form>
    <?php if ($puedePagos): ?>
    <form method="post" action="<?= e(url('auth/pagos.php')) ?>" class="formulario-en-linea">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="probar">
        <input type="hidden" name="pasarela" value="<?= e($pasarelaActual) ?>">
        <button type="submit" class="boton boton-secundario"<?= ($est['secretos']['llave_secreta'] ?? '') === '' ? ' disabled' : '' ?>><?= icono('llave') ?> Probar conexión</button>
        <small class="texto-suave">Consulta la API de <?= e($def['nombre']) ?> con la llave guardada; no genera cargos.</small>
    </form>
    <?php endif; ?>

    <?php
    $urlWebhook = webhook_url($pasarelaActual);
    $campoFirma = $pasarelaActual === 'conekta' ? 'webhook_llave_publica' : 'webhook_secreto';
    $firmaConfigurada = ($pasarelaActual === 'conekta' ? ($est['publicos'][$campoFirma] ?? '') : ($est['secretos'][$campoFirma] ?? '')) !== '';
    ?>
    <h3>Webhook de <?= e($def['nombre']) ?></h3>
    <dl class="ficha">
        <dt>URL a registrar</dt>
        <dd><code class="repositorio-enlace"><?= e($urlWebhook) ?></code>
            <button type="button" class="boton boton-secundario boton-chico" data-copiar="<?= e($urlWebhook) ?>">Copiar</button></dd>
        <dt>Dónde</dt><dd><?= e($def['panel_webhooks']) ?></dd>
        <dt>Eventos</dt><dd><?php foreach ($def['eventos'] as $ev): ?><code><?= e($ev) ?></code> <?php endforeach; ?></dd>
        <dt>Verificación</dt>
        <dd><?php if ($firmaConfigurada): ?><span class="etiqueta etiqueta-activo">Firma verificada</span>
            <?php else: ?><span class="etiqueta etiqueta-pendiente">Sin <?= $pasarelaActual === 'conekta' ? 'llave pública' : 'secreto' ?></span>
                <span class="texto-suave">Se aceptan avisos solo si la API de <?= e($def['nombre']) ?> los confirma. Captura <?= $pasarelaActual === 'conekta' ? 'la llave pública de webhooks' : 'el secreto' ?> arriba para validar también la firma.</span><?php endif; ?></dd>
    </dl>
    <?php if (!str_starts_with($urlWebhook, 'https://')): ?>
        <?= aviso('aviso', 'Esta URL no es pública con HTTPS: la pasarela no podrá enviar avisos aquí. En local usa Stripe CLI o un túnel (cloudflared, ngrok); en producción será https://puntobiker.com/webhooks/' . $pasarelaActual . '.php') ?>
    <?php endif; ?>

    <?php $avisos = webhook_listar($pasarelaActual, 20); ?>
    <h3>Últimos avisos recibidos</h3>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Evento</th><th>Referencia</th><th>Estado (API)</th><th>Monto</th><th>Resultado</th></tr></thead>
            <tbody>
            <?php foreach ($avisos as $a): ?>
                <tr>
                    <td class="sin-salto"><?= e(date('d/m/Y H:i', strtotime((string) $a['fecha_recepcion']))) ?></td>
                    <td><code><?= e($a['tipo']) ?></code><?= $a['modo'] === 'prueba' ? ' <small class="texto-suave">(pruebas)</small>' : '' ?>
                        <?= $a['firma'] === 'no_configurada' ? '<br><small class="texto-suave">sin firma, confirmado por API</small>' : '' ?></td>
                    <td><?= e($a['referencia'] ?? '—') ?><?= $a['referencia_externa'] !== null ? '<br><small class="texto-suave">' . e($a['referencia_externa']) . '</small>' : '' ?></td>
                    <td><?= e($a['estado'] ?? '—') ?></td>
                    <td class="sin-salto"><?= $a['monto'] !== null ? '$' . e(number_format((float) $a['monto'], 2)) . ' ' . e($a['moneda'] ?? '') : '—' ?></td>
                    <td><span class="etiqueta <?= match ($a['resultado']) { 'procesado', 'registrado' => 'etiqueta-activo', 'ignorado' => 'etiqueta-pendiente', default => 'etiqueta-suspendido' } ?>"><?= e($a['resultado']) ?></span>
                        <?php if ($a['detalle'] !== ''): ?><br><small class="texto-suave"><?= e($a['detalle']) ?></small><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$avisos): ?><tr><td colspan="6" class="texto-suave">Aún no llega ningún aviso de <?= e($def['nombre']) ?>.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</section>
<?php
pagina_fin();
