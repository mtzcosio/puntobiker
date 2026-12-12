<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/configuracion.php');

const SECCIONES_CONFIGURACION = ['identidad', 'contacto', 'smtp', 'smtp_prueba', 'plantilla'];

$seccion = validar_enum($_POST['seccion'] ?? null, SECCIONES_CONFIGURACION);
if ($seccion === null) {
    flash('error', 'Sección no válida.');
    redirigir('admin/configuracion.php');
}
$actor = Auth::requirePermiso('configuracion.editar');
$actorId = (int) $actor['id'];
$regreso = 'admin/configuracion.php?seccion=' . ($seccion === 'smtp_prueba' ? 'smtp' : $seccion);

/** Guarda varias claves y audita solo las que cambiaron (sin valores sensibles). */
$guardarVarias = static function (array $valores) use ($actorId): void {
    $actual = configuracion_activa();
    $antes = [];
    $despues = [];
    foreach ($valores as $clave => $valor) {
        if (($actual[$clave] ?? null) !== $valor) {
            $antes[$clave] = $actual[$clave] ?? null;
            $despues[$clave] = $valor;
            configuracion_guardar($clave, $valor, $actorId);
        }
    }
    if ($despues) {
        auditoria_registrar('configuracion_cambiada', 'configuracion', null, $antes, $despues);
    }
};

