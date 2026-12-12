<?php
declare(strict_types=1);

/*
 * Términos y condiciones y Aviso de privacidad, con historial de versiones.
 *
 * - Publicar = insertar la versión N+1 (tabla documentos_legales). Ninguna
 *   versión se edita ni se borra: la de número más alto es la vigente.
 * - El texto se escribe en un formato simple (# títulos, - listas, **negritas**)
 *   y se convierte a HTML ESCAPANDO todo primero: no admite HTML del usuario.
 * - Al registrarse, el usuario acepta las versiones vigentes y queda constancia
 *   en legales_aceptaciones (qué versión exacta, cuándo y desde qué IP con hash).
 */

/** tipo => [nombre, página pública] */
const LEGAL_TIPOS = [
    'terminos' => ['Términos y condiciones', 'terminos.php'],
    'privacidad' => ['Aviso de privacidad', 'privacidad.php'],
];

const LEGAL_MIN_CARACTERES = 200;
const LEGAL_MAX_BYTES = 200000;
/** Marcador de las plantillas: mientras quede alguno no se puede publicar. */
const LEGAL_MARCADOR = '[COMPLETAR';

function legal_existe(string $tipo): bool
{
    return isset(LEGAL_TIPOS[$tipo]);
}

function legal_nombre(string $tipo): string
{
    return LEGAL_TIPOS[$tipo][0] ?? '';
}

/** Versión vigente (la más reciente) o null si nunca se ha publicado. */
function legal_vigente(string $tipo): ?array
{
    $st = db()->prepare('SELECT * FROM documentos_legales WHERE tipo = ? ORDER BY version DESC LIMIT 1');
    $st->execute([$tipo]);
    return $st->fetch() ?: null;
}

function legal_version(string $tipo, int $version): ?array
{
    $st = db()->prepare('SELECT * FROM documentos_legales WHERE tipo = ? AND version = ?');
    $st->execute([$tipo, $version]);
    return $st->fetch() ?: null;
}

/** Todas las versiones (sin el contenido), de la más reciente a la más antigua, con quién publicó y cuántos aceptaron. */
function legal_historial(string $tipo): array
{
    $st = db()->prepare('SELECT d.id, d.tipo, d.version, d.titulo, d.resumen_cambios, d.fecha_creacion, u.nombre AS publico,
                                (SELECT COUNT(*) FROM legales_aceptaciones a WHERE a.documento_id = d.id) AS aceptaciones
                           FROM documentos_legales d LEFT JOIN usuarios u ON u.id = d.usuario_creacion
                          WHERE d.tipo = ? ORDER BY d.version DESC');
    $st->execute([$tipo]);
    return $st->fetchAll();
}

/** Normaliza saltos de línea y quita espacios sobrantes al final de cada línea. */
function legal_normalizar(string $texto): string
{
    $texto = str_replace(["\r\n", "\r"], "\n", $texto);
    $texto = preg_replace('/[ \t]+$/m', '', $texto) ?? '';
    return trim(preg_replace("/\n{3,}/", "\n\n", $texto) ?? '');
}

/**
 * Publica una versión nueva. Valida, toma el siguiente número dentro de una
 * transacción (FOR UPDATE evita dos versiones con el mismo número) e inserta.
 *
 * @return array{ok:bool,error?:string,id?:int,version?:int}
 */
function legal_publicar(string $tipo, string $titulo, string $contenido, string $resumen, int $actorId): array
{
    if (!legal_existe($tipo)) {
        return ['ok' => false, 'error' => 'Documento no válido.'];
    }
    $titulo = validar_linea($titulo, 3, 150);
    $resumen = validar_texto($resumen, 0, 500);
    $contenido = legal_normalizar($contenido);
    if ($titulo === null) {
        return ['ok' => false, 'error' => 'El título debe tener entre 3 y 150 caracteres en una línea.'];
    }
    if ($resumen === null) {
        return ['ok' => false, 'error' => 'El resumen de cambios admite hasta 500 caracteres.'];
    }
    if (!mb_check_encoding($contenido, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $contenido)) {
        return ['ok' => false, 'error' => 'El contenido tiene caracteres no válidos.'];
    }
    if (mb_strlen($contenido) < LEGAL_MIN_CARACTERES || strlen($contenido) > LEGAL_MAX_BYTES) {
        return ['ok' => false, 'error' => 'El contenido debe tener al menos ' . LEGAL_MIN_CARACTERES . ' caracteres (y no más de 200 KB).'];
    }
    if (str_contains($contenido, LEGAL_MARCADOR)) {
        return ['ok' => false, 'error' => 'Aún hay apartados marcados con «' . LEGAL_MARCADOR . ' …]». Complétalos o elimínalos antes de publicar.'];
    }
    $sha = hash('sha256', $titulo . "\n" . $contenido);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT version, sha256 FROM documentos_legales WHERE tipo = ? ORDER BY version DESC LIMIT 1 FOR UPDATE');
        $st->execute([$tipo]);
        $actual = $st->fetch();
        if ($actual && hash_equals((string) $actual['sha256'], $sha)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No hay cambios respecto a la versión vigente.'];
        }
        if ($actual && trim($resumen) === '') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Describe brevemente qué cambió (resumen de cambios).'];
        }
        $version = $actual ? (int) $actual['version'] + 1 : 1;
        $pdo->prepare('INSERT INTO documentos_legales (tipo, version, titulo, contenido, resumen_cambios, sha256, usuario_creacion) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$tipo, $version, $titulo, $contenido, trim($resumen), $sha, $actorId ?: null]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return ['ok' => true, 'id' => $id, 'version' => $version];
}

// ---------------------------------------------------------------------------
// Formato
// ---------------------------------------------------------------------------

/** Formato en línea sobre texto YA escapado: **negritas** y enlaces https. */
function legal_en_linea(string $escapado): string
{
    $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escapado) ?? $escapado;
    // El enlace termina en espacio o en una entidad escapada (" ' < >): lo que sigue queda como texto.
    return preg_replace_callback('~\bhttps://(?:(?!&quot;|&#039;|&lt;|&gt;)[^\s<])+~u', static function (array $m): string {
        $url = rtrim($m[0], '.,;:)!?');
        $resto = substr($m[0], strlen($url));
        return '<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $url . '</a>' . $resto;
    }, $html) ?? $html;
}

