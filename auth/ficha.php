<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
 * Ficha del motoclub por su Administrador de Club (club.editar): solo SU club
 * (sale de la sesión, nunca del formulario). Capítulos y fotos se buscan por
 * id Y club: un id de otro club se trata como inexistente.
 */

const ACCIONES_FICHA = ['guardar', 'liga', 'capitulo_agregar', 'capitulo_eliminar', 'fotos_subir', 'foto_eliminar'];

post_exigir('app/ficha.php');
$accion = validar_enum($_POST['accion'] ?? null, ACCIONES_FICHA);
if ($accion === null) {
    flash('error', 'Acción no válida.');
    redirigir('app/ficha.php');
}
$actor = Auth::requirePermiso('club.editar');
$club = motoclub_de_usuario((int) $actor['id']);
$motivo = motoclub_ficha_puede_editar($club);
if ($motivo !== null) {
    auditoria_registrar('accion_rechazada', 'motoclubs', $club !== null ? (int) $club['id'] : null, null, ['accion' => 'ficha_' . $accion, 'motivo' => $motivo]);
    flash('error', $motivo);
    redirigir('app/ficha.php');
}
$clubId = (int) $club['id'];

switch ($accion) {
    case 'guardar':
        $entrada = $_POST;
        $entrada['nombre'] = $club['nombre'];   // el nombre no se cambia desde aquí
        [$general, $error] = motoclub_validar($entrada, false);
        $ficha = null;
        if ($error === null) {
            [$ficha, $error] = motoclub_ficha_validar($_POST);
        }
        if ($error === null) {
            $error = motoclub_ficha_guardar($club, $actor, $general, $ficha,
                is_array($_FILES['logo'] ?? null) ? $_FILES['logo'] : null, validar_casilla($_POST['quitar_logo'] ?? null));
        }
        if ($error !== null) {
            // Se recuerda lo capturado (solo textos y claves de las listas) para no perderlo.
            $viejo = [];
            foreach (array_merge(['siglas', 'lema', 'descripcion', 'ciudad', 'estado', 'estado_otro', 'pais', 'anio_fundacion'], MOTOCLUB_FICHA_CAMPOS) as $c) {
                $valor = $_POST[$c] ?? '';
                $viejo[$c] = is_array($valor)
                    ? implode(',', array_filter($valor, static fn ($x): bool => is_string($x) && preg_match('/^[a-z_]{1,30}$/', $x) === 1))
                    : (is_string($valor) ? mb_substr($valor, 0, 3000) : '');
            }
            $viejo['acepta_prospectos'] = validar_casilla($_POST['acepta_prospectos'] ?? null) ? '1' : '0';
            $viejo['mostrar_mesa'] = validar_casilla($_POST['mostrar_mesa'] ?? null) ? '1' : '0';
            $_SESSION['_ficha_viejo'] = $viejo;
        }
        $exito = 'Ficha guardada.';
        break;
    case 'liga':
        $error = motoclub_cambiar_slug($clubId, $actor, post_texto('slug'));
        $exito = 'Liga actualizada. Comparte la nueva dirección o el nuevo QR.';
        break;
    case 'capitulo_agregar':
        $error = motoclub_capitulo_agregar($club, $actor, $_POST);
        $exito = 'Capítulo agregado.';
        break;
    case 'capitulo_eliminar':
        $id = validar_entero($_POST['id'] ?? null, 1);
        $error = $id === null ? 'El capítulo no existe en tu club.' : motoclub_capitulo_eliminar($club, $actor, $id);
        $exito = 'Capítulo quitado.';
        break;
    case 'fotos_subir':
        $r = motoclub_fotos_subir($club, $actor, repositorio_normalizar_files($_FILES['fotos'] ?? null), post_texto('titulo'));
        if ($r['subidas'] > 0 && $r['errores'] !== []) {
            flash('aviso', 'Se subieron ' . $r['subidas'] . ' foto(s). Con error: ' . implode(' · ', $r['errores']));
            redirigir('app/ficha.php');
        }
        $error = $r['errores'] !== [] ? implode(' · ', $r['errores']) : null;
        $exito = $r['subidas'] === 1 ? 'Foto agregada a la galería.' : $r['subidas'] . ' fotos agregadas a la galería.';
        break;
    default: // foto_eliminar
        $id = validar_entero($_POST['id'] ?? null, 1);
        $error = $id === null ? 'La foto no existe en tu club.' : motoclub_foto_eliminar($club, $actor, $id);
        $exito = 'Foto eliminada.';
}

if ($error !== null) {
    auditoria_registrar('accion_rechazada', 'motoclubs', $clubId, null, ['accion' => 'ficha_' . $accion, 'motivo' => mb_substr($error, 0, 300)]);
    flash('error', $error);
    redirigir('app/ficha.php');
}
flash('exito', $exito);
redirigir('app/ficha.php');
