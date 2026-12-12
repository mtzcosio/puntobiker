# Puntobiker

Aplicación web de gestión integral para motoclubs: directorio de agrupaciones, expedientes de integrantes, fichas médicas de emergencia y control vehicular. México · MXN · español. Producción: `puntobiker.com` (Hostinger compartido).

**Estado:** solo está construida la BASE (autenticación, roles/permisos, panel admin, capa de seguridad), el **repositorio de archivos** (Admin → Archivos), la **configuración de pasarelas de pago** (Admin → Configuración → Pasarelas de pago), la **información de contacto** (Admin → Configuración → Contacto) los **documentos legales versionados** (Admin → Configuración → Documentos legales; `terminos.php`, `privacidad.php`) el **alta de motoclubs por solicitud** (App → Mi motoclub; Admin → Motoclubs) la **gestión de integrantes** por el Administrador de Club (App → Integrantes; invitación pública `unirse.php`) la **ficha pública del motoclub** con liga propia y QR (`/SLUG` → `club.php`; App → Ficha del club; directorio público `directorio.php`) el **expediente privado de cada integrante** (App → Integrantes → Expediente) y **Mi expediente** con la ficha médica y de emergencia y su QR para casco o pulsera (App → Mi expediente; liga pública `/e/CODIGO` → `emergencia.php`) y **Mis motos** (App → Mis motos) y los **eventos y retos de ruta con parches e insignias** (Admin → Eventos y retos, Parches e insignias; App → Eventos y retos, Parches; público `eventos.php` y la vitrina en la ficha del club). El cobro en sí está pendiente. Los demás módulos del negocio (respaldos JSON, estadísticas) están **pendientes**; sus permisos ya existen en la matriz.

## Stack y reglas obligatorias

- PHP 8.2 sin framework ni Composer · MySQL/MariaDB con PDO · Apache (XAMPP local / Hostinger).
- Extensiones necesarias: `pdo_mysql`, `sodium`, `gd`, `fileinfo`, `mbstring`, `dom`.
- Front sin build: `assets/css/app.css` y `assets/js/app.js`. Sin scripts en línea salvo con `nonce` (CSP).
- Diseño (basado en `portal_motoclubs_ui_ejemplo/`): oscuro por defecto con variante clara, acento = color primario del tema (predeterminado `#ff5500`), títulos Montserrat y texto Nunito **servidos desde `assets/fonts/`** (OFL; la CSP no permite Google Fonts ni Font Awesome: usa `icono()`). El texto sobre el primario lo calcula `tema_texto_sobre()` (`--sobre-primario`). Piezas reutilizables: `.bloque` (si empieza con `h2` o `.bloque-cabecera`, esa fila se vuelve la barra con insignia), `.panel` + `.panel-barra` + `.insignia` + `.panel-cuerpo` + `.panel-pie`, `.tarjetas-datos`/`.dato` (numeradas solas), `.tarjetas-modulos`/`.modulo`, `.paso` («01»), `.rotulo`, `.indice-grande`. Imágenes externas no: la portada se elige del repositorio (`portal.portada`, `repositorio_portada()`).
- `declare(strict_types=1);` en todo archivo de lógica.
- Todo en español (variables, funciones, tablas, columnas, UI) con acentos correctos en los textos.
- Zona horaria `America/Mexico_City` en PHP y en la conexión PDO (`SET time_zone`).
- Funciones con prefijo de su módulo: `csrf_*`, `limite_*`, `auditoria_*`, `datos_*`, `cifrado_*`, `totp_*`, `tokens_*`, `sesiones_*`, `reglas_*`, `archivo_*`, `correo_*`, `smtp_*`, `validar_*`, `sanitizar_*`, `contrasena_*`, `repositorio_*`, `pagos_*`, `webhook_*`, `contacto_*`, `legal_*`, `motoclub_*`, `integrante_*`, `expediente_*`, `emergencia_*`, `moto_*`, `reto_*`, `insignia_*`.
- PHP procedural, una página por archivo, sin reescritura global de URLs.
  - Páginas **GET**: `admin/`, `app/` y la raíz.
  - Acciones **POST**: `auth/`, patrón PRG: método → CSRF → permisos → acción → `flash()` → `redirigir()`.
- Sin librerías externas salvo CDN de front con SRI, todas desde `cdnjs.cloudflare.com` (`LAYOUT_CDN_SCRIPTS`/`LAYOUT_CDN_ESTILOS`): `qrcode-generator` (`QR_CDN`) y Leaflet 1.9.4 (`LEAFLET_CDN` + `LEAFLET_CSS`, mapa de la ruta de los retos). Las únicas imágenes externas permitidas son las teselas de OpenStreetMap (`LAYOUT_MAPA_TESELAS` en `img-src`).

## Estructura

