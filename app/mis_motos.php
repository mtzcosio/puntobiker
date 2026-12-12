<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Mis motos: el integrante registra sus motocicletas (una o más) y elige la principal.
 * ?nueva=1 agrega, ?moto=M edita. Con ?id=N, el Administrador de Club gestiona las de
 * un integrante SIN cuenta (mismo alcance que la ficha de emergencia).
 */

$usuario = Auth::requirePermiso('perfil.propio.editar');
$club = motoclub_de_usuario((int) $usuario['id']);
$idPedido = get_entero('id');
[$integrante, $motivo] = emergencia_objetivo($usuario, $club, max(0, $idPedido));
$actual = $idPedido > 0 ? 'integrantes' : 'mis_motos';
if ($integrante === null) {
    pagina_inicio('Mis motos', ['zona' => 'app', 'actual' => $actual]);
    echo aviso('aviso', (string) $motivo);
    if ($club === null) {
        echo '<p><a class="boton" href="' . e(url('app/motoclub.php')) . '">Ir a Mi motoclub ' . icono('flecha') . '</a></p>';
    }
    pagina_fin();
    exit;
}
$integranteId = (int) $integrante['id'];
$propio = (int) ($integrante['usuario_id'] ?? 0) === (int) $usuario['id'];
$sufijo = $propio ? '' : '?id=' . $integranteId;
$base = 'app/mis_motos.php' . $sufijo;
$con = static fn (string $q): string => $base . ($sufijo === '' ? '?' : '&') . $q;
$idCampo = $propio ? '' : '<input type="hidden" name="id" value="' . $integranteId . '">';
$accion = e(url('auth/mis_motos.php'));

$motos = moto_listar($integranteId);
$viejo = is_array($_SESSION['_moto_viejo'] ?? null) && (int) ($_SESSION['_moto_viejo']['_id'] ?? 0) === $integranteId ? $_SESSION['_moto_viejo'] : null;
unset($_SESSION['_moto_viejo']);

// Modo formulario: nueva o edición de una moto del integrante.
$editarId = get_entero('moto');
$moto = $editarId > 0 ? moto_obtener($editarId, $integranteId) : null;
if ($editarId > 0 && $moto === null) {
    pagina_error(404, 'La moto no existe.');
}
$formulario = $moto !== null || get_texto('nueva') === '1';
if ($formulario && $moto === null && count($motos) >= MOTO_MAX) {
    flash('aviso', 'Ya tienes el máximo de ' . MOTO_MAX . ' motos.');
    redirigir($base);
}
$v = static function (string $c) use ($viejo, $moto): string {
    if ($viejo !== null && array_key_exists($c, $viejo)) {
        return (string) $viejo[$c];
    }
    return $moto !== null ? (string) ($moto[$c] ?? '') : '';
};
$titulo = $propio ? 'Mis motos' : 'Motos de ' . $integrante['nombre'];

pagina_inicio($titulo, ['zona' => 'app', 'actual' => $actual]);
?>
<?php if (!$propio): ?>
    <p><a href="<?= e(url('app/expediente.php?id=' . $integranteId)) ?>">← Volver al expediente</a></p>
    <?= aviso('info', $integrante['nombre'] . ' no tiene cuenta en el portal: como Administrador de Club registras sus motos.') ?>
<?php endif; ?>
<?php foreach (moto_avisos($motos) as [$tipoAviso, $textoAviso]): ?>
    <?= aviso($tipoAviso, $textoAviso) ?>
<?php endforeach; ?>

