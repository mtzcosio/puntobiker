<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Expediente de un integrante: app/expediente.php?id=N (id del integrante).
 * Lo consulta e imprime quien tiene club.expedientes.ver; con &editar=1 lo edita
 * quien además tiene club.integrantes.gestionar. Siempre del club de la sesión.
 * Cada consulta queda en la auditoría (son datos personales).
 */

$usuario = Auth::requirePermiso('club.expedientes.ver');
$club = motoclub_de_usuario((int) $usuario['id']);
$motivo = expediente_puede_ver($club);
if ($motivo !== null) {
    pagina_inicio('Expediente', ['zona' => 'app', 'actual' => 'integrantes']);
    echo aviso('aviso', $motivo);
    pagina_fin();
    exit;
}
$clubId = (int) $club['id'];
$integrante = integrante_obtener(get_entero('id'), $clubId);
if ($integrante === null) {
    pagina_error(404, 'El integrante no existe en tu club.');
}
$id = (int) $integrante['id'];
$puedeEditar = expediente_puede_editar($club) === null;

// Si el último envío falló, se muestran los valores capturados (en edición).
$viejo = is_array($_SESSION['_expediente_viejo'] ?? null) && (int) ($_SESSION['_expediente_viejo']['_id'] ?? 0) === $id ? $_SESSION['_expediente_viejo'] : null;
unset($_SESSION['_expediente_viejo']);
$editar = $puedeEditar && (get_texto('editar') === '1' || $viejo !== null);

$exp = expediente_obtener($id);
$historial = expediente_historial($id, $clubId);
$documentos = expediente_documentos($id, $clubId);
$motos = moto_listar($id);
$avisos = array_merge(expediente_avisos($exp, $documentos), moto_avisos($motos));
$emergencia = emergencia_obtener($id);
$sinCuenta = $integrante['usuario_id'] === null;
$v = static fn (string $campo): string => $viejo !== null ? (string) ($viejo[$campo] ?? '') : (string) ($exp[$campo] ?? '');
$activo = $integrante['estatus'] === 'activo';
$nombreCorto = $integrante['apodo'] !== '' ? $integrante['apodo'] : $integrante['nombre'];
$accion = e(url('auth/expediente.php'));
$dato = static fn (string $valor): string => $valor !== '' ? e($valor) : '<span class="texto-suave">Sin capturar</span>';

auditoria_registrar('expediente_consultado', 'integrantes', $id, null, ['modo' => $editar ? 'edicion' : 'consulta']);

pagina_inicio('Expediente: ' . $integrante['nombre'], ['zona' => 'app', 'actual' => 'integrantes']);
?>
<p class="no-imprimir"><a href="<?= e(url('app/integrantes.php')) ?>">← Volver a integrantes</a></p>

