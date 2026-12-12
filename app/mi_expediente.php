<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Mi expediente: el integrante actualiza sus datos básicos y su ficha médica y de
 * emergencia, y activa su QR para el casco o la pulsera.
 * Con ?id=N, el Administrador de Club captura la ficha de un integrante SIN cuenta.
 */

$usuario = Auth::requirePermiso('perfil.propio.editar');
$club = motoclub_de_usuario((int) $usuario['id']);
$idPedido = get_entero('id');
[$integrante, $motivo] = emergencia_objetivo($usuario, $club, max(0, $idPedido));
$actual = $idPedido > 0 ? 'integrantes' : 'mi_expediente';
if ($integrante === null) {
    pagina_inicio('Mi expediente', ['zona' => 'app', 'actual' => $actual]);
    echo aviso('aviso', (string) $motivo);
    if ($club === null) {
        echo '<p><a class="boton" href="' . e(url('app/motoclub.php')) . '">Ir a Mi motoclub ' . icono('flecha') . '</a></p>';
    }
    pagina_fin();
    exit;
}
$id = (int) $integrante['id'];
$propio = (int) ($integrante['usuario_id'] ?? 0) === (int) $usuario['id'];
$accion = e(url('auth/mi_expediente.php'));
$idCampo = $propio ? '' : '<input type="hidden" name="id" value="' . $id . '">';

$viejo = is_array($_SESSION['_mi_expediente_viejo'] ?? null) ? $_SESSION['_mi_expediente_viejo'] : null;
unset($_SESSION['_mi_expediente_viejo']);
$viejoBasicos = $viejo !== null && ($viejo['_tipo'] ?? '') === 'basicos' && $propio ? $viejo : null;
$viejoFicha = $viejo !== null && ($viejo['_tipo'] ?? '') === 'ficha' && (int) ($viejo['_id'] ?? 0) === $id ? $viejo : null;

$exp = expediente_obtener($id);
$ficha = emergencia_obtener($id);
$b = static fn (string $c): string => $viejoBasicos !== null ? (string) ($viejoBasicos[$c] ?? '') : (string) ($exp[$c] ?? '');
$f = static fn (string $c): string => $viejoFicha !== null ? (string) ($viejoFicha[$c] ?? '') : (string) ($ficha[$c] ?? '');
$contactos = $viejoFicha !== null ? $viejoFicha['contactos'] : $ficha['contactos'];
$nombreCorto = $integrante['apodo'] !== '' ? $integrante['apodo'] : $integrante['nombre'];
$qrActivo = $ficha['qr_activo'];
$tieneDatos = $ficha['existe'] && emergencia_tiene_datos($ficha);
$urlQr = $qrActivo ? emergencia_url($ficha['qr_codigo']) : '';
$sufijo = $propio ? '' : '?id=' . $id;

pagina_inicio($propio ? 'Mi expediente' : 'Ficha de emergencia: ' . $integrante['nombre'], ['zona' => 'app', 'actual' => $actual]);
?>
<?php if (!$propio): ?>
    <p><a href="<?= e(url('app/expediente.php?id=' . $id)) ?>">← Volver al expediente</a></p>
    <?= aviso('info', $integrante['nombre'] . ' no tiene cuenta en el portal: como Administrador de Club capturas su ficha de emergencia y activas su QR con su autorización.') ?>
<?php endif; ?>

<header class="panel expediente-cabecera">
    <div class="panel-barra">
        <span class="insignia"><?= $propio ? 'Mi expediente' : 'Ficha de emergencia' ?></span>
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
                <span class="etiqueta etiqueta-<?= $qrActivo ? 'activo' : 'pendiente' ?>"><?= $qrActivo ? 'QR activo' : 'QR sin activar' ?></span>
            </p>
            <p class="texto-suave expediente-cuenta">
                <?php if ($exp['fecha_ingreso'] !== ''): ?>En el club desde el <?= e(expediente_fecha($exp['fecha_ingreso'])) ?> (<?= e(expediente_antiguedad($exp['fecha_ingreso'])) ?>) · <?php endif; ?>
                Nombre, apodo, cargo y etapa los actualiza la mesa de tu club.
            </p>
        </div>
        <nav class="acciones" aria-label="Secciones">
            <?php if ($propio): ?><a class="boton boton-secundario" href="#t-basicos">Datos básicos</a><?php endif; ?>
            <a class="boton boton-secundario" href="#t-ficha">Ficha médica</a>
            <a class="boton" href="#t-qr"><?= icono('qr') ?> QR de emergencia</a>
        </nav>
    </div>