```
config.php                 BASE_URL automático, entorno(), url(), asset(), url_absoluta(), e()
database/
  Database.php             PDO único (ERRMODE_EXCEPTION, EMULATE_PREPARES=false, utf8mb4); 503 si la BD no responde
  .env / .env.example      credenciales, APP_URL, APP_CLAVE (.env NO va en git)
  schema.sql               CREATE TABLE IF NOT EXISTS (idempotente)
  migrate_NNN_*.php        migraciones idempotentes; cada una devuelve function(PDO)
  esquema.php              aplica schema + migraciones y analiza schema.sql (lo usan setup, migraciones y pruebas)
  diccionario.php          genera diccionario_datos.md + esquema_bd.drawio desde information_schema
  diccionario_datos.md     diccionario de datos (GENERADO)   esquema_bd.drawio  diagrama ER (GENERADO)
  setup_schema.php  create_admin.php  generar_clave.php  limpiar.php  diagnostico.php   ← solo CLI (404 por web)
includes/
  bootstrap.php            arranque común: carga todo, manejador global de errores, sesión
  seguridad.php            sesión, CSRF, flash, redirigir(), post_exigir(), límite de intentos, IP hash
  layout.php               cabeceras (CSP con nonce…), pagina_inicio()/pagina_fin(), menú, icono(), aviso(), pagina_error(), favicon_html()/favicon_svg()
  pagina_publica.php       campo(), formulario_recordar()/formulario_viejo()
  datos.php                datos_*(), configuracion_activa()/valor()/secreto()/guardar()
  cifrado.php totp.php tokens.php auditoria.php sesiones.php reglas.php
  archivos.php correo.php smtp.php sanitizar.php validar.php contrasenas.php
  repositorio.php          repositorio_*(): imágenes y documentos PÚBLICOS del portal (tabla archivos)
  pagos.php                pagos_*(): Stripe, Mercado Pago y Conekta (credenciales cifradas, modo, prueba de conexión)
  webhooks.php             webhook_*(): firmas, confirmación con la API, idempotencia, bitácora pagos_eventos
  contacto.php             contacto_*(): datos de atención a clientes (configuracion contacto.*), pie público
  legales.php              legal_*(): Términos y Aviso de privacidad versionados, formato simple seguro, aceptación al registrarse
  motoclubs.php            motoclub_*(): solicitud de alta, aprobación/rechazo, suspensión, un club por cuenta
  integrantes.php          integrante_*(): alta con o sin cuenta, invitación por correo, baja/reactivación, roles del club
  expedientes.php          expediente_*(): datos personales cifrados, trayectoria, historial y documentos cifrados de cada integrante
  emergencia.php           emergencia_*(): Mi expediente, ficha médica y de emergencia cifrada, QR público /e/CODIGO
  motos.php                moto_*(): motos de cada integrante (series y póliza cifradas, foto cifrada privada, principal, vigencias)
  retos.php                reto_*() e insignia_*(): eventos y retos de ruta, mapa de la ruta (GPX, Leaflet/OSM, liga de Google Maps), participaciones con evidencia cifrada, revisión, parches (dibujo SVG) y vitrinas
  ficha_motoclub.php       motoclub_*() de la ficha pública: liga (slug), validación, capítulos, galería, mesa directiva, directorio, QR
  vista_perfil.php         vista compartida de perfil (contraseña, 2FA)
  datos/contrasenas_comunes.txt
  datos/mexico_estados.php contornos SVG de los 32 estados (GENERADO de Natural Earth, dominio público; no editar)
  datos/mundo_paises.php   países ISO alfa-2 con nombre en español y contorno SVG Equal Earth (GENERADO de Natural Earth; es también la lista de países admitidos)
app/Core/Auth.php          Auth::user(), requireUser(), requireAdmin(), requirePermiso(), tienePermiso(), isActive(), logout()
admin/                     index, usuarios, usuario, motoclubs, motoclub, retos, reto, insignias, roles, archivos, auditoria, sesiones, configuracion, perfil (+ parcial _tabla_sesiones.php)
auth/                      login, logout, 2fa, registro, recuperar, restablecer, verificar, usuarios, motoclubs, integrantes, expediente, mi_expediente, mis_motos, retos, retos_participar, insignias, unirse, roles, archivos, pagos, configuracion, perfil, sesiones
app/                       index (panel del cliente), motoclub (solicitud de alta / su club), integrantes (gestión o directorio), expediente (+ expediente_documento: descarga), mi_expediente (+ mi_qr: etiquetas imprimibles), mis_motos (+ moto_foto: foto privada), retos (+ reto_evidencia: foto privada), insignias (vitrina), ficha (ficha pública del club), perfil
webhooks/                  stripe, mercadopago, conekta (POST de las pasarelas; sin sesión ni CSRF: validan firma)
raíz                       index, club (ficha pública: /SLUG se reescribe a club.php?c=SLUG), directorio (motoclubs activos en lista o mapa: mundo por país y México por estado; filtros q, pais, estado, tipo, estilo, prospectos), login, registro, recuperar, restablecer, verificar, 2fa, error, contacto, unirse (invitación a un club ?token=), emergencia (ficha del QR: /e/CODIGO se reescribe a emergencia.php?c=CODIGO; sin sesión), eventos (eventos y retos publicados, tabla de clubes; ?id=N), terminos, privacidad (?version=N del historial), archivo (descarga pública ?id=N), favicon (/favicon.ico se reescribe aquí; sin sesión)
assets/uploads/            subidas con nombre hash; .htaccess propio sin PHP
assets/fonts/              Montserrat y Nunito woff2 (latin, latin-ext) + licencias OFL
storage/logs/              php_errores.log (sin acceso web)
storage/expedientes/       documentos de expedientes, fotos de motos y evidencias de retos cifrados (.cif; sin acceso web, no va en git)
tests/                     run.php + prueba_*.php (sin PHPUnit)
```

## Comandos

