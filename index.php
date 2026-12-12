<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
 * Portada pública: explica qué gana un motoclub y cada integrante al inscribirse
 * (beneficios por perfil, cómo empezar, privacidad, retos abiertos, directorio y preguntas).
 */

$usuario = Auth::user();
$registroAbierto = configuracion_valor('portal.registro_abierto', '1') === '1';
$portada = repositorio_portada();
$contacto = contacto_datos();
$legales = legal_enlaces();
$clubesPorPais = motoclub_directorio_por_pais([]);
$totalClubes = array_sum($clubesPorPais);
$estadosConClubes = count(motoclub_directorio_por_estado([]));
$cifras = motoclub_cifras_portada();
$retosAbiertos = reto_listar_publicos('vigentes', 3);

// Llamado principal según quién visita.
$llamado = $usuario !== null
    ? ['url' => url(Auth::rutaInicio($usuario)), 'texto' => 'Ir a mi panel']
    : ($registroAbierto ? ['url' => url('registro.php'), 'texto' => 'Inscríbete'] : ['url' => url('login.php'), 'texto' => 'Iniciar sesión']);

// Beneficios por perfil: [icono, título, texto].
$beneficios = [
    'club' => [
        'titulo' => 'Para tu motoclub',
        'quien' => 'Presidente, secretario o mesa directiva',
        'icono' => 'bandera',
        'lista' => [
            ['qr', 'Una ficha pública con liga y QR propios', 'Historia, colores, mesa directiva, galería, redes y punto de reunión en una página que compartes con un enlace o un código QR.'],
            ['ubicacion', 'Aparecer en el directorio y el mapa', 'Los motociclistas de tu estado encuentran a tu club y saben si acepta prospectos.'],
            ['usuarios', 'El padrón del club en orden', 'Invita a tus integrantes por correo, asigna cargos y lleva altas, bajas y trayectoria sin hojas de cálculo.'],
            ['documento', 'Expedientes privados y avisos', 'Datos y documentos de cada integrante guardados cifrados, con aviso antes de que venzan licencias, seguros y tarjetas.'],
        ],
    ],
    'integrante' => [
        'titulo' => 'Para cada integrante',
        'quien' => 'Miembros, oficiales y prospectos',
        'icono' => 'casco',
        'lista' => [
            ['corazon', 'Tu ficha médica SOS en el casco', 'Tipo de sangre, alergias y a quién llamar, en un QR para el casco, la pulsera o la cartera. Imprimes tus calcomanías desde tu panel.'],
            ['moto', 'Tus motos bajo control', 'Placa, número de serie, póliza y foto en un solo lugar, con recordatorio de vencimiento del seguro y la tarjeta de circulación.'],
            ['medalla', 'Gana parches e insignias', 'Cumple retos de ruta y asiste a eventos: cada parche queda en tu vitrina y en la de tu club.'],
            ['llave', 'Tus datos, tus reglas', 'Tú capturas y actualizas tu información y decides qué muestra tu QR. Puedes desactivarlo cuando quieras.'],
        ],
    ],
    'ruta' => [
        'titulo' => 'En la carretera',
        'quien' => 'Cuando más se necesita',
        'icono' => 'ruta',
        'lista' => [
            ['alerta', 'Ayuda más rápida en un accidente', 'Quien te auxilie escanea tu QR con cualquier celular, sin app ni cuenta, y ve tus datos médicos y el botón para llamar al 911 o a tu contacto.'],
            ['trofeo', 'Eventos y retos entre clubes', 'Rodadas, retos de ruta y una tabla de clubes con los parches ganados por cada uno.'],
            ['globo', 'Una comunidad que se conoce', 'Descubre otros clubes, sus alianzas y hermandades, y dónde ruedan en todo el país.'],
            ['escudo', 'Respaldo y orden', 'Cada club administra lo suyo; la administración del portal valida las altas de clubes y los retos.'],
        ],
    ],
];

$pasos = [
    ['usuario', 'Crea tu cuenta', 'Con tu correo. Confirmas tu dirección y aceptas los documentos legales vigentes.'],
    ['bandera', 'Únete a tu club', 'Acepta la invitación de tu presidente o solicita el alta de tu motoclub. La administración la revisa.'],
    ['corazon', 'Completa tu ficha', 'Captura tus datos de emergencia, activa tu QR y registra tus motos.'],
    ['trofeo', 'Sal a rodar', 'Inscríbete a eventos y retos, envía tu evidencia y gana parches para ti y tu club.'],
];