<header class="panel expediente-cabecera">
    <div class="panel-barra">
        <span class="insignia">Expediente confidencial</span>
        <span class="panel-migas"><?= e($club['nombre']) ?></span>
    </div>
    <div class="panel-cuerpo expediente-cabecera-cuerpo">
        <span class="expediente-inicial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nombreCorto, 0, 1))) ?></span>
        <div class="expediente-identidad">
            <h2 class="club-nombre"><?= e($integrante['nombre']) ?></h2>
            <p class="expediente-sub">
                <?php if ($integrante['apodo'] !== ''): ?><span>«<?= e($integrante['apodo']) ?>»</span><?php endif; ?>
                <span><?= $integrante['cargo'] !== '' ? e($integrante['cargo']) : 'Sin cargo' ?></span>
                <span class="etiqueta etiqueta-primario"><?= e(EXPEDIENTE_ETAPAS[$exp['etapa']] ?? $exp['etapa']) ?></span>
                <span class="etiqueta etiqueta-<?= $activo ? 'activo' : 'suspendido' ?>"><?= $activo ? 'Activo' : 'Dado de baja' ?></span>
            </p>
            <p class="texto-suave expediente-cuenta">
                <?= $integrante['usuario_id'] !== null ? 'Cuenta en el portal: ' . e((string) $integrante['email']) : 'Sin cuenta en el portal' ?>
                <?= $exp['existe'] ? ' · Expediente actualizado el ' . e(expediente_fecha($exp['fecha_modificacion'])) : '' ?>
            </p>
        </div>
        <div class="acciones no-imprimir">
            <?php if (!$editar): ?>
                <button type="button" class="boton boton-secundario" data-imprimir><?= icono('documento') ?> Imprimir</button>
                <?php if ($puedeEditar): ?>
                    <a class="boton" href="<?= e(url('app/expediente.php?id=' . $id . '&editar=1')) ?>"><?= icono('editar') ?> Editar expediente</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($puedeEditar): ?>
                <a class="boton boton-secundario" href="<?= e(url('app/integrantes.php?id=' . $id)) ?>">Nombre, cargo y cuenta</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if ($exp['error_cifrado']): ?>
    <?= aviso('error', 'Algunos datos cifrados no se pudieron leer: la clave de cifrado del portal (APP_CLAVE) cambió. Vuelve a capturarlos.') ?>
<?php endif; ?>
<?php foreach ($avisos as [$tipoAviso, $textoAviso]): ?>
    <?= aviso($tipoAviso, $textoAviso) ?>
<?php endforeach; ?>

<?php if ($editar): ?>
    <form method="post" action="<?= $accion ?>" class="formulario" novalidate data-avisar-cambios>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $id ?>">

        <section class="bloque" aria-labelledby="t-personales">
            <h2 id="t-personales">Datos personales</h2>
            <p class="texto-suave">Teléfono, domicilio, CURP, número de licencia y notas se guardan cifrados. Solo los ven quienes pueden consultar expedientes de tu club.</p>
            <div class="formulario-rejilla expediente-rejilla">
                <?= campo('fecha_nacimiento', 'Fecha de nacimiento', 'date', $v('fecha_nacimiento'), ['max' => date('Y-m-d', strtotime('-12 years'))]) ?>
                <?= campo('ciudad', 'Ciudad o municipio donde vive', 'text', $v('ciudad'), ['maxlength' => 80]) ?>
                <?= campo('telefono', 'Teléfono', 'tel', $v('telefono'), ['maxlength' => 30, 'autocomplete' => 'off']) ?>
                <?= campo('curp', 'CURP', 'text', $v('curp'), ['maxlength' => 18, 'autocomplete' => 'off', 'spellcheck' => 'false', 'data-ayuda' => '18 caracteres; opcional.']) ?>
                <div class="campo campo-completo"><label for="campo_domicilio">Domicilio</label>
                    <textarea id="campo_domicilio" name="domicilio" rows="2" maxlength="300" autocomplete="off"><?= e($v('domicilio')) ?></textarea></div>
                <?= campo('licencia', 'Número de licencia de conducir', 'text', $v('licencia'), ['maxlength' => 30, 'autocomplete' => 'off', 'spellcheck' => 'false']) ?>
                <?= campo('licencia_vence', 'La licencia vence el', 'date', $v('licencia_vence'), ['data-ayuda' => 'Se avisa ' . EXPEDIENTE_AVISO_DIAS . ' días antes.']) ?>
            </div>
        </section>

        <section class="bloque" aria-labelledby="t-trayectoria">
            <h2 id="t-trayectoria">Trayectoria en el club</h2>
            <div class="formulario-rejilla expediente-rejilla">
                <div class="campo"><label for="campo_etapa">Etapa</label>
                    <select id="campo_etapa" name="etapa">
                        <?php foreach (EXPEDIENTE_ETAPAS as $clave => $etiqueta): ?>
                            <option value="<?= e($clave) ?>"<?= $v('etapa') === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <?= campo('fecha_ingreso', 'Fecha de ingreso al club', 'date', $v('fecha_ingreso'), ['max' => date('Y-m-d'), 'data-ayuda' => 'Puede ser anterior a su alta en el portal.']) ?>
                <?= campo('fecha_parche', 'Fecha en que recibió el parche', 'date', $v('fecha_parche'), ['max' => date('Y-m-d')]) ?>
            </div>
            <p class="ayuda">Si cambias la etapa, queda registrado en el historial.</p>
        </section>

        <section class="bloque" aria-labelledby="t-notas">
            <h2 id="t-notas">Notas internas</h2>
            <div class="formulario-rejilla">
                <div class="campo campo-completo"><label for="campo_notas">Notas (solo para quienes consultan expedientes)</label>
                    <textarea id="campo_notas" name="notas" rows="4" maxlength="2000"><?= e($v('notas')) ?></textarea></div>
            </div>
        </section>

        <div class="ficha-editor-guardar">
            <button type="submit" class="boton">Guardar expediente <?= icono('flecha') ?></button>
            <a class="boton boton-secundario" href="<?= e(url('app/expediente.php?id=' . $id)) ?>">Cancelar</a>
        </div>
    </form>