```bash
cp database/.env.example database/.env      # y llenar credenciales
php database/generar_clave.php --escribir    # APP_CLAVE (respáldala: sin ella se pierden los secretos)
php database/setup_schema.php                # crea BD, tablas y semilla (idempotente)
php database/create_admin.php "Nombre" correo@dominio "contraseña"   # primer superadmin
php database/limpiar.php                     # cron diario
php database/diagnostico.php [--enviar=correo]  # revisa entorno, APP_CLAVE (huella), secretos, reloj del 2FA y SMTP sin mostrar secretos
php database/diccionario.php                 # regenera diccionario_datos.md y esquema_bd.drawio desde la BD
php tests/run.php                            # exit 0 = todo pasa (usa DB_NOMBRE_PRUEBAS: BORRA y recrea sus tablas)
```

En XAMPP, si `sodium` o `gd` no están activas en `php.ini`, descomenta `extension=sodium` y `extension=gd` y reinicia Apache. Para una corrida rápida: `php -d extension=sodium -d extension=gd tests/run.php`.

## Convenciones de BD

- InnoDB, utf8mb4, llaves foráneas e índices en columnas filtradas.
- Tablas maestras: `usuario_creacion`, `fecha_creacion`, `usuario_modificacion`, `fecha_modificacion`, `eliminado`. **Toda consulta filtra `eliminado = 0`.**
- Bitácoras/transacciones (`auditoria`, `intentos_acceso`, `tokens_usuario`, `sesiones_usuario`, `pagos_eventos`, `documentos_legales`, `legales_aceptaciones`): sin borrado lógico, no se editan desde la app.
- Solo sentencias preparadas. Columnas u orden dinámicos solo desde una lista blanca (ver `DATOS_ORDEN_USUARIOS`).
- **Documentación obligatoria:** toda tabla lleva `COMMENT='...'` y toda columna `COMMENT '...'` (sin `;` ni comillas simples). `tests/prueba_14_diccionario.php` falla si falta alguno. Tras cambiar el esquema: aplicar la migración y correr `php database/diccionario.php` para regenerar `database/diccionario_datos.md` (diccionario de datos) y `database/esquema_bd.drawio` (diagrama). No se editan a mano. Una tabla nueva sale en el diagrama en el área "Negocio"; para fijar su posición o área, edita las constantes `DICCIONARIO_*` de `database/diccionario.php`.
- Un cambio de esquema = nueva migración `database/migrate_NNN_descripcion.php` idempotente (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, comprobar columnas antes de `ALTER`). Empieza con la guarda CLI.

## Cómo agregar una página nueva (GET)

```php
<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$usuario = Auth::requirePermiso('motoclubs.gestionar');   // PRIMERA línea útil

$id = get_entero('id');
$registro = datos_motoclub($id);                           // datos_* en includes/datos.php (o un includes/<modulo>.php)
if ($registro === null) {
    pagina_error(404);
}
// IDOR: si el alcance es "su propio club", verifica que $registro pertenece al club del usuario.

pagina_inicio('Motoclubs', ['zona' => 'admin', 'actual' => 'motoclubs']);   // zona: admin | app | publica
?>
<section class="bloque">
    <h2><?= e($registro['nombre']) ?></h2>                 <!-- TODA salida con e() -->
    <form method="post" action="<?= e(url('auth/motoclubs.php')) ?>" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="editar">
        <input type="hidden" name="id" value="<?= (int) $registro['id'] ?>">
        <?= campo('nombre', 'Nombre', 'text', $registro['nombre'], ['required' => true, 'maxlength' => 120]) ?>
        <button class="boton">Guardar</button>
    </form>
</section>
<?php
pagina_fin();
```

Agrega la opción al menú en `menu_opciones()` (`includes/layout.php`) con su permiso.

## Cómo agregar un endpoint POST nuevo

```php
<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

post_exigir('admin/motoclubs.php');                            // 1) POST + CSRF
$accion = validar_enum($_POST['accion'] ?? null, ['crear', 'editar', 'eliminar']);
if ($accion === null) { flash('error', 'Acción no válida.'); redirigir('admin/motoclubs.php'); }
$actor = Auth::requirePermiso('motoclubs.gestionar');          // 2) permiso (otra vez: nunca confiar en la UI)

$id = validar_entero($_POST['id'] ?? null, 1);                 // 3) validar cada campo (tipo, largo, formato, lista blanca)
$nombre = validar_linea(post_texto('nombre'), 2, 120);
// 4) IDOR: comprobar que $id existe, no está eliminado y el actor puede tocarlo.

$antes = datos_motoclub($id);
db()->prepare('UPDATE motoclubs SET nombre = ?, usuario_modificacion = ?, fecha_modificacion = NOW() WHERE id = ? AND eliminado = 0')
    ->execute([$nombre, $actor['id'], $id]);                   // 5) acción (prepared statements)
auditoria_registrar('motoclub_editado', 'motoclubs', $id, $antes, datos_motoclub($id));   // 6) auditoría (sin secretos)

flash('exito', 'Motoclub guardado.');                          // 7) PRG
redirigir('admin/motoclubs.php?id=' . $id);
```