/**
 * Texto simple → HTML. Todo se escapa con e() ANTES de dar formato.
 *   # Título          ## Subtítulo
 *   - elemento        1. elemento numerado
 *   línea vacía = párrafo nuevo; **negritas**; https://enlaces automáticos
 */
function legal_a_html(string $texto): string
{
    $html = '';
    $parrafo = [];
    $lista = null;
    $cerrarParrafo = static function () use (&$parrafo, &$html): void {
        if ($parrafo) {
            $html .= '<p>' . implode('<br>', $parrafo) . "</p>\n";
            $parrafo = [];
        }
    };
    $cerrarLista = static function () use (&$lista, &$html): void {
        if ($lista !== null) {
            $html .= "</{$lista}>\n";
            $lista = null;
        }
    };
    foreach (explode("\n", legal_normalizar($texto)) as $linea) {
        $linea = trim($linea);
        if ($linea === '') {
            $cerrarParrafo();
            $cerrarLista();
        } elseif (preg_match('/^(#{1,3})\s+(.+)$/u', $linea, $m)) {
            $cerrarParrafo();
            $cerrarLista();
            $nivel = strlen($m[1]) === 1 ? 'h2' : 'h3';
            $html .= "<{$nivel}>" . legal_en_linea(e($m[2])) . "</{$nivel}>\n";
        } elseif (preg_match('/^(?:[-*•]\s+|(\d{1,3})[.)]\s+)(.+)$/u', $linea, $m)) {
            $cerrarParrafo();
            $tipo = $m[1] !== '' ? 'ol' : 'ul';
            if ($lista !== $tipo) {
                $cerrarLista();
                $html .= "<{$tipo}>\n";
                $lista = $tipo;
            }
            $html .= '<li>' . legal_en_linea(e($m[2])) . "</li>\n";
        } else {
            $cerrarLista();
            $parrafo[] = legal_en_linea(e($linea));
        }
    }
    $cerrarParrafo();
    $cerrarLista();
    return $html;
}

// ---------------------------------------------------------------------------
// Aceptación (registro)
// ---------------------------------------------------------------------------

