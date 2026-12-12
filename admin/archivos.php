<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('archivos.ver');

$puedeSubir = Auth::tienePermiso('archivos.subir');
$puedeEliminar = Auth::tienePermiso('archivos.eliminar');

$filtros = [
    'q' => mb_substr(get_texto('q'), 0, 100),
    'tipo' => validar_enum($_GET['tipo'] ?? null, REPOSITORIO_TIPOS) ?? '',
];
$pagina = max(1, get_entero('p', 1));
$porPagina = 24;
$resultado = repositorio_listar($filtros, $pagina, $porPagina);
$resumen = repositorio_resumen();
$parametros = array_filter($filtros, static fn ($v) => $v !== '');
$volver = 'admin/archivos.php' . ($parametros || $pagina > 1 ? '?' . http_build_query($parametros + ($pagina > 1 ? ['p' => $pagina] : [])) : '');

pagina_inicio('Archivos', ['zona' => 'admin', 'actual' => 'archivos']);
?>
<?= aviso('aviso', 'Todo lo que subas aquí es PÚBLICO: cualquiera con el enlace puede verlo. No subas expedientes, fichas médicas, identificaciones ni datos personales.') ?>

<div class="tarjetas-datos">
    <div class="dato"><span class="dato-etiqueta">Archivos</span><span class="dato-valor"><?= $resumen['total'] ?></span></div>
    <div class="dato"><span class="dato-etiqueta">Imágenes</span><span class="dato-valor"><?= $resumen['imagenes'] ?></span></div>
    <div class="dato"><span class="dato-etiqueta">Documentos</span><span class="dato-valor"><?= $resumen['documentos'] ?></span></div>
    <div class="dato"><span class="dato-etiqueta">Espacio usado</span><span class="dato-valor"><?= e(repositorio_formato_tamano($resumen['bytes'])) ?></span></div>
</div>

<?php if ($puedeSubir): ?>
<section class="bloque">
    <details<?= $resumen['total'] === 0 ? ' open' : '' ?>>
        <summary><h2>Subir archivos</h2></summary>
        <form method="post" action="<?= e(url('auth/archivos.php')) ?>" enctype="multipart/form-data" class="formulario">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="subir">
            <input type="hidden" name="volver" value="<?= e($volver) ?>">
            <div class="campo">
                <label for="campo_archivos">Archivos (hasta <?= REPOSITORIO_MAX_ARCHIVOS ?> a la vez)</label>
                <input id="campo_archivos" type="file" name="archivos[]" multiple required accept="<?= e(repositorio_accept()) ?>">
                <small class="ayuda">Imágenes JPG, PNG, WEBP o GIF (se limpian de metadatos y se reducen a <?= REPOSITORIO_LADO_MAXIMO ?> px) · Documentos PDF, DOCX, XLSX, PPTX o CSV · Máximo <?= REPOSITORIO_MAX_BYTES / 1048576 ?> MB cada uno.</small>
            </div>
            <?= campo('titulo', 'Título (opcional)', 'text', '', ['maxlength' => 150, 'data-ayuda' => 'Si subes un solo archivo. Con varios, cada uno toma su nombre de archivo.']) ?>
            <div class="campo">
                <label for="campo_descripcion">Descripción o uso (opcional)</label>
                <textarea id="campo_descripcion" name="descripcion" rows="2" maxlength="500"></textarea>
            </div>
            <div class="formulario-pie"><button type="submit" class="boton"><?= icono('subir') ?> Subir</button></div>
        </form>
    </details>
</section>
<?php endif; ?>

<form method="get" class="filtros" role="search">
    <div class="campo"><label for="f_q">Buscar</label><input id="f_q" type="search" name="q" value="<?= e($filtros['q']) ?>" placeholder="Título, nombre o descripción" maxlength="100"></div>
    <div class="campo"><label for="f_tipo">Tipo</label>
        <select id="f_tipo" name="tipo">
            <option value="">Todos</option>
            <option value="imagen"<?= $filtros['tipo'] === 'imagen' ? ' selected' : '' ?>>Imágenes</option>
            <option value="documento"<?= $filtros['tipo'] === 'documento' ? ' selected' : '' ?>>Documentos</option>
        </select>
    </div>
    <div class="filtros-acciones">
        <button type="submit" class="boton">Filtrar</button>
        <a class="boton boton-secundario" href="<?= e(url('admin/archivos.php')) ?>">Limpiar</a>
    </div>