</header>

<?php if ($exp['error_cifrado'] || $ficha['error_cifrado']): ?>
    <?= aviso('error', 'Algunos datos cifrados no se pudieron leer: la clave de cifrado del portal cambió. Vuelve a capturarlos.') ?>
<?php endif; ?>
<?php foreach ($propio ? expediente_avisos($exp, []) : [] as [$tipoAviso, $textoAviso]): ?>
    <?= aviso($tipoAviso, $textoAviso) ?>
<?php endforeach; ?>

<?php if ($propio): ?>
<section class="bloque" aria-labelledby="t-basicos">
    <h2 id="t-basicos">Datos básicos</h2>
    <p class="texto-suave">Los ve la mesa de tu club en tu expediente (no son públicos). Teléfono, domicilio, CURP y licencia se guardan cifrados.</p>
    <form method="post" action="<?= $accion ?>" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar_basicos">
        <div class="formulario-rejilla expediente-rejilla">
            <?= campo('fecha_nacimiento', 'Fecha de nacimiento', 'date', $b('fecha_nacimiento'), ['max' => date('Y-m-d', strtotime('-12 years'))]) ?>
            <?= campo('ciudad', 'Ciudad o municipio donde vives', 'text', $b('ciudad'), ['maxlength' => 80]) ?>
            <?= campo('telefono', 'Tu teléfono', 'tel', $b('telefono'), ['maxlength' => 30, 'autocomplete' => 'tel']) ?>
            <?= campo('curp', 'CURP', 'text', $b('curp'), ['maxlength' => 18, 'autocomplete' => 'off', 'spellcheck' => 'false', 'data-ayuda' => '18 caracteres; opcional.']) ?>
            <div class="campo campo-completo"><label for="campo_domicilio">Domicilio</label>
                <textarea id="campo_domicilio" name="domicilio" rows="2" maxlength="300" autocomplete="street-address"><?= e($b('domicilio')) ?></textarea></div>
            <?= campo('licencia', 'Número de licencia de conducir', 'text', $b('licencia'), ['maxlength' => 30, 'autocomplete' => 'off', 'spellcheck' => 'false']) ?>
            <?= campo('licencia_vence', 'Tu licencia vence el', 'date', $b('licencia_vence'), ['data-ayuda' => 'Te avisamos ' . EXPEDIENTE_AVISO_DIAS . ' días antes.']) ?>
        </div>
        <div class="ficha-editor-guardar"><button type="submit" class="boton">Guardar datos básicos</button></div>
    </form>
</section>
<?php endif; ?>