/** Versiones vigentes publicadas: [tipo => fila]. */
function legal_vigentes(): array
{
    $vigentes = [];
    foreach (array_keys(LEGAL_TIPOS) as $tipo) {
        $fila = legal_vigente($tipo);
        if ($fila !== null) {
            $vigentes[$tipo] = $fila;
        }
    }
    return $vigentes;
}

/** Ids de las versiones vigentes, para el formulario (se comparan al enviarlo). */
function legal_ids_vigentes(): string
{
    return implode(',', array_map(static fn (array $f): int => (int) $f['id'], legal_vigentes()));
}

/** ¿Los ids que vio el usuario siguen siendo los vigentes? (no se publicó otra versión mientras llenaba el formulario) */
function legal_ids_siguen_vigentes(string $idsVistos): bool
{
    return hash_equals(legal_ids_vigentes(), $idsVistos);
}

/** Guarda que $usuarioId aceptó las versiones vigentes. */
function legal_registrar_aceptacion(int $usuarioId): void
{
    $ins = db()->prepare('INSERT IGNORE INTO legales_aceptaciones (usuario_id, documento_id, ip_hash) VALUES (?, ?, ?)');
    foreach (legal_vigentes() as $fila) {
        $ins->execute([$usuarioId, (int) $fila['id'], PHP_SAPI === 'cli' ? '' : ip_hash()]);
    }
}

/** Enlaces del pie a los documentos publicados: [[nombre, url]]. Resiste una BD caída. */
function legal_enlaces(): array
{
    try {
        return array_map(static fn (string $tipo): array => [LEGAL_TIPOS[$tipo][0], url(LEGAL_TIPOS[$tipo][1])], array_keys(legal_vigentes()));
    } catch (Throwable) {
        return [];
    }
}

// ---------------------------------------------------------------------------
// Página pública
// ---------------------------------------------------------------------------

/** Pinta terminos.php o privacidad.php (vigente, o ?version=N del historial). */
function legal_pagina(string $tipo): never
{
    $nombre = legal_nombre($tipo);
    $pedida = get_entero('version');
    $vigente = legal_vigente($tipo);
    $doc = $pedida > 0 ? legal_version($tipo, $pedida) : $vigente;
    if ($pedida > 0 && $doc === null) {
        pagina_error(404);
    }
    $historial = $vigente !== null ? legal_historial($tipo) : [];

    pagina_inicio($nombre, ['zona' => 'publica', 'privada' => Auth::user() !== null]);
    ?>
<article class="tarjeta legal">
    <?php if ($doc === null): ?>
        <h1><?= e($nombre) ?></h1>
        <p class="texto-suave">Este documento aún no se ha publicado.</p>
    <?php else: ?>
        <?php if ($vigente !== null && (int) $doc['id'] !== (int) $vigente['id']): ?>
            <?= aviso('aviso', 'Estás viendo la versión ' . $doc['version'] . ', que YA NO está vigente. La versión vigente es la ' . $vigente['version'] . '.') ?>
        <?php endif; ?>
        <h1><?= e($doc['titulo']) ?></h1>
        <p class="texto-suave">Versión <?= (int) $doc['version'] ?> · vigente desde el <?= e(date('d/m/Y', strtotime((string) $doc['fecha_creacion']))) ?></p>
        <div class="legal-contenido"><?= legal_a_html((string) $doc['contenido']) ?></div>
    <?php endif; ?>
    <?php if (count($historial) > 1): ?>
        <details class="legal-historial">
            <summary>Versiones anteriores</summary>
            <ul>
                <?php foreach ($historial as $h): ?>
                    <li><a href="<?= e(url(LEGAL_TIPOS[$tipo][1] . '?version=' . (int) $h['version'])) ?>">Versión <?= (int) $h['version'] ?></a>
                        · <?= e(date('d/m/Y', strtotime((string) $h['fecha_creacion']))) ?>
                        <?= (int) $h['id'] === (int) $vigente['id'] ? ' <strong>(vigente)</strong>' : '' ?>
                        <?php if ($h['resumen_cambios'] !== ''): ?><br><small class="texto-suave"><?= e($h['resumen_cambios']) ?></small><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</article>
<?php
    pagina_fin();
    exit;
}