$preguntas = [
    ['¿Quién puede ver mi ficha médica?', 'Dentro del portal, solo tú y la mesa de tu club con permiso para consultar expedientes. Fuera del portal, únicamente quien escanee tu QR, y solo verá las secciones que tú autorizaste (por ejemplo, tipo de sangre y contactos, pero no tu seguro). Si pierdes la calcomanía, generas un código nuevo y el anterior deja de servir.'],
    ['¿Mi club tiene que estar registrado?', 'Para usar el padrón, los expedientes y participar en los retos, sí. Si tu club aún no está, el presidente o quien lo represente solicita el alta desde su panel; mientras tanto puedes crear tu cuenta.'],
    ['¿Qué datos de mi club son públicos?', 'Lo que el club captura en su ficha: nombre, escudo, historia, mesa directiva (por apodo o nombre), galería y redes. El punto de reunión se puede mostrar a todos, solo a usuarios registrados o a nadie. Nunca se publican correos, teléfonos personales ni expedientes.'],
    ['¿Cómo protegen mi información?', 'Los datos personales, médicos, de las motos y los documentos se guardan cifrados. Las cuentas de administración usan verificación en dos pasos y cada consulta o cambio sensible queda registrado.'],
    ['¿Cómo se gana un parche?', 'Te inscribes a un evento o reto publicado, haces la ruta o asistes y envías tu evidencia (foto, kilómetros o relato). Al aprobarla, el parche aparece en tu vitrina; en los retos por motoclub el parche es del club.'],
];

pagina_inicio('Inicio', ['zona' => 'publica', 'privada' => $usuario !== null]);
?>
<section class="hero" aria-labelledby="t-hero">
    <div>
        <span class="paso">Comunidad de motoclubs</span>
        <h1 id="t-hero" class="hero-titulo hero-titulo-largo">Tu club, tu gente<br>y tu seguridad</h1>
        <p class="hero-subtitulo">Todo lo que un motoclub necesita, en un solo lugar</p>
        <p class="hero-texto">
            Con <?= e(portal_nombre()) ?> tu club tiene su ficha pública y su padrón en orden, cada integrante lleva
            un QR con su ficha médica para emergencias en carretera, y juntos ganan parches en eventos y retos de ruta.
        </p>
        <div class="acciones">
            <a class="boton boton-grande" href="<?= e($llamado['url']) ?>"><?= e($llamado['texto']) ?> <?= icono('flecha') ?></a>
            <a class="boton boton-secundario boton-grande" href="#beneficios">Ver beneficios</a>
        </div>
        <?php if ($totalClubes > 0): ?>
            <ul class="hero-cifras" aria-label="El portal en números">
                <li><strong><?= (int) $totalClubes ?></strong><span>motoclubs</span></li>
                <li><strong><?= number_format($cifras['integrantes']) ?></strong><span>integrantes</span></li>
                <li><strong><?= number_format($cifras['parches']) ?></strong><span>parches ganados</span></li>
            </ul>
        <?php endif; ?>
    </div>
    <div class="hero-derecha">
        <div class="hero-brillo" aria-hidden="true"></div>
        <?php if ($portada !== null): ?>
            <?php // JPG = fotografía (recorte 4:3 con marco). PNG/WEBP/GIF pueden traer transparencia: se muestran completos, como logo. ?>
            <img class="<?= $portada['mime'] === 'image/jpeg' ? 'hero-imagen' : 'hero-logo' ?>" src="<?= e(repositorio_url($portada)) ?>" alt="<?= e($portada['titulo']) ?>" width="<?= (int) $portada['ancho'] ?>" height="<?= (int) $portada['alto'] ?>">
        <?php else: ?>
            <svg class="hero-arte" viewBox="0 0 260 170" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M6 152h248" stroke-width="2" opacity=".35"/>
                <path d="M30 162h60M130 162h96" stroke-width="2" opacity=".18"/>
                <!-- Llantas -->
                <g class="ruedas">
                    <circle cx="58" cy="118" r="32" stroke-width="9"/>
                    <circle cx="204" cy="118" r="32" stroke-width="9"/>
                    <circle cx="58" cy="118" r="15" stroke-width="2.5" opacity=".55"/>
                    <circle cx="204" cy="118" r="15" stroke-width="2.5" opacity=".55"/>
                </g>
                <circle cx="58" cy="118" r="5" fill="currentColor" stroke="none"/>
                <circle cx="204" cy="118" r="5" fill="currentColor" stroke="none"/>
                <!-- Salpicaderas -->
                <path d="M22 106a38 38 0 0 1 52-30" stroke-width="5"/>
                <path d="M172 96a38 38 0 0 1 52-6" stroke-width="5"/>
                <!-- Basculante y chasis -->
                <path d="M58 118l50-14" stroke-width="6"/>
                <path d="M66 72l42 32M108 104l52-44" stroke-width="5"/>
                <!-- Motor -->
                <rect x="100" y="80" width="40" height="30" rx="5" stroke-width="5"/>
                <path d="M106 89h28M106 96h28M106 103h28" stroke-width="2" opacity=".7"/>
                <!-- Escape -->
                <path d="M128 112c-10 8-44 10-82 6" stroke-width="6"/>
                <path d="M40 117l-14 1" stroke-width="8"/>
                <!-- Tanque y asiento -->
                <path d="M104 58c10-14 40-16 58-6l-6 22h-46z" fill="currentColor" stroke-width="3"/>
                <path d="M54 64c14-4 34-6 50-6l6 16c-22 2-40 2-58 0z" class="asiento" fill="currentColor" stroke-width="3"/>
                <!-- Horquilla, manubrio y faro -->
                <path d="M162 44l42 74" stroke-width="6"/>
                <path d="M148 36l12 6 16-6" stroke-width="5"/>
                <circle cx="180" cy="58" r="8" stroke-width="4"/>
            </svg>
        <?php endif; ?>
    </div>
