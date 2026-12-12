<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// CSRF: token por sesión, comparación en tiempo constante, campo y encabezado.

prueba('El token tiene 32 bytes (64 hex) y es estable en la sesión', function (): void {
    unset($_SESSION['_csrf']);
    $t = csrf_token();
    afirmar((bool) preg_match('/^[a-f0-9]{64}$/', $t), 'formato del token');
    afirmar_igual($t, csrf_token(), 'debe ser el mismo en la sesión');
});

prueba('Token válido se acepta', function (): void {
    afirmar(csrf_verificar(csrf_token()));
});

prueba('Token inválido, vacío o ausente se rechaza', function (): void {
    $t = csrf_token();
    afirmar(!csrf_verificar(null), 'null');
    afirmar(!csrf_verificar(''), 'vacío');
    afirmar(!csrf_verificar(str_repeat('a', 64)), 'otro token');
    afirmar(!csrf_verificar(substr($t, 0, 63)), 'truncado');
    afirmar(!csrf_verificar($t . 'x'), 'con sufijo');
});

prueba('Sin token en la sesión nada es válido', function (): void {
    $guardado = $_SESSION['_csrf'] ?? null;
    unset($_SESSION['_csrf']);
    afirmar(!csrf_verificar(''), 'vacío contra vacío');
    afirmar(!csrf_verificar('cualquiera'));
    $_SESSION['_csrf'] = $guardado;
});

prueba('Se renueva (al iniciar sesión) y el anterior deja de servir', function (): void {
    $viejo = csrf_token();
    csrf_renovar();
    afirmar($viejo !== csrf_token());
    afirmar(!csrf_verificar($viejo));
});

prueba('csrf_campo() genera el campo oculto con el token', function (): void {
    afirmar_igual('<input type="hidden" name="_csrf" value="' . csrf_token() . '">', csrf_campo());
});

prueba('Se lee del POST o del encabezado X-CSRF-Token (fetch)', function (): void {
    $_POST = ['_csrf' => 'desde-post'];
    afirmar_igual('desde-post', csrf_desde_peticion());
    $_POST = [];
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'desde-encabezado';
    afirmar_igual('desde-encabezado', csrf_desde_peticion());
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    $_POST = ['_csrf' => ['arreglo']];
    afirmar_igual(null, csrf_desde_peticion(), 'un arreglo no es token');
    $_POST = [];
});