<section class="bloque" aria-labelledby="t-ficha">
    <h2 id="t-ficha">Ficha médica y de emergencia</h2>
    <p class="texto-suave">Lo que ayudaría a quien te atienda tras un accidente. Todo se guarda cifrado; solo lo ven la mesa de tu club y, si activas el QR, quien lo escanee (solo las secciones que elijas).</p>
    <form method="post" action="<?= $accion ?>" class="formulario" novalidate data-avisar-cambios>
        <?= csrf_campo() ?>
        <?= $idCampo ?>
        <input type="hidden" name="accion" value="guardar_ficha">

        <h3 class="rotulo expediente-rotulo"><?= icono('corazon') ?> Datos médicos</h3>
        <div class="formulario-rejilla expediente-rejilla">
            <div class="campo"><label for="campo_sangre">Tipo de sangre</label>
                <select id="campo_sangre" name="sangre">
                    <option value="">No lo sé / no indicar</option>
                    <?php foreach (EMERGENCIA_SANGRE as $tipo): ?>
                        <option value="<?= e($tipo) ?>"<?= $f('sangre') === $tipo ? ' selected' : '' ?>><?= e($tipo) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label for="campo_donador">Donador de órganos</label>
                <select id="campo_donador" name="donador">
                    <?php foreach (EMERGENCIA_DONADOR as $clave => $etiqueta): ?>
                        <option value="<?= e($clave) ?>"<?= $f('donador') === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <?php
            $textos = [
                'alergias' => ['Alergias', 'Medicamentos (por ejemplo, penicilina), alimentos, picaduras. Escribe «Ninguna» si no tienes.'],
                'padecimientos' => ['Padecimientos o condiciones médicas', 'Diabetes, hipertensión, epilepsia, asma, cirugías recientes…'],
                'medicamentos' => ['Medicamentos que tomas', 'Nombre y dosis, si la sabes.'],
                'indicaciones' => ['Indicaciones para quien te atienda', 'Lentes de contacto, prótesis, marcapasos, embarazo, «no retirar el casco»…'],
            ];
            foreach ($textos as $campo => [$etiqueta, $ayuda]): ?>
                <div class="campo campo-completo"><label for="campo_<?= $campo ?>"><?= e($etiqueta) ?></label>
                    <textarea id="campo_<?= $campo ?>" name="<?= $campo ?>" rows="2" maxlength="<?= EMERGENCIA_TEXTOS[$campo] ?>" aria-describedby="campo_<?= $campo ?>_ayuda"><?= e($f($campo)) ?></textarea>
                    <small class="ayuda" id="campo_<?= $campo ?>_ayuda"><?= e($ayuda) ?></small></div>
            <?php endforeach; ?>
        </div>

        <h3 class="rotulo expediente-rotulo"><?= icono('telefono') ?> Contactos de emergencia</h3>
        <p class="ayuda">Hasta <?= EMERGENCIA_CONTACTOS_MAX ?> personas a quienes llamar. El primero es el principal.</p>
        <?php for ($i = 0; $i < EMERGENCIA_CONTACTOS_MAX; $i++): $c = $contactos[$i] ?? []; ?>
            <fieldset class="emergencia-contacto">
                <legend>Contacto <?= $i + 1 ?><?= $i === 0 ? ' (principal)' : '' ?></legend>
                <?= campo('contacto_nombre[]', 'Nombre', 'text', (string) ($c['nombre'] ?? ''), ['id' => 'contacto_nombre_' . $i, 'maxlength' => 80, 'autocomplete' => 'off']) ?>
                <?= campo('contacto_parentesco[]', 'Parentesco', 'text', (string) ($c['parentesco'] ?? ''), ['id' => 'contacto_parentesco_' . $i, 'maxlength' => 40, 'placeholder' => 'Esposa, hermano, amigo…']) ?>
                <?= campo('contacto_telefono[]', 'Teléfono', 'tel', (string) ($c['telefono'] ?? ''), ['id' => 'contacto_telefono_' . $i, 'maxlength' => 30, 'autocomplete' => 'off']) ?>
            </fieldset>
        <?php endfor; ?>

        <h3 class="rotulo expediente-rotulo"><?= icono('escudo') ?> Seguro médico</h3>
        <div class="formulario-rejilla">
            <div class="campo campo-completo"><label for="campo_seguro">Seguro de gastos médicos o de la moto</label>
                <textarea id="campo_seguro" name="seguro" rows="2" maxlength="<?= EMERGENCIA_TEXTOS['seguro'] ?>" aria-describedby="campo_seguro_ayuda"><?= e($f('seguro')) ?></textarea>
                <small class="ayuda" id="campo_seguro_ayuda">Aseguradora, número de póliza y teléfono de siniestros. Si no tienes, déjalo vacío.</small></div>
        </div>

        <div class="ficha-editor-guardar">
            <button type="submit" class="boton">Guardar ficha de emergencia <?= icono('flecha') ?></button>
            <span class="texto-suave" data-aviso-cambios hidden>Tienes cambios sin guardar.</span>
        </div>
    </form>
</section>