// ---------------------------------------------------------------------------
// Plantillas iniciales (borradores para la versión 1)
// ---------------------------------------------------------------------------

/** Borrador inicial con los apartados habituales. NO es asesoría legal: debe revisarlo un abogado. */
function legal_plantilla(string $tipo): string
{
    $portal = portal_nombre();
    if ($tipo === 'privacidad') {
        return <<<TXT
# Aviso de privacidad integral

**[COMPLETAR: nombre o razón social del responsable]**, con domicilio en **[COMPLETAR: domicilio completo]**, es responsable del tratamiento de los datos personales que nos proporcione a través de {$portal}, conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP).

## Datos personales que recabamos
- Identificación y contacto: nombre, correo electrónico, teléfono.
- Datos del motoclub al que pertenece y su rol dentro de él.
- Datos de sus vehículos: [COMPLETAR: marca, modelo, placas, etc.]

## Datos personales sensibles
Para la ficha médica de emergencia recabamos datos de salud: [COMPLETAR: tipo de sangre, alergias, padecimientos, medicamentos, contacto de emergencia]. Estos datos son **sensibles**: solo se tratan con su consentimiento expreso y por escrito, y únicamente para atenderle en caso de emergencia.

## Finalidades
Finalidades primarias (necesarias para el servicio):
- Crear y administrar su cuenta.
- Gestionar su membresía en el motoclub.
- Contar con su información médica para atenderle en caso de emergencia en rutas y eventos.

Finalidades secundarias (puede negarse a ellas): [COMPLETAR: p. ej. envío de promociones o boletines]. Si no desea que sus datos se usen para estas finalidades, escríbanos a [COMPLETAR: correo de privacidad].

## Transferencias
[COMPLETAR: con quién se comparten los datos (p. ej. servicios médicos en una emergencia, autoridades cuando la ley lo exija) o indicar que no se transfieren.]

## Derechos ARCO y revocación del consentimiento
Usted puede Acceder, Rectificar, Cancelar u Oponerse al tratamiento de sus datos, así como revocar su consentimiento, enviando su solicitud a [COMPLETAR: correo de privacidad]. Responderemos en un plazo máximo de 20 días hábiles.

## Uso de cookies
Usamos únicamente cookies técnicas necesarias para mantener su sesión iniciada de forma segura. No usamos cookies de publicidad ni de rastreo.

## Cambios al aviso de privacidad
Cualquier cambio se publicará en esta misma página, indicando la versión y la fecha de vigencia. Las versiones anteriores pueden consultarse en el historial.
TXT;
    }
    return <<<TXT
# Términos y condiciones de uso

Al crear una cuenta y usar {$portal} usted acepta estos términos. Si no está de acuerdo, no utilice la plataforma.

## 1. Responsable
{$portal} es operado por **[COMPLETAR: nombre o razón social]**, con domicilio en [COMPLETAR: domicilio].

## 2. Cuentas
- Debe proporcionar datos verdaderos y mantenerlos actualizados.
- Su cuenta es personal: usted es responsable de cuidar su contraseña.
- Las cuentas nuevas inician como Prospecto o Invitado hasta que su motoclub les asigne un rol.

## 3. Uso permitido
No está permitido usar la plataforma para fines ilícitos, suplantar a otra persona, intentar acceder a información de otros usuarios ni afectar el funcionamiento del servicio.

## 4. Información de emergencia
La ficha médica es un apoyo para emergencias y no sustituye la atención médica profesional. Usted es responsable de que esté completa y actualizada.

## 5. Pagos
[COMPLETAR: cuotas, formas de pago, facturación, cancelaciones y reembolsos, o eliminar este apartado si no aplica.]

## 6. Suspensión de cuentas
Podemos suspender cuentas que incumplan estos términos.

## 7. Cambios a los términos
Podemos actualizar estos términos. Cada cambio se publica como una nueva versión con su fecha de vigencia; las versiones anteriores quedan en el historial.

## 8. Legislación aplicable
Estos términos se rigen por las leyes de los Estados Unidos Mexicanos. [COMPLETAR: tribunales competentes, p. ej. Ciudad de México.]

Contacto: [COMPLETAR: correo de atención]
TXT;
}