<?php else: ?>
    <div class="expediente-columnas">
        <section class="bloque" aria-labelledby="t-personales">
            <h2 id="t-personales">Datos personales</h2>
            <dl class="ficha">
                <div><dt>Nacimiento</dt><dd><?= $exp['fecha_nacimiento'] !== '' ? e(expediente_fecha($exp['fecha_nacimiento'])) . ' <span class="texto-suave">(' . (int) expediente_anios($exp['fecha_nacimiento']) . ' años)</span>' : $dato('') ?></dd></div>
                <div><dt>Ciudad</dt><dd><?= $dato($exp['ciudad']) ?></dd></div>
                <div><dt>Teléfono</dt><dd><?= $exp['telefono'] !== '' ? '<a href="' . e(contacto_enlace_telefono($exp['telefono'])) . '">' . e($exp['telefono']) . '</a>' : $dato('') ?></dd></div>
                <div><dt>CURP</dt><dd class="texto-mono"><?= $dato($exp['curp']) ?></dd></div>
                <div class="expediente-ancho"><dt>Domicilio</dt><dd><?= $exp['domicilio'] !== '' ? nl2br(e($exp['domicilio']), false) : $dato('') ?></dd></div>
                <div><dt>Licencia de conducir</dt><dd class="texto-mono"><?= $dato($exp['licencia']) ?></dd></div>
                <div><dt>Vigencia de la licencia</dt><dd><?= $exp['licencia_vence'] !== '' ? e(expediente_fecha($exp['licencia_vence'])) : $dato('') ?></dd></div>
            </dl>
        </section>

        <section class="bloque" aria-labelledby="t-trayectoria">
            <h2 id="t-trayectoria">Trayectoria en el club</h2>
            <dl class="ficha">
                <div><dt>Etapa</dt><dd><?= e(EXPEDIENTE_ETAPAS[$exp['etapa']] ?? $exp['etapa']) ?></dd></div>
                <div><dt>Ingreso al club</dt><dd><?= $exp['fecha_ingreso'] !== '' ? e(expediente_fecha($exp['fecha_ingreso'])) . ' <span class="texto-suave">(' . e(expediente_antiguedad($exp['fecha_ingreso'])) . ')</span>' : $dato('') ?></dd></div>
                <div><dt>Parche completo</dt><dd><?= $exp['fecha_parche'] !== '' ? e(expediente_fecha($exp['fecha_parche'])) : $dato('') ?></dd></div>
                <div><dt>Alta en el portal</dt><dd><?= e(expediente_fecha((string) $integrante['fecha_creacion'])) ?></dd></div>
            </dl>
            <?php if ($exp['notas'] !== ''): ?>
                <h3 class="rotulo expediente-rotulo">Notas internas</h3>
                <p class="expediente-notas"><?= nl2br(e($exp['notas']), false) ?></p>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<section class="bloque" aria-labelledby="t-emergencia">
    <div class="bloque-cabecera"><h2 id="t-emergencia">Ficha médica y de emergencia</h2>
        <span class="etiqueta etiqueta-<?= $emergencia['qr_activo'] ? 'activo' : 'pendiente' ?>"><?= $emergencia['qr_activo'] ? 'QR activo' : 'QR sin activar' ?></span></div>
    <?php if ($emergencia['existe'] && emergencia_tiene_datos($emergencia)): ?>
        <dl class="ficha">
            <div><dt>Tipo de sangre</dt><dd><?= $dato($emergencia['sangre']) ?></dd></div>
            <div><dt>Donador de órganos</dt><dd><?= e(EMERGENCIA_DONADOR[$emergencia['donador']] ?? 'No indicado') ?></dd></div>
            <?php foreach (['alergias', 'padecimientos', 'medicamentos', 'indicaciones', 'seguro'] as $campo): ?>
                <?php if ($emergencia[$campo] !== ''): ?>
                    <div class="expediente-ancho"><dt><?= e(emergencia_etiqueta($campo)) ?></dt><dd><?= nl2br(e($emergencia[$campo]), false) ?></dd></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($emergencia['contactos'] as $i => $c): ?>
                <div><dt>Contacto de emergencia <?= $i + 1 ?></dt>
                    <dd><?= e((string) $c['nombre']) ?><?= ($c['parentesco'] ?? '') !== '' ? ' <span class="texto-suave">(' . e((string) $c['parentesco']) . ')</span>' : '' ?><br>
                        <a href="<?= e(contacto_enlace_telefono((string) $c['telefono'])) ?>"><?= e((string) $c['telefono']) ?></a></dd></div>
            <?php endforeach; ?>
        </dl>
    <?php else: ?>
        <p class="texto-suave">Sin ficha de emergencia capturada.</p>
    <?php endif; ?>
    <p class="ayuda no-imprimir">
        <?php if ($sinCuenta && $puedeEditar && $activo): ?>
            <a class="boton boton-secundario boton-chico" href="<?= e(url('app/mi_expediente.php?id=' . $id)) ?>"><?= icono('corazon') ?> Capturar ficha y QR</a>
            Como no tiene cuenta en el portal, la mesa del club captura su ficha y activa su QR con su autorización.
        <?php elseif (!$sinCuenta): ?>
            La captura el propio integrante desde «Mi expediente» en su cuenta, y decide si activa su QR.
        <?php endif; ?>
    </p>