switch ($seccion) {
    case 'identidad':
        // Identidad y tema se guardan juntos: si algo es inválido no se guarda nada.
        $nombre = validar_linea(post_texto('portal_nombre'), 2, 80);
        $primario = validar_color(post_texto('tema_color_primario'));
        $acento = validar_color(post_texto('tema_color_acento'));
        $modo = validar_enum($_POST['tema_modo'] ?? null, ['auto', 'claro', 'oscuro']);
        // Portada: 0 = ilustración; si no, debe ser una imagen vigente del repositorio.
        $portadaId = validar_entero($_POST['portal_portada'] ?? '0', 0) ?? -1;
        $portadaValida = $portadaId === 0 || (($f = repositorio_obtener($portadaId)) !== null && $f['tipo'] === 'imagen');
        $error = match (true) {
            !$portadaValida => 'La imagen de portada no existe en el repositorio.',
            $nombre === null => 'El nombre del portal debe tener entre 2 y 80 caracteres.',
            $primario === null || $acento === null => 'Colores inválidos.',
            $modo === null => 'Modo de tema inválido.',
            default => null,
        };
        if ($error !== null) {
            flash('error', $error);
            redirigir($regreso);
        }
        $valores = [
            'portal.nombre' => $nombre,
            'portal.registro_abierto' => validar_casilla($_POST['portal_registro_abierto'] ?? null) ? '1' : '0',
            'tema.color_primario' => $primario,
            'tema.color_acento' => $acento,
            'tema.modo' => $modo,
            'portal.portada' => $portadaId === 0 ? '' : (string) $portadaId,
        ];
        $logoAnterior = configuracion_valor('portal.logo');
        if (validar_casilla($_POST['quitar_logo'] ?? null)) {
            $valores['portal.logo'] = '';
        } elseif (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $resultado = archivo_guardar_subida($_FILES['logo']);
            if (!$resultado['ok']) {
                flash('error', 'Logo: ' . $resultado['error']);
                redirigir($regreso);
            }
            $valores['portal.logo'] = $resultado['nombre'];
        }
        $faviconAnterior = configuracion_valor('portal.favicon');
        if (validar_casilla($_POST['quitar_favicon'] ?? null)) {
            $valores['portal.favicon'] = '';
        } elseif (isset($_FILES['favicon']) && ($_FILES['favicon']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $resultado = archivo_guardar_favicon($_FILES['favicon']);
            if (!$resultado['ok']) {
                // No dejar huérfano el logo que se acaba de subir en este mismo envío.
                if (($valores['portal.logo'] ?? '') !== '') {
                    archivo_borrar($valores['portal.logo']);
                }
                flash('error', 'Favicon: ' . $resultado['error']);
                redirigir($regreso);
            }
            $valores['portal.favicon'] = $resultado['nombre'];
        }
        $guardarVarias($valores);
        foreach (['portal.logo' => $logoAnterior, 'portal.favicon' => $faviconAnterior] as $clave => $anterior) {
            if (isset($valores[$clave]) && $anterior !== '' && $anterior !== $valores[$clave]) {
                archivo_borrar($anterior);
            }
        }
        flash('exito', 'Identidad y tema guardados.');
        break;

    case 'contacto':
        $entrada = [];
        foreach (array_merge(['correo', 'telefono', 'whatsapp', 'whatsapp_mensaje', 'horario', 'domicilio', 'mapa_url'], array_keys(CONTACTO_REDES)) as $campo) {
            $entrada[$campo] = post_texto('contacto_' . $campo);
            if (strlen($entrada[$campo]) > 1000) {
                flash('error', 'Uno de los campos es demasiado largo.');
                redirigir($regreso);
            }
        }
        $r = contacto_validar($entrada);
        if (!$r['ok']) {
            flash('error', $r['error']);
            redirigir($regreso);
        }
        $guardarVarias($r['valores']);
        flash('exito', 'Información de contacto guardada.');
        break;

    case 'smtp':
        $host = post_texto('smtp_host');
        $hostValido = $host === '' ? '' : validar_host($host);
        $puerto = validar_entero($_POST['smtp_puerto'] ?? null, 1, 65535);
        $seguridad = validar_enum($_POST['smtp_seguridad'] ?? null, ['tls', 'ssl', 'ninguna']);
        $usuario = validar_linea(post_texto('smtp_usuario'), 0, 190);
        $remitente = post_texto('smtp_remitente');
        $remitenteValido = $remitente === '' ? '' : validar_email($remitente);
        $remitenteNombre = validar_linea(post_texto('smtp_remitente_nombre'), 0, 80);
        $error = match (true) {
            $hostValido === null => 'Servidor SMTP inválido.',
            $puerto === null => 'Puerto inválido.',
            $seguridad === null => 'Tipo de seguridad inválido.',
            $usuario === null => 'Usuario SMTP inválido.',
            $remitenteValido === null => 'Correo remitente inválido.',
            $remitenteNombre === null => 'Nombre del remitente inválido.',
            default => null,
        };
        if ($error !== null) {
            flash('error', $error);
            redirigir($regreso);
        }
        $nuevaContrasena = post_crudo('smtp_contrasena');
        if ($nuevaContrasena !== '' && !cifrado_disponible()) {
            flash('error', 'Falta APP_CLAVE: no se puede guardar la contraseña SMTP de forma segura.');
            redirigir($regreso);
        }
        $guardarVarias([
            'smtp.host' => $hostValido,
            'smtp.puerto' => (string) $puerto,
            'smtp.seguridad' => $seguridad,
            'smtp.usuario' => $usuario,
            'smtp.remitente' => $remitenteValido,
            'smtp.remitente_nombre' => $remitenteNombre,
        ]);
        // El secreto nunca se muestra: solo se reemplaza si se escribe uno nuevo.
        if ($nuevaContrasena !== '') {
            configuracion_guardar('smtp.contrasena', $nuevaContrasena, $actorId);
            auditoria_registrar('configuracion_cambiada', 'configuracion', 'smtp.contrasena', null, ['smtp.contrasena' => 'reemplazada']);
        } elseif (validar_casilla($_POST['smtp_borrar_contrasena'] ?? null)) {
            configuracion_guardar('smtp.contrasena', '', $actorId);
            auditoria_registrar('configuracion_cambiada', 'configuracion', 'smtp.contrasena', null, ['smtp.contrasena' => 'borrada']);
        }
        flash('exito', 'Configuración SMTP guardada.');
        break;

    case 'smtp_prueba':
        if (!correo_smtp_configurado()) {
            flash('error', 'Primero configura el servidor y el remitente SMTP.');
            redirigir($regreso);
        }
        $ok = correo_enviar((string) $actor['email'], 'Correo de prueba de ' . configuracion_valor('portal.nombre', 'Puntobiker'),
            '<p>Si lees esto, la configuración SMTP funciona y los correos del portal ya salen con su diseño.</p><p>Enviado el <strong>' . e(date('d/m/Y H:i')) . '</strong>.</p>', 'Prueba de SMTP');
        auditoria_registrar('smtp_prueba', 'configuracion', null, null, ['resultado' => $ok ? 'enviado' : 'fallido']);
        flash($ok ? 'exito' : 'error', $ok ? 'Correo de prueba enviado a ' . $actor['email'] . '.' : 'No se pudo enviar. Revisa los datos y el log del servidor.');
        break;

    case 'plantilla':
        $regreso = 'admin/configuracion.php?seccion=plantillas';
        $accion = validar_enum($_POST['accion'] ?? null, ['crear', 'editar', 'probar', 'eliminar']) ?? 'editar';
        $clave = post_texto('clave');
        $plantilla = $accion === 'crear' ? null : datos_plantilla($clave);
        if ($accion !== 'crear' && $plantilla === null) {
            flash('error', 'La plantilla no existe.');
            redirigir($regreso);
        }

        if ($accion === 'probar') {
            if (!correo_smtp_configurado()) {
                flash('error', 'Primero configura el servidor y el remitente SMTP.');
                redirigir($regreso);
            }
            $ok = correo_enviar_plantilla((string) $plantilla['clave'], (string) $actor['email'], correo_datos_ejemplo($plantilla));
            auditoria_registrar('plantilla_probada', 'plantillas_correo', (int) $plantilla['id'], null, ['resultado' => $ok ? 'enviado' : 'fallido']);
            flash($ok ? 'exito' : 'error', $ok
                ? 'Se envió «' . $plantilla['nombre'] . '» con datos de ejemplo a ' . $actor['email'] . '.'
                : 'No se pudo enviar. Revisa la configuración SMTP y el log del servidor.');
            redirigir(volver_seguro(post_texto('volver'), $regreso));
        }

        if ($accion === 'eliminar') {
            if ((int) $plantilla['sistema'] === 1) {
                flash('error', 'Las plantillas de sistema no se eliminan: el portal las usa.');
                redirigir($regreso);
            }
            db()->prepare('UPDATE plantillas_correo SET eliminado = 1, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND sistema = 0 AND eliminado = 0')
                ->execute([$actorId, $plantilla['id']]);
            auditoria_registrar('plantilla_eliminada', 'plantillas_correo', (int) $plantilla['id'],
                ['clave' => $plantilla['clave'], 'nombre' => $plantilla['nombre']], null);
            flash('exito', 'Plantilla «' . $plantilla['nombre'] . '» eliminada.');
            redirigir($regreso);
        }

        // crear | editar
        $esSistema = $plantilla !== null && (int) $plantilla['sistema'] === 1;
        $volverForm = $accion === 'crear'
            ? $regreso . '&vista=nueva'
            : $regreso . '&vista=editar&plantilla=' . rawurlencode((string) $plantilla['clave']);
        $cuerpoCrudo = post_crudo('cuerpo_html');
        $fallar = static function (string $mensaje) use ($volverForm, $cuerpoCrudo): never {
            // Lo escrito se conserva para corregirlo sin volver a capturarlo.
            $_SESSION['_plantilla_borrador'] = [
                'clave' => mb_substr(post_texto('clave'), 0, 60),
                'nombre' => mb_substr(post_texto('nombre'), 0, 120),
                'descripcion' => mb_substr(post_texto('descripcion'), 0, 255),
                'variables' => mb_substr(post_texto('variables'), 0, 255),
                'asunto' => mb_substr(post_texto('asunto'), 0, 200),
                'cuerpo_html' => mb_substr($cuerpoCrudo, 0, CORREO_MAX_CUERPO),
            ];
            flash('error', $mensaje);
            redirigir($volverForm);
        };

        if ($accion === 'crear') {
            $clave = strtolower(trim($clave));
            if (!preg_match(CORREO_PLANTILLA_CLAVE, $clave)) {
                $fallar('La clave debe tener de 3 a 60 caracteres: minúsculas, números y guion bajo, empezando con letra.');
            }
            if (correo_plantilla_clave_ocupada($clave)) {
                $fallar('Ya existe (o existió) una plantilla con la clave «' . $clave . '». Usa otra.');
            }
        }
        $nombre = validar_linea(post_texto('nombre'), 3, 120);
        $descripcion = validar_linea(post_texto('descripcion'), 0, 255);
        $asunto = validar_linea(post_texto('asunto'), 3, 200);
        $variables = $esSistema ? (string) $plantilla['variables'] : correo_variables_normalizar(post_texto('variables'));
        $cuerpo = sanitizar_html($cuerpoCrudo);
        $error = match (true) {
            $nombre === null => 'El nombre debe tener entre 3 y 120 caracteres.',
            $descripcion === null => '«Para qué se usa» admite hasta 255 caracteres en una sola línea.',
            $variables === null => 'Variables inválidas: usa nombres en minúsculas (letras y guion bajo) separados por coma, máximo ' . CORREO_MAX_VARIABLES . '.',
            $asunto === null => 'El asunto debe tener entre 3 y 200 caracteres.',
            trim(strip_tags($cuerpo)) === '' => 'El cuerpo está vacío (o solo tenía etiquetas no permitidas).',
            mb_strlen($cuerpo) > CORREO_MAX_CUERPO => 'El cuerpo es demasiado largo.',
            default => null,
        };
        if ($error !== null) {
            $fallar($error);
        }
        $sinDeclarar = array_diff(correo_variables_usadas($asunto, $cuerpo), correo_variables_lista($variables), ['portal']);
        if ($sinDeclarar) {
            $fallar('El texto usa variables que no están disponibles: ' . implode(', ', array_map(static fn ($v) => '{{' . $v . '}}', $sinDeclarar))
                . ($esSistema ? '. En las plantillas de sistema solo puedes usar las que proporciona el portal.' : '. Agrégalas a «Variables» o quítalas del texto.'));
        }

        if ($accion === 'crear') {
            db()->prepare('INSERT INTO plantillas_correo (clave, nombre, descripcion, sistema, asunto, cuerpo_html, variables, usuario_creacion) VALUES (?, ?, ?, 0, ?, ?, ?, ?)')
                ->execute([$clave, $nombre, $descripcion, $asunto, $cuerpo, $variables, $actorId]);
            $id = (int) db()->lastInsertId();
            auditoria_registrar('plantilla_creada', 'plantillas_correo', $id, null,
                ['clave' => $clave, 'nombre' => $nombre, 'asunto' => $asunto, 'variables' => $variables]);
            flash('exito', 'Plantilla «' . $nombre . '» creada. El código la envía con correo_enviar_plantilla(\'' . $clave . '\', …).');
            redirigir($regreso . '&vista=ver&plantilla=' . rawurlencode($clave));
        }

        db()->prepare('UPDATE plantillas_correo SET nombre = ?, descripcion = ?, asunto = ?, cuerpo_html = ?, variables = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
            ->execute([$nombre, $descripcion, $asunto, $cuerpo, $variables, $actorId, $plantilla['id']]);
        auditoria_registrar('plantilla_cambiada', 'plantillas_correo', (int) $plantilla['id'],
            ['nombre' => $plantilla['nombre'], 'descripcion' => $plantilla['descripcion'], 'asunto' => $plantilla['asunto'], 'variables' => $plantilla['variables'], 'cuerpo' => $plantilla['cuerpo_html']],
            ['nombre' => $nombre, 'descripcion' => $descripcion, 'asunto' => $asunto, 'variables' => $variables, 'cuerpo' => $cuerpo]);
        flash('exito', 'Plantilla guardada (el HTML se limpió con la lista blanca).');
        redirigir($regreso . '&vista=ver&plantilla=' . rawurlencode((string) $plantilla['clave']));
}

redirigir($regreso);
