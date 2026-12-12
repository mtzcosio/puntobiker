<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

Auth::requirePermiso('auditoria.ver');

// Filtros con validación de formato (los valores van en sentencias preparadas).
$filtros = [
    'usuario' => mb_substr(get_texto('usuario'), 0, 100),
    'accion' => preg_match('/^[a-z0-9_]{1,60}$/', get_texto('accion')) ? get_texto('accion') : '',
    'entidad' => preg_match('/^[a-z0-9_]{1,60}$/', get_texto('entidad')) ? get_texto('entidad') : '',
    'entidad_id' => preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', get_texto('entidad_id')) ? get_texto('entidad_id') : '',
    'desde' => validar_fecha(get_texto('desde')) ?? '',
    'hasta' => validar_fecha(get_texto('hasta')) ?? '',
];

// Exportación CSV (lectura: GET está bien). Requiere su propio permiso.
if (get_texto('exportar') === 'csv') {
    Auth::requirePermiso('auditoria.exportar');
    auditoria_registrar('auditoria_exportada', 'auditoria', null, null, array_filter($filtros));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="auditoria_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    auditoria_exportar_csv($filtros);
    exit;
}

$pagina = max(1, get_entero('p', 1));
$porPagina = 30;
$resultado = auditoria_listar($filtros, $pagina, $porPagina);
$acciones = auditoria_acciones();
$entidades = auditoria_entidades();
$parametros = array_filter($filtros, static fn ($v) => $v !== '');

pagina_inicio('Auditoría', ['zona' => 'admin', 'actual' => 'auditoria']);
?>
<form method="get" class="filtros" role="search">
    <div class="campo"><label for="f_usuario">Usuario</label><input id="f_usuario" type="search" name="usuario" value="<?= e($filtros['usuario']) ?>" placeholder="Nombre o correo" maxlength="100"></div>
    <div class="campo"><label for="f_accion">Acción</label>
        <select id="f_accion" name="accion"><option value="">Todas</option>
            <?php foreach ($acciones as $a): ?><option value="<?= e($a) ?>"<?= $filtros['accion'] === $a ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="campo"><label for="f_entidad">Entidad</label>
        <select id="f_entidad" name="entidad"><option value="">Todas</option>
            <?php foreach ($entidades as $en): ?><option value="<?= e($en) ?>"<?= $filtros['entidad'] === $en ? ' selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?>
        </select>
    </div>
    <?php if ($filtros['entidad_id'] !== ''): ?><input type="hidden" name="entidad_id" value="<?= e($filtros['entidad_id']) ?>"><?php endif; ?>
    <div class="campo"><label for="f_desde">Desde</label><input id="f_desde" type="date" name="desde" value="<?= e($filtros['desde']) ?>"></div>
    <div class="campo"><label for="f_hasta">Hasta</label><input id="f_hasta" type="date" name="hasta" value="<?= e($filtros['hasta']) ?>"></div>
    <div class="filtros-acciones">
        <button type="submit" class="boton">Filtrar</button>
        <a class="boton boton-secundario" href="<?= e(url('admin/auditoria.php')) ?>">Limpiar</a>
        <?php if (Auth::tienePermiso('auditoria.exportar')): ?>
            <a class="boton boton-secundario" href="<?= e(url('admin/auditoria.php') . '?' . http_build_query($parametros + ['exportar' => 'csv'])) ?>"><?= icono('descargar') ?> CSV</a>
        <?php endif; ?>
    </div>
</form>

<div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>Detalle</th></tr></thead>
        <tbody>
        <?php foreach ($resultado['filas'] as $a): ?>
            <tr>
                <td class="sin-salto"><?= e(date('d/m/Y H:i:s', strtotime((string) $a['fecha']))) ?></td>
                <td><?= e($a['usuario_email'] ?? '—') ?></td>
                <td><code><?= e($a['accion']) ?></code></td>
                <td><?= e($a['entidad']) ?><?= $a['entidad_id'] !== null ? ' #' . e($a['entidad_id']) : '' ?></td>
                <td>
                    <?php if ($a['datos_antes'] !== null || $a['datos_despues'] !== null): ?>
                    <details><summary>Ver</summary>
                        <?php if ($a['datos_antes'] !== null): ?><strong>Antes</strong><pre><?= e(json_encode(json_decode((string) $a['datos_antes'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre><?php endif; ?>
                        <?php if ($a['datos_despues'] !== null): ?><strong>Después</strong><pre><?= e(json_encode(json_decode((string) $a['datos_despues'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre><?php endif; ?>
                        <small class="texto-suave"><?= e(sesiones_describir_agente((string) $a['agente'])) ?></small>
                    </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$resultado['filas']): ?><tr><td colspan="5" class="texto-suave">Sin eventos con esos filtros.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?= paginacion_html($pagina, $resultado['total'], $porPagina, 'admin/auditoria.php', $parametros) ?>
<?php
pagina_fin();
