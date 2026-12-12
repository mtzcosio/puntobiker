<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Plantillas de correo administrables: variables, datos de ejemplo,
// plantillas de sistema protegidas y nuevas plantillas creadas por el admin.

prueba('Variables: se normalizan, portal siempre está y se rechazan nombres inválidos', function (): void {
    afirmar_igual('nombre, enlace, portal', correo_variables_normalizar(' Nombre , enlace,, '));
    afirmar_igual('portal', correo_variables_normalizar(''));
    afirmar_igual('club_nombre, portal', correo_variables_normalizar('club_nombre, portal'));
    afirmar_igual(null, correo_variables_normalizar('nombre, 1club'), 'empieza con número');
    afirmar_igual(null, correo_variables_normalizar('nombre, con espacio'), 'espacio');
    afirmar_igual(null, correo_variables_normalizar('club2'), 'números: correo_renderizar no los reconoce');
    afirmar_igual(null, correo_variables_normalizar('<b>'), 'html');
    $muchas = implode(',', array_map(static fn ($i) => 'v' . str_repeat('a', $i), range(1, CORREO_MAX_VARIABLES)));
    afirmar_igual(null, correo_variables_normalizar($muchas), 'demasiadas (con portal pasan del máximo)');
    afirmar_igual(['nombre', 'enlace'], correo_variables_lista('nombre, enlace, 9malo'));
});

prueba('Variables usadas: detecta {{var}} y la forma codificada que deja el sanitizador', function (): void {
    $usadas = correo_variables_usadas('Hola {{ nombre }}', sanitizar_html('<a href="{{enlace}}">x</a> {{portal}}'));
    sort($usadas);
    afirmar_igual(['enlace', 'nombre', 'portal'], $usadas);
});

prueba_bd('Datos de ejemplo: uno por variable declarada; enlaces con URL absoluta del portal', function (): void {
    $datos = correo_datos_ejemplo(['variables' => 'nombre, enlace, fecha, club_nombre, portal']);
    afirmar_igual('Juan Pérez', $datos['nombre']);
    afirmar(str_starts_with($datos['enlace'], 'http'), 'enlace absoluto');
    afirmar((bool) preg_match('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $datos['fecha']), 'fecha');
    afirmar_igual('[club_nombre]', $datos['club_nombre']);
    afirmar_igual(configuracion_valor('portal.nombre', 'Puntobiker'), $datos['portal']);
});

prueba_bd('Migración 009: columnas documentadas y las cuatro plantillas de sistema descritas', function (): void {
    $columnas = db()->query('SHOW FULL COLUMNS FROM plantillas_correo')->fetchAll();
    $porNombre = array_column($columnas, null, 'Field');
    afirmar(isset($porNombre['descripcion'], $porNombre['sistema']), 'columnas nuevas');
    afirmar($porNombre['sistema']['Comment'] !== '' && $porNombre['descripcion']['Comment'] !== '', 'comentarios');
    $filas = db()->query("SELECT clave, sistema, descripcion FROM plantillas_correo WHERE clave IN ('verificacion','recuperacion','contrasena_cambiada','nuevo_inicio')")->fetchAll();
    afirmar_igual(4, count($filas));
    foreach ($filas as $f) {
        afirmar_igual(1, (int) $f['sistema'], $f['clave']);
        afirmar($f['descripcion'] !== '', 'descripción de ' . $f['clave']);
    }
    // Idempotente: aplicarla otra vez no falla ni pisa una descripción editada.
    db()->exec("UPDATE plantillas_correo SET descripcion = 'Editada' WHERE clave = 'recuperacion'");
    $migracion = require RAIZ . '/database/migrate_009_plantillas.php';
    $migracion(db());
    afirmar_igual('Editada', datos_plantilla('recuperacion')['descripcion']);
});

prueba_bd('Plantilla nueva: se crea, se envía por clave y al eliminarla su clave queda reservada', function (): void {
    afirmar(!correo_plantilla_clave_ocupada('bienvenida_club'), 'libre al inicio');
    db()->prepare('INSERT INTO plantillas_correo (clave, nombre, descripcion, sistema, asunto, cuerpo_html, variables) VALUES (?, ?, ?, 0, ?, ?, ?)')
        ->execute(['bienvenida_club', 'Bienvenida al club', 'Al aceptar a un integrante', 'Bienvenido a {{club}}', sanitizar_html('<p>Hola {{nombre}}, <a href="{{enlace}}">entra</a></p>'), 'nombre, club, enlace, portal']);
    $fila = datos_plantilla('bienvenida_club');
    afirmar($fila !== null, 'creada');
    $ejemplo = correo_datos_ejemplo($fila);
    afirmar_igual('Bienvenido a ' . CORREO_EJEMPLOS['club'], correo_renderizar($fila['asunto'], $ejemplo, false));
    afirmar(str_contains(correo_cuerpo_html($fila['cuerpo_html'], $ejemplo), 'href="' . e($ejemplo['enlace']) . '"'), 'enlace sustituido');

    db()->exec("UPDATE plantillas_correo SET eliminado = 1 WHERE clave = 'bienvenida_club'");
    afirmar_igual(null, datos_plantilla('bienvenida_club'), 'eliminada no se usa');
    afirmar(correo_plantilla_clave_ocupada('bienvenida_club'), 'la clave sigue reservada');
    afirmar_igual(false, correo_enviar_plantilla('bienvenida_club', 'a@ejemplo.test', []), 'no se envía');
    db()->exec("DELETE FROM plantillas_correo WHERE clave = 'bienvenida_club'");
});

prueba('Endpoint: sistema protegido, CSRF/permiso primero y variables no declaradas rechazadas', function (): void {
    $codigo = (string) file_get_contents(RAIZ . '/auth/configuracion.php');
    afirmar(strpos($codigo, "post_exigir(") < strpos($codigo, "Auth::requirePermiso('configuracion.editar')"), 'CSRF antes del permiso');
    afirmar(str_contains($codigo, "['crear', 'editar', 'probar', 'eliminar']"), 'acciones en lista blanca');
    afirmar(str_contains($codigo, 'WHERE id = ? AND sistema = 0 AND eliminado = 0'), 'el DELETE lógico excluye las de sistema también en SQL');
    afirmar(str_contains($codigo, "\$esSistema ? (string) \$plantilla['variables']"), 'las de sistema conservan sus variables');
    afirmar(str_contains($codigo, 'correo_variables_usadas($asunto, $cuerpo)'), 'valida variables usadas');
    afirmar(!str_contains($codigo, 'UPDATE plantillas_correo SET clave'), 'la clave nunca se edita');
});