</section>

<section class="bloque" aria-labelledby="t-motos">
    <div class="bloque-cabecera"><h2 id="t-motos">Motocicletas</h2><span class="etiqueta"><?= count($motos) ?></span></div>
    <?php if ($motos): ?>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Moto</th><th>Placa</th><th>Número de serie</th><th>Seguro</th><th>Tarjeta de circulación</th></tr></thead>
                <tbody>
                    <?php foreach ($motos as $m): ?>
                        <tr>
                            <td><strong><?= e(moto_nombre($m)) ?></strong><?= (int) $m['principal'] === 1 ? ' <span class="etiqueta etiqueta-primario">Principal</span>' : '' ?>
                                <br><small class="texto-suave"><?= e(implode(' · ', array_filter([MOTO_TIPOS[$m['tipo']] ?? '', $m['cilindrada'] ? $m['cilindrada'] . ' cc' : '', $m['color'], $m['apodo'] !== '' ? '«' . $m['apodo'] . '»' : '']))) ?></small></td>
                            <td class="texto-mono"><?= $m['placa'] !== '' ? e($m['placa']) . ($m['placa_estado'] !== '' ? '<br><small class="texto-suave">' . e($m['placa_estado']) . '</small>' : '') : '—' ?></td>
                            <td class="texto-mono"><?= $m['serie'] !== '' ? e($m['serie']) : '—' ?></td>
                            <td><?= $m['seguro_aseguradora'] !== '' ? e($m['seguro_aseguradora']) . '<br>' : '' ?><?= moto_vigencia_html($m['seguro_vence']) ?></td>
                            <td><?= moto_vigencia_html($m['tarjeta_vence']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="texto-suave">Sin motos registradas.</p>
    <?php endif; ?>
    <p class="ayuda no-imprimir">
        <?php if ($sinCuenta && $puedeEditar && $activo): ?>
            <a class="boton boton-secundario boton-chico" href="<?= e(url('app/mis_motos.php?id=' . $id)) ?>"><?= icono('moto') ?> Registrar sus motos</a>
        <?php elseif (!$sinCuenta): ?>
            Las registra el propio integrante desde «Mis motos» en su cuenta.
        <?php endif; ?>
    </p>
</section>

<section class="bloque" aria-labelledby="t-historial">
    <div class="bloque-cabecera"><h2 id="t-historial">Historial</h2><span class="etiqueta"><?= count($historial) ?> sucesos</span></div>
    <?php if ($historial): ?>
        <ol class="expediente-historial">
            <?php foreach ($historial as $h): ?>
                <li class="tipo-<?= e($h['tipo']) ?>">
                    <time datetime="<?= e($h['fecha']) ?>"><?= e(expediente_fecha($h['fecha'])) ?></time>
                    <div>
                        <span class="etiqueta"><?= e(EXPEDIENTE_HISTORIAL_TIPOS[$h['tipo']] ?? $h['tipo']) ?></span>
                        <span><?= e($h['detalle']) ?></span>
                        <small class="texto-suave"><?= $h['usuario_nombre'] !== null ? 'Registró ' . e($h['usuario_nombre']) : 'Registro del sistema' ?></small>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php else: ?>
        <p class="texto-suave">Sin sucesos registrados.</p>
    <?php endif; ?>
    <?php if ($puedeEditar): ?>
        <details class="ficha-editor-agregar no-imprimir">
            <summary class="boton boton-secundario boton-chico"><?= icono('mas') ?> Agregar reconocimiento, sanción o nota</summary>
            <form method="post" action="<?= $accion ?>" class="formulario formulario-rejilla expediente-rejilla">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="historial_agregar">
                <input type="hidden" name="id" value="<?= $id ?>">
                <div class="campo"><label for="campo_h_tipo">Tipo</label>
                    <select id="campo_h_tipo" name="tipo">
                        <?php foreach (EXPEDIENTE_HISTORIAL_MANUALES as $clave): ?>
                            <option value="<?= e($clave) ?>"><?= e(EXPEDIENTE_HISTORIAL_TIPOS[$clave]) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <?= campo('fecha', 'Fecha', 'date', date('Y-m-d'), ['id' => 'h_fecha', 'required' => true, 'max' => date('Y-m-d')]) ?>
                <?= campo('detalle', 'Detalle', 'text', '', ['id' => 'h_detalle', 'required' => true, 'minlength' => 3, 'maxlength' => 300]) ?>
                <div class="campo campo-boton"><button type="submit" class="boton">Agregar al historial</button></div>
            </form>
            <p class="ayuda">El historial no se edita ni se borra: revisa antes de agregar.</p>
        </details>
    <?php endif; ?>
</section>

<section class="bloque" aria-labelledby="t-documentos">
    <div class="bloque-cabecera"><h2 id="t-documentos">Documentos</h2><span class="etiqueta"><?= count($documentos) ?> de <?= EXPEDIENTE_DOCS_MAX ?></span></div>
    <?php if ($documentos): ?>
        <div class="tabla-contenedor">
            <table class="tabla">
                <thead><tr><th>Documento</th><th>Vigencia</th><th>Archivo</th><th>Subido</th><th class="no-imprimir"></th></tr></thead>
                <tbody>
                    <?php foreach ($documentos as $d): ?>
                        <?php $vencido = $d['vence'] !== null && $d['vence'] < date('Y-m-d'); ?>
                        <tr>
                            <td><strong><?= e(EXPEDIENTE_DOC_TIPOS[$d['tipo']] ?? $d['tipo']) ?></strong><?= $d['descripcion'] !== '' ? '<br><small class="texto-suave">' . e($d['descripcion']) . '</small>' : '' ?></td>
                            <td><?= $d['vence'] !== null ? e(expediente_fecha($d['vence'])) . ($vencido ? ' <span class="etiqueta etiqueta-suspendido">Vencido</span>' : '') : '—' ?></td>
                            <td><?= e($d['nombre_original']) ?><br><small class="texto-suave"><?= e(number_format((int) $d['tamano'] / 1024, 0)) ?> KB</small></td>
                            <td><?= e(expediente_fecha($d['fecha_creacion'])) ?></td>
                            <td class="texto-derecha no-imprimir">
                                <a class="boton boton-secundario boton-chico" href="<?= e(url('app/expediente_documento.php?id=' . (int) $d['id'])) ?>"><?= icono('descargar') ?> Descargar</a>
                                <?php if ($puedeEditar): ?>
                                    <form method="post" action="<?= $accion ?>" class="formulario-en-linea" data-confirmar="¿Eliminar este documento? El archivo se borra y no se puede recuperar.">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="accion" value="documento_eliminar">
                                        <input type="hidden" name="id" value="<?= $id ?>">
                                        <input type="hidden" name="documento_id" value="<?= (int) $d['id'] ?>">
                                        <button type="submit" class="boton boton-secundario boton-chico">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="texto-suave">Sin documentos.</p>
    <?php endif; ?>
    <?php if ($puedeEditar && count($documentos) < EXPEDIENTE_DOCS_MAX): ?>
        <details class="ficha-editor-agregar no-imprimir"<?= $documentos ? '' : ' open' ?>>
            <summary class="boton boton-secundario boton-chico"><?= icono('subir') ?> Subir documento</summary>
            <form method="post" action="<?= $accion ?>" enctype="multipart/form-data" class="formulario formulario-rejilla expediente-rejilla">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="documento_subir">
                <input type="hidden" name="id" value="<?= $id ?>">
                <div class="campo"><label for="campo_d_tipo">Tipo</label>
                    <select id="campo_d_tipo" name="tipo">
                        <?php foreach (EXPEDIENTE_DOC_TIPOS as $clave => $etiqueta): ?>
                            <option value="<?= e($clave) ?>"><?= e($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <?= campo('descripcion', 'Descripción (opcional)', 'text', '', ['maxlength' => 150]) ?>
                <?= campo('vence', 'Vigencia (opcional)', 'date', '', ['id' => 'd_vence']) ?>
                <div class="campo campo-completo"><label for="campo_documento">Archivo</label>
                    <input id="campo_documento" type="file" name="documento" accept="application/pdf,image/jpeg,image/png,image/webp" required aria-describedby="campo_documento_ayuda">
                    <small class="ayuda" id="campo_documento_ayuda">PDF, JPG, PNG o WEBP; hasta <?= EXPEDIENTE_DOC_MAX_BYTES / 1048576 ?> MB. Se guarda cifrado y no es público.</small></div>
                <div class="campo"><button type="submit" class="boton"><?= icono('subir') ?> Subir documento</button></div>
            </form>
        </details>
    <?php endif; ?>
</section>

<p class="solo-impresion expediente-pie-impresion">Documento confidencial de <?= e($club['nombre']) ?>. Impreso el <?= e(date('d/m/Y H:i')) ?> por <?= e($usuario['nombre']) ?> desde <?= e(portal_nombre()) ?>.</p>
<?php
pagina_fin();
