<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('registro.php');

if (configuracion_valor('portal.registro_abierto', '1') !== '1') {
    flash('info', 'El registro público está cerrado.');
    redirigir('login.php');
}

$nombre = validar_nombre(post_texto('nombre'));
$email = validar_email(post_texto('email'));
$contrasena = post_crudo('contrasena');
formulario_recordar(['nombre' => post_texto('nombre'), 'email' => post_texto('email')]);

if (limite_bloqueado('registro')) {
    flash('error', 'Demasiados intentos. Espera ' . LIMITE_VENTANA_MINUTOS . ' minutos e inténtalo de nuevo.');
    redirigir('registro.php');
}

$errores = [];
if ($nombre === null) {
    $errores[] = 'Escribe tu nombre (2 a 120 letras).';
}
if ($email === null) {
    $errores[] = 'Escribe un correo válido.';
}
$errorContrasena = contrasena_validar_politica($contrasena, (string) $email, (string) $nombre);
if ($errorContrasena !== null) {
    $errores[] = $errorContrasena;
} elseif (!hash_equals($contrasena, post_crudo('confirmar'))) {
    $errores[] = 'Las contraseñas no coinciden.';
}
// Documentos legales: aceptación obligatoria de las versiones vigentes (si hay publicadas).
if (legal_vigentes() !== []) {
    if (!validar_casilla($_POST['acepto_legales'] ?? null)) {
        $errores[] = 'Para crear tu cuenta debes aceptar los Términos y condiciones y el Aviso de privacidad.';
    } elseif (!legal_ids_siguen_vigentes(post_texto('legales_ids'))) {
        $errores[] = 'Los documentos legales se actualizaron mientras llenabas el formulario. Revísalos y acéptalos de nuevo.';
    }
}
if ($errores) {
    foreach ($errores as $error) {
        flash('error', $error);
    }
    redirigir('registro.php');
}

// Cada registro cuenta para el límite por IP (evita altas masivas).
limite_fallo('registro');
$mensaje = 'Si los datos son válidos, te enviamos un correo para confirmar tu cuenta. Revisa tu bandeja (y la de spam).';

$existente = datos_usuario_por_email((string) $email);
if (datos_email_existe((string) $email)) {
    // Misma respuesta exista o no. Si la cuenta sigue pendiente, se reenvía la verificación.
    if ($existente !== null && $existente['estatus'] === 'pendiente') {
        $token = tokens_crear((int) $existente['id'], 'verificacion_email');
        correo_enviar_plantilla('verificacion', (string) $existente['email'], [
            'nombre' => (string) $existente['nombre'],
            'enlace' => url_absoluta('verificar.php?token=' . $token),
        ]);
    } else {
        // Se gasta un tiempo comparable al de crear la cuenta.
        contrasena_hash($contrasena);
    }
    auditoria_registrar('registro_duplicado', 'usuarios', $existente['id'] ?? null, null, null, null);
    unset($_SESSION['_viejo']);
    flash('exito', $mensaje);
    redirigir('login.php');
}

$rol = datos_rol_por_clave('prospecto');
if ($rol === null) {
    throw new RuntimeException('No existe el rol prospecto. Ejecuta las migraciones.');
}
db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol_id, estatus, contrasena_cambiada_en, fecha_creacion) VALUES (?, ?, ?, ?, 'pendiente', NOW(), NOW())")
    ->execute([$nombre, $email, contrasena_hash($contrasena), $rol['id']]);
$id = (int) db()->lastInsertId();
db()->prepare('UPDATE usuarios SET usuario_creacion = ? WHERE id = ?')->execute([$id, $id]);
legal_registrar_aceptacion($id);   // evidencia: qué versión exacta aceptó y cuándo
auditoria_registrar('registro', 'usuarios', $id, null, ['nombre' => $nombre, 'email' => $email, 'rol' => 'prospecto'], $id);

$token = tokens_crear($id, 'verificacion_email');
correo_enviar_plantilla('verificacion', (string) $email, [
    'nombre' => (string) $nombre,
    'enlace' => url_absoluta('verificar.php?token=' . $token),
]);

unset($_SESSION['_viejo']);
flash('exito', $mensaje);
redirigir('login.php');