</section>

<section class="beneficios" id="beneficios" aria-labelledby="t-beneficios">
    <header class="seccion-encabezado">
        <span class="paso">01 · Beneficios</span>
        <h2 id="t-beneficios">¿Qué ganas al inscribirte?</h2>
        <p>Un portal pensado para la vida de un motoclub: organizarse, cuidarse en la ruta y rodar con otros clubes.</p>
    </header>
    <div class="beneficios-columnas">
        <?php foreach ($beneficios as $clave => $grupo): ?>
            <article class="beneficios-grupo beneficios-<?= e($clave) ?>" aria-labelledby="t-ben-<?= e($clave) ?>">
                <div class="beneficios-cabeza">
                    <span class="beneficios-icono" aria-hidden="true"><?= icono($grupo['icono']) ?></span>
                    <div>
                        <h3 id="t-ben-<?= e($clave) ?>"><?= e($grupo['titulo']) ?></h3>
                        <span class="rotulo"><?= e($grupo['quien']) ?></span>
                    </div>
                </div>
                <ul class="beneficios-lista">
                    <?php foreach ($grupo['lista'] as [$ico, $titulo, $texto]): ?>
                        <li>
                            <span class="beneficios-punto" aria-hidden="true"><?= icono($ico) ?></span>
                            <div><strong><?= e($titulo) ?></strong><p><?= e($texto) ?></p></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="sos-destacado panel" aria-labelledby="t-sos">
    <div class="panel-cuerpo sos-destacado-cuerpo">
        <div class="sos-destacado-qr" aria-hidden="true">
            <span class="sos-destacado-casco"><?= icono('casco') ?></span>
            <span class="sos-destacado-codigo"><?= icono('qr') ?></span>
        </div>
        <div>
            <span class="paso">02 · Seguridad en carretera</span>
            <h2 id="t-sos">Un QR en tu casco puede hablar por ti</h2>
            <p>Si sufres un accidente y no puedes responder, quien te auxilie escanea el código con su celular y ve de inmediato:</p>
            <ul class="sos-destacado-lista">
                <li><?= icono('corazon') ?> Tipo de sangre, alergias y padecimientos</li>
                <li><?= icono('telefono') ?> Tus contactos de emergencia, con botón para llamar</li>
                <li><?= icono('alerta') ?> Acceso directo al 911</li>
            </ul>
            <p class="texto-suave">Solo se muestra lo que autorizas, sin tu domicilio ni documentos. Imprimes calcomanías para casco, pulsera y cartera.</p>
        </div>
    </div>
