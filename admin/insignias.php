<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Catálogo de parches e insignias que se ganan en eventos y retos.
 * ?nuevo=1 agrega, ?id=N edita. Sin imagen propia se dibujan con forma, color e icono.
 */

$actor = Auth::requirePermiso('retos.gestionar');

$insignias = insignia_listar();
$id = get_entero('id');
$insignia = $id > 0 ? insignia_obtener($id) : null;
if ($id > 0 && $insignia === null) {
    pagina_error(404, 'El parche no existe.');
}
$formulario = $insignia !== null || get_texto('nuevo') === '1';
$hayViejo = formulario_viejo('_insignia') !== '';
$v = static function (string $c, string $defecto = '') use ($insignia, $hayViejo): string {
    if ($hayViejo) {
        return formulario_viejo($c);
    }
    return $insignia !== null ? (string) ($insignia[$c] ?? '') : $defecto;
};
$opciones = static function (array $lista, string $actual): string {
    $html = '';
    foreach ($lista as $clave => $etiqueta) {
        $html .= '<option value="' . e((string) $clave) . '"' . ($actual === (string) $clave ? ' selected' : '') . '>' . e($etiqueta) . '</option>';
    }
    return $html;
};

pagina_inicio('Parches e insignias', ['zona' => 'admin', 'actual' => 'insignias']);
?>
<?php if ($formulario): ?>
    <p><a href="<?= e(url('admin/insignias.php')) ?>">← Parches e insignias</a></p>
    <form method="post" action="<?= e(url('auth/insignias.php')) ?>" enctype="multipart/form-data" class="formulario" novalidate data-avisar-cambios>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $insignia !== null ? (int) $insignia['id'] : 0 ?>">
        <section class="bloque" aria-labelledby="t-insignia">
            <h2 id="t-insignia"><?= $insignia !== null ? 'Editar ' . e($insignia['nombre']) : 'Nuevo parche o insignia' ?></h2>
            <div class="insignia-editor">
                <div class="formulario-rejilla">
                    <?= campo('nombre', 'Nombre', 'text', $v('nombre'), ['required' => true, 'maxlength' => 80, 'placeholder' => 'Ruta de los Volcanes 2027']) ?>
                    <div class="campo"><label for="campo_clase">Clase</label>
                        <select id="campo_clase" name="clase" aria-describedby="campo_clase_ayuda"><?= $opciones(INSIGNIA_CLASES, $v('clase', 'parche')) ?></select>
                        <small class="ayuda" id="campo_clase_ayuda">Parche: se dibuja con costura (reconocimiento bordado). Insignia: logro digital.</small></div>
                    <div class="campo campo-completo"><label for="campo_descripcion">Descripción</label>
                        <textarea id="campo_descripcion" name="descripcion" rows="2" maxlength="300" placeholder="Qué reconoce o cómo se gana"><?= e($v('descripcion')) ?></textarea></div>
                    <div class="campo"><label for="campo_forma">Forma</label>
                        <select id="campo_forma" name="forma"><?= $opciones(INSIGNIA_FORMAS, $v('forma', 'circulo')) ?></select></div>
                    <div class="campo"><label for="campo_icono">Icono</label>
                        <select id="campo_icono" name="icono"><?= $opciones(INSIGNIA_ICONOS, $v('icono', 'moto')) ?></select></div>
                    <?= campo('color', 'Color', 'color', $v('color', TEMA_PRIMARIO_DEFECTO)) ?>
                </div>
                <div class="insignia-editor-vista">
                    <span class="rotulo">Así se ve</span>
                    <?= $insignia !== null ? insignia_html($insignia, 140) : insignia_html(['nombre' => 'Vista previa', 'forma' => 'circulo', 'color' => TEMA_PRIMARIO_DEFECTO, 'icono' => 'moto', 'clase' => 'parche'], 140) ?>
                    <?php if ($insignia !== null && !empty($insignia['imagen'])): ?>
                        <label class="casilla"><input type="checkbox" name="quitar_imagen" value="1"> Quitar la imagen y usar el dibujo</label>
                    <?php endif; ?>
                    <label for="campo_imagen">Imagen propia (opcional)</label>
                    <input id="campo_imagen" type="file" name="imagen" accept="image/jpeg,image/png,image/webp" aria-describedby="campo_imagen_ayuda">
                    <small class="ayuda" id="campo_imagen_ayuda">PNG con fondo transparente, cuadrada, hasta <?= INSIGNIA_IMAGEN_MAX_BYTES / 1048576 ?> MB. Es pública. Si no subes una, se dibuja con la forma, el color y el icono.</small>
                </div>
            </div>
        </section>
        <div class="ficha-editor-guardar">
            <button type="submit" class="boton"><?= $insignia !== null ? 'Guardar cambios' : 'Crear parche' ?> <?= icono('flecha') ?></button>
            <a class="boton boton-secundario" href="<?= e(url('admin/insignias.php')) ?>">Cancelar</a>
            <span class="texto-suave" data-aviso-cambios hidden>Tienes cambios sin guardar.</span>
        </div>
    </form>
    <?php if ($insignia !== null && reglas_es_superadmin($actor)): ?>
        <?php $uso = insignia_uso((int) $insignia['id']); ?>
        <?= bloque_eliminar(url('auth/insignias.php'), (int) $insignia['id'], 'parche', (string) $insignia['nombre'], [
            $uso['otorgadas'] > 0 ? 'Se otorgó ' . $uso['otorgadas'] . ' vez(ces): se retira de todas las vitrinas.' : 'Nunca se ha otorgado.',
            $uso['retos'] > 0 ? $uso['retos'] . ' evento(s) o reto(s) que lo usan se quedan sin parche (puedes asignarles otro).' : 'Ningún evento o reto lo usa.',
            'Su imagen propia, si tiene, se borra del portal.',
        ]) ?>
    <?php endif; ?>
