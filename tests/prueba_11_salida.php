<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Escape de salida, redirecciones internas, encabezados de correo y validación.

prueba('e() escapa HTML con comillas', function (): void {
    afirmar_igual('&lt;script&gt;&quot;&#039;&amp;', e('<script>"\'&'));
    afirmar_igual('', e(null));
    afirmar_igual('5', e(5));
    afirmar_igual("\u{FFFD}", e("\xC3\x28"[0]), 'UTF-8 inválido se sustituye');
});

prueba('Rutas internas válidas', function (): void {
    foreach (['index.php', 'admin/usuario.php?id=3', 'admin/auditoria.php?entidad=usuarios&entidad_id=5', 'app/index.php', 'login.php?volver=admin%2Findex.php'] as $r) {
        afirmar(ruta_interna_valida($r), $r);
    }
});

prueba('Redirecciones abiertas y rutas maliciosas se rechazan', function (): void {
    $malas = ['https://evil.example', '//evil.example', '/\\evil.example', '\\\\evil.example', 'javascript:alert(1)',
        '../config.php', 'admin/../../x.php', "admin/index.php\r\nSet-Cookie: x=1", '%2F%2Fevil.example', 'http:evil.example',
        '/admin/index.php', 'admin//index.php', ' index.php', 'admin/index.php?x=<script>', 'data:text/html,x', "index.php\0", '',
        'admin/index.php#frag', str_repeat('a', 400) . '.php'];
    foreach ($malas as $m) {
        afirmar(!ruta_interna_valida($m), 'debió rechazar: ' . var_export($m, true));
    }
});

prueba('volver_seguro() cae al valor por defecto', function (): void {
    afirmar_igual('app/index.php', volver_seguro('https://evil.example', 'app/index.php'));
    afirmar_igual('app/index.php', volver_seguro(['x'], 'app/index.php'));
    afirmar_igual('admin/roles.php', volver_seguro('admin/roles.php', 'app/index.php'));
});

prueba('Encabezados de correo sin saltos de línea', function (): void {
    $limpio = correo_limpiar_cabecera("Asunto\r\nBcc: victima@ejemplo.test");
    afirmar(!str_contains($limpio, "\n") && !str_contains($limpio, "\r"));
    afirmar(!str_contains(smtp_codificar_cabecera("Hola\nBcc: x"), "\n"));
    afirmar_igual(null, validar_email("a@b.mx\r\nBcc: c@d.mx"), 'correo con salto');
});

prueba('Validación de campos y listas blancas', function (): void {
    afirmar_igual('ana@correo.mx', validar_email(' Ana@Correo.MX '));
    afirmar_igual(null, validar_email('no-es-correo'));
    afirmar_igual('José Pérez', validar_nombre('  José   Pérez '));
    afirmar_igual(null, validar_nombre('<b>x</b>'));
    afirmar_igual('activo', validar_enum('activo', DATOS_ESTATUS_USUARIO));
    afirmar_igual(null, validar_enum('admin', DATOS_ESTATUS_USUARIO));
    afirmar_igual(null, validar_enum(['activo'], DATOS_ESTATUS_USUARIO));
    afirmar_igual(7, validar_entero('7', 1, 10));
    afirmar_igual(null, validar_entero('7abc'));
    afirmar_igual(null, validar_entero('0', 1));
    afirmar_igual('#aa00ff', validar_color('#AA00FF'));
    afirmar_igual(null, validar_color('red;}body{x'));
    afirmar_igual(null, validar_fecha('2026-02-30'));
});

prueba_bd('Orden dinámico solo desde lista blanca (sin inyección)', function (): void {
    $r = datos_usuarios_listar(['orden' => 'nombre; DROP TABLE usuarios', 'dir' => 'asc; --'], 1, 5);
    afirmar(is_array($r['filas']));
    afirmar((int) db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'usuarios'")->fetchColumn() === 1);
    $r = datos_usuarios_listar(['q' => "' OR '1'='1"], 1, 5);
    afirmar_igual(0, $r['total'], 'búsqueda con comillas no escapa del LIKE');
});

prueba_bd('La auditoría nunca guarda secretos', function (): void {
    $datos = ['email' => 'a@b.mx', 'password' => 'x', 'contrasena_nueva' => 'y', 'token' => 'z', 'totp_secreto' => 's',
        'smtp' => ['smtp.contrasena' => 'w', 'host' => 'h'], 'codigo' => '123456'];
    $limpio = auditoria_limpiar_datos($datos);
    $json = json_encode($limpio);
    foreach (['"x"', '"y"', '"z"', '"s"', '"w"', '123456'] as $secreto) {
        afirmar(!str_contains($json, $secreto), 'se filtró ' . $secreto);
    }
    afirmar_igual('a@b.mx', $limpio['email']);
    afirmar_igual('h', $limpio['smtp']['host']);
    auditoria_registrar('prueba_secreto', 'pruebas', 1, null, $datos, null);
    $fila = db()->query("SELECT datos_despues, ip_hash FROM auditoria WHERE accion = 'prueba_secreto'")->fetch();
    afirmar(!str_contains((string) $fila['datos_despues'], '123456'));
});