</section>

<section class="como-empezar" aria-labelledby="t-pasos">
    <header class="seccion-encabezado">
        <span class="paso">03 · Cómo empezar</span>
        <h2 id="t-pasos">En cuatro pasos</h2>
    </header>
    <ol class="pasos-lista">
        <?php foreach ($pasos as $i => [$ico, $titulo, $texto]): ?>
            <li>
                <span class="pasos-numero" aria-hidden="true"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                <span class="pasos-icono" aria-hidden="true"><?= icono($ico) ?></span>
                <h3><?= e($titulo) ?></h3>
                <p><?= e($texto) ?></p>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($usuario === null): ?>
        <p class="como-empezar-accion"><a class="boton boton-grande" href="<?= e($llamado['url']) ?>"><?= e($llamado['texto']) ?> <?= icono('flecha') ?></a></p>
    <?php endif; ?>
</section>

<?php if ($retosAbiertos !== []): ?>
<section class="bloque" aria-labelledby="t-retos-portada">
    <div class="bloque-cabecera">
        <h2 id="t-retos-portada">Eventos y retos abiertos</h2>
        <a class="boton boton-secundario boton-chico" href="<?= e(url('eventos.php')) ?>">Ver todos <?= icono('flecha') ?></a>
    </div>
    <ul class="retos-lista">
        <?php foreach ($retosAbiertos as $r): ?>
            <?php $insignia = reto_insignia($r); ?>
            <li><a class="reto-tarjeta" href="<?= e(url('eventos.php?id=' . (int) $r['id'])) ?>">
                <?= $insignia !== null ? insignia_html($insignia, 72) : '<span class="reto-tarjeta-sin">' . icono('ruta') . '</span>' ?>
                <span class="reto-tarjeta-cuerpo">
                    <span class="reto-etiquetas"><?= reto_fase_html($r) ?> <span class="etiqueta"><?= e(RETO_MODALIDADES[$r['modalidad']]) ?></span></span>
                    <strong><?= e($r['titulo']) ?></strong>
                    <small class="texto-suave"><?= e(reto_periodo($r)) ?></small>
                    <small class="reto-tarjeta-estados"><?= icono('ubicacion') ?> <?= e(reto_estados_texto($r, 2)) ?></small>
                </span>
            </a></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if ($totalClubes > 0): ?>
<section class="bloque portada-directorio" aria-labelledby="t-clubes">
    <h2 id="t-clubes">Motoclubs en el portal</h2>
    <div class="portada-mapa">
        <figure class="mapa-figura">
            <?= motoclub_mapa_mundo_svg($clubesPorPais, '', static fn (string $iso): string => url('directorio.php?' . http_build_query(['vista' => 'mapa', 'pais' => $iso]))) ?>
            <figcaption><?= motoclub_mapa_leyenda_html($clubesPorPais) ?></figcaption>
        </figure>
        <div>
            <div class="tarjetas-datos">
                <div class="dato"><span class="dato-etiqueta">Motoclubs</span><strong class="dato-valor"><?= (int) $totalClubes ?></strong></div>
                <div class="dato"><span class="dato-etiqueta">Países</span><strong class="dato-valor"><?= count($clubesPorPais) ?></strong></div>
                <div class="dato"><span class="dato-etiqueta">Estados de México</span><strong class="dato-valor"><?= (int) $estadosConClubes ?></strong></div>
            </div>
            <p>Conoce a los clubes registrados: su historia, sus colores, dónde ruedan y cómo contactarlos. Elige un país en el mapa (México muestra sus estados) o búscalos en el directorio.</p>
            <div class="acciones">
                <a class="boton" href="<?= e(url('directorio.php')) ?>">Ver directorio <?= icono('flecha') ?></a>
                <a class="boton boton-secundario" href="<?= e(url('directorio.php?vista=mapa')) ?>"><?= icono('ubicacion') ?> Ver mapa</a>
            </div>
        </div>
    </div>
    <div class="mapa-tooltip" hidden></div>
</section>
<?php endif; ?>

<section class="bloque preguntas" aria-labelledby="t-preguntas">
    <h2 id="t-preguntas">Preguntas frecuentes</h2>
    <?php foreach ($preguntas as [$pregunta, $respuesta]): ?>
        <details class="pregunta">
            <summary><?= e($pregunta) ?></summary>
            <p><?= e($respuesta) ?></p>
        </details>
    <?php endforeach; ?>