- Nuevo permiso → agrégalo en una migración (`INSERT IGNORE INTO permisos`) y asígnalo a los roles; el superadmin lo recibe solo al re-ejecutar la migración 001 o asignándolo en la misma migración.
- Subidas: `archivo_guardar_subida($_FILES['x'])` → guarda solo el nombre hash; para borrar `archivo_borrar($nombre)`.
- Plantillas de correo (Configuración → Plantillas de correo, tabla `plantillas_correo`): lista con Editar / Visualizar / Probar y alta de nuevas. Las de `sistema = 1` (verificacion, recuperacion, contrasena_cambiada, nuevo_inicio) no se eliminan ni cambian clave ni variables. La clave nunca se edita y queda reservada aunque se elimine. Para usar una nueva desde el código: `correo_enviar_plantilla('clave', $correo, [...])` con las variables declaradas (`{{portal}}` se llena sola). Si un módulo necesita una plantilla fija, créala en su migración con `sistema = 1`. El HTML se arma con `correo_cuerpo_html()`: primero sustituye las variables y después sanitiza.
- Diseño de correos: **todo** correo sale con la maqueta del portal. `correo_enviar($para, $asunto, $cuerpoHtml, $etiqueta)` envuelve el cuerpo con `correo_maquetar()`: tablas y estilos en línea, barra con la marca en el color primario, insignia (= nombre de la plantilla), asunto como título y pie con contacto y legales. `correo_estilizar()` pone estilos por etiqueta al cuerpo YA sanitizado; un `<a>` solo en su `<p>` se vuelve botón. Las plantillas no llevan estilos (el sanitizador quita `style`). El texto plano sale de `correo_texto_plano()`. Vista previa: `admin/correo_vista.php` dentro de un `<iframe sandbox>`, con CSP propia (sin scripts, solo estilos en línea, `frame-ancestors 'self'`).
- Favicon (Configuración → Identidad y tema, clave `portal.favicon`): `archivo_guardar_favicon()` recorta al centro y guarda un PNG de 192×192 con transparencia. Si está vacío o el archivo no existe se usa `favicon_svg()`, la moto con el color primario del tema. `favicon_html()` lo pone en el `<head>` de toda página.
- Repositorio (permisos `archivos.ver`/`archivos.subir`/`archivos.eliminar`): imágenes JPG/PNG/WEBP/GIF (recodificadas con GD, sin EXIF, máx. 2560 px) y documentos PDF/DOCX/XLSX/PPTX/CSV, 10 MB c/u, 10 por envío, duplicados por sha256. El tipo lo decide el contenido (finfo + estructura ZIP de Office, sin macros), nunca la extensión. Para usar un archivo en una página: `repositorio_obtener($id)` + `repositorio_url($fila)` (imagen → `assets/uploads/hash.ext`; documento → `archivo.php?id=N`, que descarga con el nombre original). **Todo lo del repositorio es público**: los expedientes y fichas médicas NO van ahí; necesitarán su propia tabla y entrega con permiso.
- Motoclubs (permisos `motoclubs.solicitar` → Prospecto; `motoclubs.gestionar` → superadmin): el usuario envía la solicitud en `app/motoclub.php` (estatus `revision`) y se avisa por correo (plantilla `motoclub_solicitud`) a toda cuenta activa con `motoclubs.gestionar`. No hay cobro en línea: si el alta cuesta, el pago se confirma a mano y se anota en la nota de aprobación. `motoclub_aprobar()` en una transacción: club `activo`, el solicitante pasa a `admin_club` (si no tiene ya un rol `es_admin`; sus sesiones se cierran) y queda como primer integrante. Rechazo con motivo (se le envía; puede volver a solicitar). Activo ↔ suspendido con motivo. **Una cuenta = un motoclub**: lo garantiza el índice único de `integrantes.usuario_vigente` (columna calculada = `usuario_id` mientras `eliminado = 0`); los integrantes sin cuenta llevan `usuario_id` NULL. El nombre del club no se repite entre clubes no rechazados (la intercalación compara sin acentos ni mayúsculas). El teléfono de la solicitud es privado: no va a la auditoría. Las páginas del club para el `admin_club` (integrantes, expedientes) deben comprobar que el registro pertenece a `motoclub_de_usuario()` del actor (IDOR) y que el club esté `activo`.
- Integrantes (`club.integrantes.gestionar` → Administrador de Club; `club.directorio.ver` → directorio de solo lectura: nombre, apodo y cargo, sin correos). Todo se acota al club de la SESIÓN (`motoclub_de_usuario()` del actor; nunca un club_id del formulario) y `integrante_obtener($id, $clubId)` trata un id de otro club como inexistente. Requiere club `activo`. Sin cuenta: nombre/apodo/cargo. Con cuenta: **invitación por correo** (plantilla `integrante_invitacion`, token sha256 en `integrantes.invitacion_hash`, 7 días, tope de 30 por administrador al día); se acepta en `unirse.php` (GET muestra, POST `auth/unirse.php` acepta) con la sesión iniciada en el MISMO correo, o desde el panel (Mi motoclub e Inicio la muestran: `integrante_invitaciones_para()`, solo con el correo verificado; también se puede rechazar). Mientras haya una invitación pendiente se oculta la solicitud de alta de club: nadie queda ligado sin consentir y no se revela si un correo tiene cuenta. Al aceptar, Prospecto → Miembro Oficial. El club asigna Miembro u Oficial de Ruta (`INTEGRANTE_ROLES_ASIGNABLES`); cuentas `admin_club` o `es_admin` solo las gestiona el superadmin; nadie cambia su propio rol ni se da de baja. **Baja** = `estatus = inactivo` (se reactiva): la cuenta vuelve a Prospecto con sus sesiones cerradas y queda libre para otro club, porque `usuario_vigente` solo cuenta integrantes activos y no eliminados.
- Ficha del motoclub (`club.editar` → Administrador de Club, en `app/ficha.php` + `auth/ficha.php`, siempre sobre el club de la sesión y activo). Liga `motoclubs.slug` (única, sin distinguir mayúsculas): se asigna al solicitar (`motoclub_slug_libre()`), se libera al rechazar y la cambian el club o la administración (`motoclub_cambiar_slug()`; la anterior y sus QR dejan de servir). El `.htaccess` reescribe `/SLUG` a `club.php?c=SLUG` si no es archivo ni carpeta. **Toda carpeta o página nueva de la raíz debe ir en `MOTOCLUB_SLUG_RESERVADOS`** (una prueba lo verifica). Diseño de `club.php`: portada (primera foto de la galería como franja, escudo, datos, WhatsApp, íconos de redes y Compartir con `navigator.share`) → índice fijo `.ficha-indice` (solo secciones con contenido) → dos columnas `.ficha-columnas`: contenido (El club, Rodadas, Mesa, Galería, Comunidad, Capítulos) y lateral (Datos, Contacto + punto de reunión, QR). Las alianzas que coinciden con el nombre de un club activo enlazan a su ficha (`motoclub_alianzas_enlazadas()`). La ficha solo se publica con el club `activo` (la administración y sus integrantes ven una vista previa en otro estatus). Todo lo capturado es público salvo el punto de reunión (`reunion_visibilidad`: publica / registrados / oculta). La mesa directiva muestra integrantes activos con cargo (apodo o nombre, nunca correos) si `mostrar_mesa = 1`. Redes: `MOTOCLUB_REDES` (Facebook, Instagram, TikTok, YouTube, X, Threads, sitio web; una columna cada una) validadas con `motoclub_normalizar_red()` a su URL canónica (las tres primeras delegan en `contacto_normalizar_red()`; el sitio web solo https). Cualquier otra red va en `otras_redes` (TEXT, hasta 10 ligas https, una por renglón, `motoclub_normalizar_https()`); `motoclub_red_por_dominio()` la reconoce con `MOTOCLUB_REDES_OTRAS` (dominio o subdominio => nombre + icono) y lo desconocido sale con su dominio e icono `enlace`. **Íconos genéricos, nunca logotipos de marca**: `icono('instagram')` etc. resuelven por `ICONO_ALIAS` (`layout.php`) a camara, pulgar, nota, video, chat, conversacion, globo; como varios se repiten, la red siempre se nombra en texto junto al icono. Para una red fija nueva: columna en migración + `MOTOCLUB_REDES` + caso en `motoclub_normalizar_red()` + entrada en `ICONO_ALIAS` (una prueba lo verifica); para reconocer otra en «otras», basta agregar su dominio a `MOTOCLUB_REDES_OTRAS`. WhatsApp y mapa se normalizan con `contacto_*`; `motoclub` está cerca del límite de 64 KB por fila: textos largos nuevos van en `TEXT`. videos solo https de YouTube/Facebook/Instagram/TikTok/Vimeo y se muestran como enlaces (sin iframes). Galería en `motoclub_fotos` (máx. 24, recodificadas a 1600 px sin EXIF) y capítulos en `motoclub_capitulos`, ambos buscados por id Y club (IDOR). QR: `motoclub_qr_html()` + `pagina_fin([QR_CDN])` (constante en `layout.php`); `app.js` dibuja todo `canvas[data-qr]` y `[data-qr-descargar]` baja un PNG de 1024 px. La URL sale de `APP_URL`.
- Expedientes (`club.expedientes.ver` → Administrador de Club y Oficial de Ruta consultan e imprimen; editar exige además `club.integrantes.gestionar`: `expediente_puede_ver()` / `expediente_puede_editar()`). `app/expediente.php?id=N` (+ `&editar=1`), `auth/expediente.php` (guardar, historial_agregar, documento_subir, documento_eliminar) y `app/expediente_documento.php?id=N`; siempre con el club de la sesión, `integrante_obtener($id, $clubId)` y documentos por id Y club (IDOR). Tablas: `integrante_expedientes` (uno por integrante), `integrante_historial` (bitácora: no se edita ni se borra) e `integrante_documentos`. Teléfono, domicilio, CURP, licencia y notas van cifrados con `cifrado_cifrar()` (`EXPEDIENTE_CIFRADOS`); sin `APP_CLAVE` no se guardan. **Nunca** van a la auditoría: solo los nombres de los campos cambiados; consultar y descargar también se auditan. El historial lo escribe el sistema en alta, cargo, baja, reactivación, etapa y aprobación del club (`expediente_historial_registrar()` desde `integrantes.php` y `motoclubs.php`); a mano solo reconocimiento, sanción o nota. Documentos: PDF/JPG/PNG/WEBP (tipo por contenido, imágenes recodificadas sin EXIF), 5 MB, 20 por integrante, guardados cifrados como `hex32.cif` en `storage/expedientes` (`archivo_procesar(..., ['directorio' => EXPEDIENTE_DIR])`, después se borra el original) y entregados solo como adjunto con `no-store`. Vencimientos de licencia y documentos avisan 30 días antes (`expediente_avisos()`; la lista de integrantes muestra los vencidos). `@media print` deja el expediente en claro y oculta lo marcado `.no-imprimir`.
- Mi expediente y QR de emergencia (`perfil.propio.editar` → Administrador de Club, Oficial de Ruta, Miembro). `app/mi_expediente.php` + `auth/mi_expediente.php` (guardar_basicos, guardar_ficha, qr_activar, qr_opciones, qr_desactivar, qr_regenerar) y `app/mi_qr.php` (calcomanías para casco, pulsera y tarjeta, medidas en cm). **Quién edita qué lo decide `emergencia_objetivo()`**: sin `id`, la ficha propia (integrante activo de un club activo); con `?id=N`, solo la de un integrante SIN cuenta y solo quien edita expedientes; nadie captura la ficha de una persona con cuenta. Datos básicos propios (`EMERGENCIA_BASICOS`) pasan por `expediente_guardar()` sin tocar etapa, fechas del club ni notas. Tabla `integrante_emergencias`: sangre, alergias, padecimientos, medicamentos, indicaciones, seguro y contactos (JSON, máx. 3) cifrados con `cifrado_cifrar()`; la auditoría solo lleva nombres de campos. El QR apunta a `/e/CODIGO` (`.htaccess` → `emergencia.php`): código aleatorio de 12 caracteres sin confundibles (`EMERGENCIA_CODIGO_PATRON`), **solo con autorización expresa** (casilla; queda `qr_autorizado_en/_por`), solo las secciones elegidas (`qr_medica`, `qr_contactos`, `qr_seguro`; nombre, apodo y club siempre) y solo si el integrante sigue activo en un club activo (`emergencia_por_codigo()`). Regenerar cambia el código (los impresos dejan de servir); desactivar lo conserva. La página pública es noindex (`pagina_inicio(..., ['indexar' => false])` + `X-Robots-Tag`), sin caché, cuenta consultas y limita por IP los códigos inválidos (`intentos_acceso`, ámbito `emergencia`). El expediente del club muestra la ficha médica.
- Mis motos (`perfil.propio.editar`; mismo alcance que la ficha de emergencia: `emergencia_objetivo()`, con `?id=N` el club gestiona las de un integrante sin cuenta). `app/mis_motos.php` (lista en tarjetas; `?nueva=1` agrega, `?moto=M` edita) + `auth/mis_motos.php` (guardar, principal, eliminar) + `app/moto_foto.php?id=N` (foto descifrada al vuelo, `no-store`; la ven su dueño y quien consulta expedientes de su club). Tabla `integrante_motos`: hasta `MOTO_MAX` (10) por integrante, una `principal` (la primera lo es; al borrar la principal pasa a otra). Número de serie, de motor y póliza cifrados (`MOTO_CIFRADOS`); placa privada (nada de motos es público). Foto: `moto_foto_cifrar()` = `archivo_procesar()` en `EXPEDIENTE_DIR` (recodificada sin EXIF, 1600 px) + cifrado; nunca en `assets/uploads`. Siempre `moto_obtener($id, $integranteId)` o `moto_obtener_de_club($id, $clubId)` (IDOR). Seguro y tarjeta de circulación avisan 30 días antes (`moto_avisos()`) y cuentan en los vencidos de la lista de integrantes (`expediente_resumen_club()`). El expediente del club muestra la tabla de motos.
- Eventos y retos (`retos.gestionar` → superadmin: `admin/retos.php`, `admin/reto.php` (?nuevo=1, ?id=N, &editar=1), `admin/insignias.php` + `auth/retos.php`, `auth/insignias.php`; `retos.participar` → Administrador de Club, Oficial de Ruta, Miembro: `app/retos.php`, `app/insignias.php` + `auth/retos_participar.php`; migración 018). Tablas `insignias` (catálogo público: imagen propia en assets/uploads o dibujo SVG con forma, color e icono de `INSIGNIA_ICONOS` vía `insignia_html()`, solo atributos de presentación por la CSP; `icono_trazo()` da los trazos; para que un parche se vea en grande al darle clic usa `insignia_ampliable_html($insignia, $tamano, $detalle)` — un botón que abre el visor `<dialog>` de `app.js`, que recorre los parches del `[data-parches-grupo]` más cercano; nunca dentro de un `<a>`), `retos` (tipo evento/ruta, modalidad integrante/motoclub, inicio y fecha límite, parche; estatus borrador → publicado ↔ cerrado/cancelado según `RETO_TRANSICIONES`; solo se borran borradores sin participaciones), `reto_participaciones` (única por reto + integrante o club: columna calculada `participante`) e `insignias_otorgadas` (única por participación; revocar = eliminado 1 y volver a aprobar la reactiva). Modalidad integrante: cada quien se inscribe y envía su evidencia; modalidad motoclub: solo quien tiene `club.integrantes.gestionar` (el parche es del club). Inscripción mientras esté publicado y antes de la fecha límite; evidencia (foto, kilómetros, relato) solo entre inicio y fecha límite y mientras no esté aprobada. La foto va cifrada en `EXPEDIENTE_DIR` con `moto_foto_cifrar()` y se entrega por `app/reto_evidencia.php` (administración, quien participó, y el club si participó el club o quien gestiona integrantes). La administración aprueba (también sin evidencia, para pasar lista) o rechaza con motivo en `reto_revisar()` (transacción). Participaciones siempre por id Y club (`reto_participacion_de_club()`; IDOR). Es público: retos publicados o cerrados (`eventos.php`), parches, la vitrina del club en `club.php` (#parches) y la tabla de clubes (`insignia_tabla_clubes()`); de los integrantes fuera del club solo se cuenta cuántos, nunca nombres. Sin correos de aviso por ahora. **Mapa de la ruta** (migración 019; `retos.paradas` TEXT y `retos.ruta_trazo` MEDIUMTEXT): partida, llegada y paradas (hasta `RETO_PARADAS_MAX` = 8, una por renglón) son texto que puede terminar en coordenadas «(lat, lng)» con al menos 3 decimales (`reto_punto_parsear()`); solo los puntos con coordenadas salen en el mapa. El trazo viene de un GPX subido en el formulario (`reto_gpx_desde_subida()` → `reto_gpx_leer()`: rechaza DOCTYPE/ENTIDADES, `LIBXML_NONET`, trk/trkpt o rte/rtept, wpt con nombre llenan las paradas vacías, distancia vacía se calcula) y se guarda simplificado a `RETO_RUTA_MAX_PUNTOS` (Douglas-Peucker, `reto_ruta_simplificar()`); sin GPX nuevo el trazo no se toca, la casilla `quitar_trazo` lo borra; a la auditoría solo va «N puntos». `reto_ruta_html()` es el bloque «La ruta» compartido (eventos.php, app/retos.php, admin/reto.php): `div[data-ruta-mapa]` con JSON (lo dibuja `app.js` con Leaflet; nombres como texto, nunca HTML) + botón «Navegar en Google Maps» (`reto_google_maps_url()`: liga `maps/dir/?api=1` sin clave; origen/destino de las coordenadas del texto, si no del trazo, si no el texto; intermedios de las paradas o 3 puntos del trazo). La página carga Leaflet solo si `reto_ruta_tiene_mapa()`: `pagina_inicio(..., ['estilos' => [LEAFLET_CSS]])` + `pagina_fin([LEAFLET_CDN])`. No se usa Google Maps incrustado ni geocodificación (necesitan clave y servicios externos). **Por estado** (migración 020; `retos.estado` = principal, `retos.estados_extra` = otros que recorre separados por «|», en el orden del recorrido): `reto_estados()`/`reto_estados_texto()`/`reto_ubicacion_texto()`; filtro `?estado=` (un estado de `MOTOCLUB_ESTADOS` o `RETO_SIN_ESTADO` = libre o fuera de México, validado con `reto_filtro_estado()`) en `eventos.php` (mapa SVG por estado con `motoclub_mapa_svg(..., $sustantivo)` + lista), `app/retos.php` (chips `reto_estados_chips_html()`) y `admin/retos.php` (select); `reto_condicion_estado()` busca en el principal o en los extra. Un reto cuenta en cada estado que recorre (`reto_conteo_por_estado()`, solo publicados o cerrados). Al subir un GPX sin estados elegidos se detectan del trazo (`reto_estados_de_trazo()`: punto en polígono sobre `includes/datos/mexico_estados.php` con `RETO_PROYECCION`, que replica la proyección con que se generó ese archivo; si se regenera, recalcúlala).
- Eliminar (superadmin; migración 021): usuarios (`usuarios.eliminar`), motoclubs (`motoclub_eliminar()`), eventos y retos (`reto_eliminar()`) y parches (`insignia_eliminar()`); las tres últimas exigen además `reglas_es_superadmin()`. Siempre borrado lógico, en cualquier estatus y con efectos en cascada: club → integrantes eliminados y de baja (cuentas del club a Prospecto con sesiones cerradas, quedan libres), liga liberada, ficha/directorio/QR fuera; reto → participaciones eliminadas, evidencias borradas del disco y parches otorgados revocados; parche → revocado de las vitrinas y `retos.insignia_id` a NULL; cuenta → su integrante queda inactivo y sin `usuario_id` (`integrante_baja_por_cuenta_eliminada()`). La UI es `bloque_eliminar()` (`layout.php`): lista las consecuencias y pide escribir ELIMINAR; el endpoint lo comprueba con `validar_confirmacion_eliminar($_POST['confirmar'])`.
- Directorio y mapa: `motoclub_directorio_condicion()` arma el WHERE único (lista, conteo por estado y portada lo comparten). El mapa es SVG propio (`motoclub_mapa_svg()`, sin teselas ni servicios externos; las teselas de OSM solo las usa el mapa de la ruta de los retos); escala secuencial de un tono (`.mapa-nivel-0..4` = color-mix del primario) por cuartos del máximo; cada estado es un enlace que filtra y la lista «Estados con motoclubs» repite el dato en texto. Cuenta solo la sede principal (no capítulos). Mapa mundial: `motoclub_mapa_mundo_svg()` + `motoclub_directorio_por_pais()`; al elegir México (o un estado) baja a `motoclub_mapa_svg()` por estados.
- País: `motoclubs.pais` y `motoclub_capitulos.pais` (ISO alfa-2, `MOTOCLUB_PAIS_LOCAL` = MX por defecto). En México el estado es de `MOTOCLUB_ESTADOS`; en otro país es texto libre (campo `estado_otro`). Valida con `motoclub_ubicacion_validar()`, pinta los campos con `motoclub_ubicacion_html()` (app.js muestra el que aplica) y muestra la sede con `motoclub_sede()` (agrega el país si no es México). El filtro de estado implica México.
- 2FA por rol (`roles.exige_2fa`): los roles `es_admin` lo exigen siempre; los demás si la columna vale 1 (Administrador de Club de inicio). El superadmin lo cambia en Roles y permisos → tabla Roles. `Auth::exigeDosPasos()` decide; `APP_2FA_OBLIGATORIO=0` lo apaga solo en local.
- Documentos legales (permiso `legales.publicar`, solo superadmin): publicar = `legal_publicar()` inserta la versión N+1; **nunca** UPDATE ni DELETE sobre `documentos_legales` (una prueba lo verifica). El texto usa formato simple (`#`, `-`, `**`) y `legal_a_html()` escapa todo antes de dar formato: no se admite HTML. El registro exige aceptar las versiones vigentes y guarda cuáles en `legales_aceptaciones`; si se publica otra mientras alguien llena el formulario, debe aceptar de nuevo.
- Pagos (permiso `pagos.configurar`, solo superadmin): la configuración vive en la tabla `configuracion` (`pagos.<pasarela>.*`). Las llaves secretas se cifran: si agregas una, añádela a `PAGOS_PASARELAS` **y** a `CONFIGURACION_SENSIBLES` (una prueba lo verifica). Para cobrar usa `pagos_disponibles()`, `pagos_predeterminada()` y `pagos_credenciales($p)` (secretos descifrados: nunca a la vista, logs ni auditoría). El cobro debe usar el checkout/elementos alojados de la pasarela: el portal no recibe datos de tarjeta. Webhooks: `webhooks/<pasarela>.php` → `webhook_atender()`. Si hay secreto/llave de webhook la firma es obligatoria; sin ella solo se acepta lo que confirma la API. El estado SIEMPRE se toma de la API, nunca del aviso. Cada evento queda en `pagos_eventos` (único por pasarela + evento_id; los `error` se reintentan). **El módulo de cobros se conecta en `webhook_aplicar()`** (`includes/webhooks.php`): buscar el cobro por `referencia_externa`, comparar monto y moneda, marcarlo y devolver `procesado`.
- HTML enriquecido del usuario: `sanitizar_html()` antes de guardar y de mostrar.
- Redirecciones: solo `redirigir('ruta/interna.php')`; un `volver` del usuario pasa por `volver_seguro()`.
- Para fetch: `pbFetch(url, {method:'POST', body})` en `app.js` añade `X-CSRF-Token`.
- Formularios largos: `<form data-avisar-cambios>` hace que `app.js` avise antes de salir con cambios sin guardar (y muestra `[data-aviso-cambios]`). Lo usa `app/ficha.php`: un formulario principal con un solo «Guardar» (también desde el índice lateral con `form="ficha-form"`) y, aparte, galería, capítulos y liga, que se guardan al momento.

## Seguridad (resumen de dónde vive cada cosa)

| Tema | Dónde |
|---|---|
| Sesión (strict mode, cookies httponly/secure/samesite, expiración 30 min admin / 2 h / 12 h absoluta, revalidación por petición) | `seguridad.php`, `Auth::user()` |
| CSRF | `csrf_*` en `seguridad.php`, `post_exigir()` |
| Límite de intentos (5 / 15 min por IP y por cuenta, en BD) | `limite_*` |
| Contraseñas (bcrypt, rehash, 8–72 bytes, lista común, no correo/nombre, hash ficticio) | `contrasenas.php` |
| 2FA TOTP propio + respaldo, obligatorio para roles `es_admin` y los que tengan `roles.exige_2fa = 1` | `totp.php`, `Auth::restriccionPendiente()` |
| Reglas: no a uno mismo, siempre un superadmin, solo superadmin gestiona admins | `reglas.php` (+ transacción `FOR UPDATE` en `auth/usuarios.php`) |
| Cifrado de secretos (TOTP, SMTP) | `cifrado.php` (`APP_CLAVE`) |
| Cabeceras (CSP con nonce, XFO, nosniff, Referrer, Permissions, HSTS, no-store) | `cabeceras_enviar()` en `layout.php` |
| Errores (403/404/500/503 propios, nunca en pantalla en producción) | `errores_manejar()` en `bootstrap.php`, `pagina_error()` |

## Lista de verificación de despliegue (Hostinger)

- [ ] **HTTPS** activo (SSL de Hostinger). `.htaccess` ya fuerza HTTPS y quita `www.` para `puntobiker.com`.
- [ ] `database/.env` creado en el servidor con `APP_ENTORNO=produccion`, `APP_URL=https://puntobiker.com`, credenciales de MySQL de Hostinger y `APP_DEPURAR=0`.
- [ ] `APP_CLAVE` generada (`php database/generar_clave.php --escribir` por SSH) **y respaldada fuera del servidor**.
- [ ] PHP 8.2+ en hPanel con `sodium`, `gd`, `fileinfo`, `pdo_mysql`, `mbstring`, `dom`.
- [ ] `display_errors = Off` (hPanel → Configuración PHP). Los errores quedan en `storage/logs/php_errores.log`.
- [ ] Esquema: `php database/setup_schema.php`; primer superadmin: `php database/create_admin.php ...`; entrar y **activar 2FA**.
- [ ] Permisos de carpetas: archivos 644, carpetas 755; `database/.env` 600; `assets/uploads/`, `storage/logs/` y `storage/expedientes/` escribibles por PHP.
- [ ] Verificar que `https://puntobiker.com/database/.env`, `/includes/`, `/tests/`, `/storage/` y `/app/Core/` devuelven 404.
- [ ] Si el sitio NO está en la raíz del dominio, ajustar las rutas de `ErrorDocument` en `.htaccess`.
- [ ] Configurar SMTP en Admin → Configuración y enviar el correo de prueba.
- [ ] Pasarelas: registrar en cada panel `https://puntobiker.com/webhooks/<pasarela>.php` (sin `www.`: el `.htaccess` redirige y un POST redirigido se pierde), capturar el secreto/llave del webhook y revisar que llegue el aviso de prueba en Configuración → Pasarelas de pago.
- [ ] **Cron** (hPanel → Avanzado → Cron Jobs), diario: `/usr/bin/php /home/USUARIO/public_html/database/limpiar.php`.
- [ ] `php tests/run.php` en local antes de cada despliegue (exit 0).
- [ ] No subir `tests/`, `.git/`, `CLAUDE.md` ni `prompt-*.md` a producción (de todos modos están bloqueados).
- [ ] No subir `portal_motoclubs_ui_ejemplo/` (maqueta de referencia del diseño; trae datos ficticios y **no** está bloqueada por `.htaccess`).