<section class="bloque" aria-labelledby="t-qr">
    <div class="bloque-cabecera"><h2 id="t-qr">QR de emergencia</h2><span class="etiqueta etiqueta-<?= $qrActivo ? 'activo' : 'pendiente' ?>"><?= $qrActivo ? 'Activo' : 'Sin activar' ?></span></div>
    <?php if ($qrActivo): ?>
        <div class="emergencia-qr">
            <div>
                <?= emergencia_qr_html($ficha['qr_codigo'], $integrante['nombre'], 240) ?>
                <p class="texto-suave emergencia-liga"><?= e($urlQr) ?></p>
                <div class="acciones">
                    <a class="boton" href="<?= e(url('app/mi_qr.php' . $sufijo)) ?>"><?= icono('documento') ?> Imprimir etiquetas</a>
                    <a class="boton boton-secundario" href="<?= e($urlQr) ?>" target="_blank" rel="noopener"><?= icono('ojo') ?> Ver lo que se muestra</a>
                </div>
            </div>
            <div>
                <p>Pega el QR en tu <strong>casco</strong> (por fuera, atrás o a un lado) y en tu <strong>pulsera</strong> o llavero. Quien lo escanee con la cámara del teléfono verá tu ficha <strong>sin necesidad de cuenta</strong>.</p>
                <form method="post" action="<?= $accion ?>" class="formulario">
                    <?= csrf_campo() ?>
                    <?= $idCampo ?>
                    <input type="hidden" name="accion" value="qr_opciones">
                    <fieldset class="emergencia-secciones">
                        <legend>Qué muestra el QR</legend>
                        <?php foreach (EMERGENCIA_SECCIONES as $s => $texto): ?>
                            <label class="casilla"><input type="checkbox" name="secciones[]" value="<?= e($s) ?>"<?= $ficha[$s] ? ' checked' : '' ?>> <?= e($texto) ?></label>
                        <?php endforeach; ?>
                        <p class="ayuda">Siempre se muestran tu nombre, tu apodo y tu club.</p>
                    </fieldset>
                    <button type="submit" class="boton boton-secundario">Guardar</button>
                </form>
                <dl class="ficha emergencia-estadistica">
                    <div><dt>Veces que se ha abierto</dt><dd><?= (int) $ficha['qr_consultas'] ?></dd></div>
                    <div><dt>Última vez</dt><dd><?= $ficha['qr_ultima_consulta'] !== '' ? e(date('d/m/Y H:i', strtotime($ficha['qr_ultima_consulta']))) : 'Nunca' ?></dd></div>
                </dl>
                <div class="acciones">
                    <form method="post" action="<?= $accion ?>" class="formulario-en-linea" data-confirmar="¿Generar un QR nuevo? Los QR que ya imprimiste dejarán de funcionar.">
                        <?= csrf_campo() ?><?= $idCampo ?>
                        <input type="hidden" name="accion" value="qr_regenerar">
                        <button type="submit" class="boton boton-secundario boton-chico">Generar QR nuevo</button>
                    </form>
                    <form method="post" action="<?= $accion ?>" class="formulario-en-linea" data-confirmar="¿Desactivar el QR? Quien lo escanee verá que no está disponible. Puedes reactivarlo con el mismo código.">
                        <?= csrf_campo() ?><?= $idCampo ?>
                        <input type="hidden" name="accion" value="qr_desactivar">
                        <button type="submit" class="boton boton-secundario boton-chico">Desactivar</button>
                    </form>
                </div>
                <p class="ayuda">¿Perdiste el casco o la pulsera? Genera un QR nuevo: el anterior deja de funcionar.</p>
            </div>
        </div>
    <?php else: ?>
        <ol class="emergencia-pasos">
            <li><span class="paso">01</span> Captura y guarda tu ficha médica y tus contactos de emergencia.</li>
            <li><span class="paso">02</span> Elige qué se mostrará y autoriza la publicación.</li>
            <li><span class="paso">03</span> Imprime las etiquetas y pégalas en tu casco y tu pulsera.</li>
        </ol>
        <?php if (!$tieneDatos): ?>
            <?= aviso('info', 'Primero guarda tu ficha de emergencia: con ella se activa el QR.') ?>
        <?php else: ?>
            <form method="post" action="<?= $accion ?>" class="formulario">
                <?= csrf_campo() ?>
                <?= $idCampo ?>
                <input type="hidden" name="accion" value="qr_activar">
                <fieldset class="emergencia-secciones">
                    <legend>Qué mostrará el QR</legend>
                    <?php foreach (EMERGENCIA_SECCIONES as $s => $texto): ?>
                        <label class="casilla"><input type="checkbox" name="secciones[]" value="<?= e($s) ?>"<?= $ficha[$s] ? ' checked' : '' ?>> <?= e($texto) ?></label>
                    <?php endforeach; ?>
                    <p class="ayuda">Siempre se muestran el nombre, el apodo y el club.</p>
                </fieldset>
                <label class="casilla emergencia-autorizo"><input type="checkbox" name="autorizo" value="1" required>
                    <?= $propio
                        ? 'Autorizo que cualquier persona que escanee mi QR vea la información que marqué, para que puedan atenderme y avisar a mis contactos en una emergencia. Puedo desactivarlo o cambiarlo cuando quiera.'
                        : 'Confirmo que ' . e($integrante['nombre']) . ' autorizó que cualquier persona que escanee su QR vea la información marcada, para atenderlo y avisar a sus contactos en una emergencia.' ?></label>
                <button type="submit" class="boton"><?= icono('qr') ?> <?= ($ficha['qr_codigo'] !== '' ? 'Reactivar ' : 'Activar ') . ($propio ? 'mi QR' : 'su QR') ?></button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php
pagina_fin($qrActivo ? [QR_CDN] : []);