<?php else: ?>
    <section class="bloque" aria-labelledby="t-insignias">
        <div class="bloque-cabecera">
            <h2 id="t-insignias">Parches e insignias</h2>
            <a class="boton boton-chico" href="<?= e(url('admin/insignias.php?nuevo=1')) ?>"><?= icono('mas') ?> Nuevo parche</a>
        </div>
        <p class="texto-suave">Se asignan a un evento o reto: al aprobar una participación se otorgan al integrante o al club. Son públicos.</p>
        <?php if ($insignias === []): ?>
            <?= aviso('info', 'Aún no hay parches. Crea el primero y después asígnalo a un evento o reto.') ?>
        <?php else: ?>
            <ul class="insignias-rejilla" data-parches-grupo>
                <?php foreach ($insignias as $i): ?>
                    <li class="insignia-tarjeta">
                        <?= insignia_ampliable_html($i, 96, ['Otorgado ' . (int) $i['otorgadas'] . ((int) $i['otorgadas'] === 1 ? ' vez' : ' veces') . ' · en ' . (int) $i['retos'] . ((int) $i['retos'] === 1 ? ' evento o reto' : ' eventos o retos')]) ?>
                        <div>
                            <span class="rotulo"><?= e(INSIGNIA_CLASES[$i['clase']] ?? $i['clase']) ?></span>
                            <h3><?= e($i['nombre']) ?></h3>
                            <?php if ($i['descripcion'] !== ''): ?><p class="texto-suave"><?= e($i['descripcion']) ?></p><?php endif; ?>
                            <p class="texto-suave"><small>Otorgado <?= (int) $i['otorgadas'] ?> <?= (int) $i['otorgadas'] === 1 ? 'vez' : 'veces' ?> · en <?= (int) $i['retos'] ?> <?= (int) $i['retos'] === 1 ? 'evento o reto' : 'eventos o retos' ?></small></p>
                            <a class="boton boton-secundario boton-chico" href="<?= e(url('admin/insignias.php?id=' . (int) $i['id'])) ?>"><?= icono('editar') ?> Editar</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php
pagina_fin();