</form>

<?php if (!$resultado['filas']): ?>
    <p class="texto-suave"><?= $parametros ? 'Sin archivos con esos filtros.' : 'El repositorio está vacío.' ?></p>
<?php else: ?>
<ul class="repositorio">
    <?php foreach ($resultado['filas'] as $a): ?>
    <?php $enlace = repositorio_url($a); $absoluta = repositorio_url_absoluta($a); ?>
    <li class="repositorio-item">
        <a class="repositorio-vista" href="<?= e($enlace) ?>" target="_blank" rel="noopener">
            <?php if ($a['tipo'] === 'imagen'): ?>
                <img src="<?= e($enlace) ?>" alt="<?= e($a['titulo']) ?>" loading="lazy" width="<?= (int) $a['ancho'] ?>" height="<?= (int) $a['alto'] ?>">
            <?php else: ?>
                <span class="repositorio-documento"><?= icono('documento', 'icono icono-grande') ?><strong><?= e(strtoupper((string) $a['extension'])) ?></strong></span>
            <?php endif; ?>
        </a>
        <div class="repositorio-info">
            <strong class="repositorio-titulo" title="<?= e($a['titulo']) ?>"><?= e($a['titulo']) ?></strong>
            <small class="texto-suave">
                <?= e(repositorio_formato_tamano((int) $a['tamano'])) ?>
                <?php if ($a['tipo'] === 'imagen'): ?> · <?= (int) $a['ancho'] ?>×<?= (int) $a['alto'] ?> px<?php endif; ?>
                · <?= e(date('d/m/Y', strtotime((string) $a['fecha_creacion']))) ?>
            </small>
            <?php if ($a['descripcion'] !== ''): ?><small><?= e($a['descripcion']) ?></small><?php endif; ?>
            <div class="repositorio-acciones">
                <button type="button" class="boton boton-secundario boton-chico" data-copiar="<?= e($absoluta) ?>">Copiar enlace</button>
                <a class="boton boton-secundario boton-chico" href="<?= e(url('archivo.php?id=' . (int) $a['id'] . '&descargar=1')) ?>"><?= icono('descargar') ?></a>
            </div>
            <?php if ($puedeSubir || $puedeEliminar): ?>
            <details class="repositorio-detalle">
                <summary>Detalles</summary>
                <dl class="ficha">
                    <dt>Original</dt><dd><?= e($a['nombre_original']) ?></dd>
                    <dt>Tipo</dt><dd><code><?= e($a['mime']) ?></code></dd>
                    <dt>Subió</dt><dd><?= e($a['usuario_nombre'] ?? '—') ?></dd>
                    <dt>Enlace</dt><dd><code class="repositorio-enlace"><?= e($absoluta) ?></code></dd>
                </dl>
                <?php if ($puedeSubir): ?>
                <form method="post" action="<?= e(url('auth/archivos.php')) ?>" class="formulario">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="editar">
                    <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                    <input type="hidden" name="volver" value="<?= e($volver) ?>">
                    <?= campo('titulo', 'Título', 'text', (string) $a['titulo'], ['id' => 'titulo_' . (int) $a['id'], 'required' => true, 'maxlength' => 150]) ?>
                    <div class="campo">
                        <label for="descripcion_<?= (int) $a['id'] ?>">Descripción</label>
                        <textarea id="descripcion_<?= (int) $a['id'] ?>" name="descripcion" rows="2" maxlength="500"><?= e($a['descripcion']) ?></textarea>
                    </div>
                    <button type="submit" class="boton boton-chico">Guardar</button>
                </form>
                <?php endif; ?>
                <?php if ($puedeEliminar): ?>
                <form method="post" action="<?= e(url('auth/archivos.php')) ?>" data-confirmar="¿Eliminar «<?= e($a['titulo']) ?>»? Los enlaces que lo usen dejarán de funcionar.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                    <input type="hidden" name="volver" value="<?= e($volver) ?>">
                    <button type="submit" class="boton boton-peligro boton-chico">Eliminar</button>
                </form>
                <?php endif; ?>
            </details>
            <?php endif; ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?= paginacion_html($pagina, $resultado['total'], $porPagina, 'admin/archivos.php', $parametros) ?>
<?php
pagina_fin();