</section>

<section class="paneles-dobles" aria-label="Inscripción y contacto">
    <div class="panel">
        <div class="panel-barra">
            <span class="insignia">Inscríbete</span>
            <span class="panel-migas">Cuenta · Club · Ficha SOS</span>
        </div>
        <div class="panel-cuerpo panel-intro">
            <div>
                <span class="indice-chico" aria-hidden="true">04</span>
                <h4><?= $usuario !== null ? 'Hola, ' . e(strtok((string) $usuario['nombre'], ' ')) : 'Súbete a la ruta' ?></h4>
            </div>
            <p>
                <?php if ($usuario !== null): ?>
                    Ya eres parte de <?= e(portal_nombre()) ?>. Revisa que tu ficha médica, tu QR y tus motos estén al día antes de tu próxima rodada.
                <?php elseif ($registroAbierto): ?>
                    Crear tu cuenta toma un par de minutos. Después aceptas la invitación de tu club o solicitas el alta de tu motoclub.
                <?php else: ?>
                    El registro está cerrado por ahora: las cuentas las crea la administración del portal. Si ya tienes una, inicia sesión.
                <?php endif; ?>
            </p>
        </div>
        <div class="panel-pie">
            <div class="panel-metrica">
                <span class="rotulo">Protección</span>
                <strong>Datos cifrados + 2FA</strong>
            </div>
            <a class="boton" href="<?= e($llamado['url']) ?>"><?= e($llamado['texto']) ?> <?= icono('flecha') ?></a>
        </div>
    </div>

    <div class="panel">
        <div class="panel-barra">
            <span class="insignia">Contacto</span>
            <span class="panel-migas">Atención · Redes</span>
        </div>
        <div class="panel-cuerpo panel-intro">
            <div>
                <span class="indice-chico" aria-hidden="true">05</span>
                <h4>¿Dudas o<br>soporte?</h4>
            </div>
            <?php if (contacto_hay_datos($contacto)): ?>
                <ul class="lista-datos">
                    <?php if ($contacto['correo'] !== '' && validar_email($contacto['correo']) !== null): ?>
                        <li><?= icono('correo') ?><div><span class="rotulo">Correo</span><a href="mailto:<?= e($contacto['correo']) ?>"><?= e($contacto['correo']) ?></a></div></li>
                    <?php endif; ?>
                    <?php if ($contacto['telefono'] !== '' && contacto_enlace_telefono($contacto['telefono']) !== ''): ?>
                        <li><?= icono('telefono') ?><div><span class="rotulo">Teléfono</span><a href="<?= e(contacto_enlace_telefono($contacto['telefono'])) ?>"><?= e($contacto['telefono']) ?></a></div></li>
                    <?php endif; ?>
                    <?php if ($contacto['whatsapp'] !== '' && ctype_digit($contacto['whatsapp'])): ?>
                        <li><?= icono('whatsapp') ?><div><span class="rotulo">WhatsApp</span><a href="<?= e(contacto_enlace_whatsapp($contacto['whatsapp'], $contacto['whatsapp_mensaje'])) ?>" target="_blank" rel="noopener noreferrer"><?= e(contacto_formato_whatsapp($contacto['whatsapp'])) ?></a></div></li>
                    <?php endif; ?>
                    <?php if ($contacto['horario'] !== ''): ?>
                        <li><?= icono('reloj') ?><div><span class="rotulo">Horario</span><span class="texto-lineas"><?= e($contacto['horario']) ?></span></div></li>
                    <?php endif; ?>
                </ul>
            <?php else: ?>
                <p>Muy pronto publicaremos nuestros datos de atención.</p>
            <?php endif; ?>
        </div>
        <div class="panel-pie">
            <div class="panel-metrica">
                <span class="rotulo">Documentos</span>
                <strong><?= $legales ? count($legales) . ' vigente' . (count($legales) === 1 ? '' : 's') : 'En preparación' ?></strong>
            </div>
            <a class="boton boton-secundario" href="<?= e(url('contacto.php')) ?>">Ver contacto <?= icono('flecha') ?></a>
        </div>
    </div>
</section>
<?php
pagina_fin();