<?php if ($formulario): ?>
    <p><a href="<?= e(url($base)) ?>">← <?= $propio ? 'Mis motos' : 'Sus motos' ?></a></p>
    <form method="post" action="<?= $accion ?>" enctype="multipart/form-data" class="formulario" novalidate data-avisar-cambios>
        <?= csrf_campo() ?>
        <?= $idCampo ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="moto_id" value="<?= $moto !== null ? (int) $moto['id'] : 0 ?>">

        <section class="bloque" aria-labelledby="t-moto">
            <h2 id="t-moto"><?= $moto !== null ? 'Editar ' . e(moto_nombre($moto)) : 'Agregar moto' ?></h2>
            <div class="moto-editor">
                <div class="formulario-rejilla expediente-rejilla">
                    <?= campo('marca', 'Marca', 'text', $v('marca'), ['required' => true, 'maxlength' => 40, 'list' => 'lista-marcas', 'autocomplete' => 'off']) ?>
                    <?= campo('modelo', 'Modelo', 'text', $v('modelo'), ['required' => true, 'maxlength' => 60, 'placeholder' => 'Fat Boy, CB500X, Vulcan S…']) ?>
                    <?= campo('anio', 'Año', 'number', $v('anio'), ['min' => 1900, 'max' => (int) date('Y') + 1, 'inputmode' => 'numeric']) ?>
                    <?= campo('cilindrada', 'Cilindrada (cc)', 'number', $v('cilindrada'), ['min' => 49, 'max' => 3000, 'inputmode' => 'numeric']) ?>
                    <div class="campo"><label for="campo_tipo">Tipo</label>
                        <select id="campo_tipo" name="tipo">
                            <?php foreach (MOTO_TIPOS as $clave => $etiqueta): ?>
                                <option value="<?= e($clave) ?>"<?= ($v('tipo') !== '' ? $v('tipo') : 'custom') === $clave ? ' selected' : '' ?>><?= e($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <?= campo('color', 'Color', 'text', $v('color'), ['maxlength' => 40]) ?>
                    <?= campo('apodo', 'Apodo de la moto (opcional)', 'text', $v('apodo'), ['maxlength' => 40, 'placeholder' => 'La Negra, El Tanque…']) ?>
                </div>
                <div class="moto-editor-foto">
                    <span class="rotulo">Foto</span>
                    <?php if ($moto !== null && $moto['foto']): ?>
                        <img class="moto-foto" src="<?= e(url('app/moto_foto.php?id=' . (int) $moto['id'])) ?>" alt="Foto de <?= e(moto_nombre($moto)) ?>">
                        <label class="casilla"><input type="checkbox" name="quitar_foto" value="1"> Quitar la foto</label>
                    <?php else: ?>
                        <div class="moto-foto moto-foto-vacia" aria-hidden="true"><?= icono('moto') ?></div>
                    <?php endif; ?>
                    <input id="campo_foto" type="file" name="foto" accept="image/jpeg,image/png,image/webp" aria-describedby="campo_foto_ayuda">
                    <small class="ayuda" id="campo_foto_ayuda">JPG, PNG o WEBP de hasta <?= MOTO_FOTO_MAX_BYTES / 1048576 ?> MB. Es privada: no se publica.</small>
                </div>
            </div>
            <datalist id="lista-marcas"><?php foreach (MOTO_MARCAS as $m): ?><option value="<?= e($m) ?>"><?php endforeach; ?></datalist>
        </section>

        <section class="bloque" aria-labelledby="t-placa">
            <h2 id="t-placa">Placa y números</h2>
            <p class="texto-suave">Sirven si la moto se pierde o la roban. El número de serie y el de motor se guardan cifrados.</p>
            <div class="formulario-rejilla expediente-rejilla">
                <?= campo('placa', 'Placa', 'text', $v('placa'), ['maxlength' => 12, 'autocomplete' => 'off', 'spellcheck' => 'false']) ?>
                <?= campo('placa_estado', 'Entidad de la placa', 'text', $v('placa_estado'), ['maxlength' => 40, 'list' => 'lista-estados']) ?>
                <?= campo('serie', 'Número de serie (NIV)', 'text', $moto !== null ? (string) $moto['serie'] : '', ['maxlength' => 24, 'autocomplete' => 'off', 'spellcheck' => 'false', 'data-ayuda' => 'Viene en la tarjeta de circulación; normalmente 17 caracteres.']) ?>
                <?= campo('motor', 'Número de motor', 'text', $moto !== null ? (string) $moto['motor'] : '', ['maxlength' => 25, 'autocomplete' => 'off', 'spellcheck' => 'false']) ?>
                <?= campo('kilometraje', 'Kilometraje aproximado', 'number', $v('kilometraje'), ['min' => 0, 'inputmode' => 'numeric']) ?>
            </div>
            <datalist id="lista-estados"><?php foreach (MOTOCLUB_ESTADOS as $estado): ?><option value="<?= e($estado) ?>"><?php endforeach; ?></datalist>
        </section>

        <section class="bloque" aria-labelledby="t-vigencias">
            <h2 id="t-vigencias">Seguro y tarjeta de circulación</h2>
            <p class="texto-suave">Te avisamos <?= EXPEDIENTE_AVISO_DIAS ?> días antes de que venzan.</p>
            <div class="formulario-rejilla expediente-rejilla">
                <?= campo('seguro_aseguradora', 'Aseguradora', 'text', $v('seguro_aseguradora'), ['maxlength' => 60]) ?>
                <?= campo('poliza', 'Número de póliza', 'text', $moto !== null ? (string) $moto['poliza'] : '', ['maxlength' => 40, 'autocomplete' => 'off']) ?>
                <?= campo('seguro_vence', 'El seguro vence el', 'date', $v('seguro_vence')) ?>
                <?= campo('tarjeta_vence', 'Tarjeta de circulación vigente hasta', 'date', $v('tarjeta_vence'), ['data-ayuda' => 'O la fecha límite del refrendo.']) ?>
            </div>
        </section>

        <section class="bloque" aria-labelledby="t-notas-moto">
            <h2 id="t-notas-moto">Modificaciones y notas</h2>
            <div class="formulario-rejilla">
                <div class="campo campo-completo"><label for="campo_notas">Accesorios, modificaciones, servicio…</label>
                    <textarea id="campo_notas" name="notas" rows="3" maxlength="1000"><?= e($v('notas')) ?></textarea></div>
            </div>
            <?php $esPrincipal = $viejo !== null ? ($viejo['principal'] ?? '') === '1' : ($moto === null ? $motos === [] : (int) $moto['principal'] === 1); ?>
            <label class="casilla"><input type="checkbox" name="principal" value="1"<?= $esPrincipal ? ' checked' : '' ?>> Es mi moto principal (la que más uso para rodar)</label>
        </section>

        <div class="ficha-editor-guardar">
            <button type="submit" class="boton"><?= $moto !== null ? 'Guardar cambios' : 'Agregar moto' ?> <?= icono('flecha') ?></button>
            <a class="boton boton-secundario" href="<?= e(url($base)) ?>">Cancelar</a>
            <span class="texto-suave" data-aviso-cambios hidden>Tienes cambios sin guardar.</span>
        </div>
    </form>
<?php else: ?>
    <section class="bloque" aria-labelledby="t-motos">
        <div class="bloque-cabecera">
            <h2 id="t-motos"><?= e($titulo) ?></h2>
            <span class="etiqueta"><?= count($motos) ?> de <?= MOTO_MAX ?></span>
        </div>
        <?php if ($motos === []): ?>
            <div class="moto-vacia">
                <span class="moto-foto moto-foto-vacia" aria-hidden="true"><?= icono('moto') ?></span>
                <div>
                    <p><strong><?= $propio ? 'Aún no registras tu moto.' : 'Aún no tiene motos registradas.' ?></strong></p>
                    <p class="texto-suave">Marca, modelo, placa, número de serie, seguro y foto. Todo es privado: solo lo ven <?= $propio ? 'tú' : 'el integrante' ?> y la mesa de tu club.</p>
                    <a class="boton" href="<?= e(url($con('nueva=1'))) ?>"><?= icono('mas') ?> Agregar moto</a>
                </div>
            </div>
        <?php else: ?>
            <div class="motos-lista">
                <?php foreach ($motos as $m): ?>
                    <article class="moto-tarjeta<?= (int) $m['principal'] === 1 ? ' es-principal' : '' ?>">
                        <?php if ($m['foto']): ?>
                            <img class="moto-foto" src="<?= e(url('app/moto_foto.php?id=' . (int) $m['id'])) ?>" alt="Foto de <?= e(moto_nombre($m)) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="moto-foto moto-foto-vacia" aria-hidden="true"><?= icono('moto') ?></div>
                        <?php endif; ?>
                        <div class="moto-tarjeta-cuerpo">
                            <p class="moto-tarjeta-etiquetas">
                                <?php if ((int) $m['principal'] === 1): ?><span class="etiqueta etiqueta-primario">Principal</span><?php endif; ?>
                                <span class="etiqueta"><?= e(MOTO_TIPOS[$m['tipo']] ?? $m['tipo']) ?></span>
                            </p>
                            <h3><?= e($m['apodo'] !== '' ? '«' . $m['apodo'] . '»' : moto_nombre($m)) ?></h3>
                            <?php if ($m['apodo'] !== ''): ?><p class="texto-suave moto-tarjeta-sub"><?= e(moto_nombre($m)) ?></p><?php endif; ?>
                            <dl class="moto-datos">
                                <div><dt>Cilindrada</dt><dd><?= $m['cilindrada'] ? e(number_format((int) $m['cilindrada'])) . ' cc' : '—' ?></dd></div>
                                <div><dt>Color</dt><dd><?= $m['color'] !== '' ? e($m['color']) : '—' ?></dd></div>
                                <div><dt>Placa</dt><dd class="texto-mono"><?= $m['placa'] !== '' ? e($m['placa']) . ($m['placa_estado'] !== '' ? ' <small class="texto-suave">' . e($m['placa_estado']) . '</small>' : '') : '—' ?></dd></div>
                                <div><dt>Kilometraje</dt><dd><?= $m['kilometraje'] !== null ? e(number_format((int) $m['kilometraje'])) . ' km' : '—' ?></dd></div>
                                <div><dt>Seguro</dt><dd><?= moto_vigencia_html($m['seguro_vence']) ?></dd></div>
                                <div><dt>Tarjeta de circulación</dt><dd><?= moto_vigencia_html($m['tarjeta_vence']) ?></dd></div>
                            </dl>
                            <div class="moto-tarjeta-acciones">
                                <a class="boton boton-chico" href="<?= e(url($con('moto=' . (int) $m['id']))) ?>"><?= icono('editar') ?> Editar</a>
                                <?php if ((int) $m['principal'] !== 1): ?>
                                    <form method="post" action="<?= $accion ?>" class="formulario-en-linea">
                                        <?= csrf_campo() ?><?= $idCampo ?>
                                        <input type="hidden" name="accion" value="principal">
                                        <input type="hidden" name="moto_id" value="<?= (int) $m['id'] ?>">
                                        <button type="submit" class="boton boton-secundario boton-chico">Hacer principal</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= $accion ?>" class="formulario-en-linea" data-confirmar="¿Eliminar <?= e(moto_nombre($m)) ?>? Se borran sus datos y su foto.">
                                    <?= csrf_campo() ?><?= $idCampo ?>
                                    <input type="hidden" name="accion" value="eliminar">
                                    <input type="hidden" name="moto_id" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="boton boton-secundario boton-chico">Eliminar</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (count($motos) < MOTO_MAX): ?>
                <p class="moto-agregar"><a class="boton" href="<?= e(url($con('nueva=1'))) ?>"><?= icono('mas') ?> Agregar otra moto</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php
pagina_fin();
