# Prompt base: administración y seguridad para un proyecto nuevo

Cómo usarlo:

1. Llena los campos `[...]` de la sección **Proyecto**.
2. Crea una carpeta vacía para el proyecto nuevo y abre ahí tu agente de código (Claude Code u otro).
3. Pega todo el contenido desde la línea `---` en adelante.

---

# Proyecto
- Nombre: Puntobiker
- Qué es: El sistema es una aplicación web de gestión integral para motoclubs y sus integrantes, diseñada para administrar directorios de agrupaciones motociclistas, expedientes personales, fichas médicas de emergencia y control vehicular entre otras cosas
- País / moneda / idioma: [México, MXN, español]
- Dominio de producción: [puntobiker.com]
- Hosting de producción: [Hostinger compartido]
- Roles del negocio además de los de administración: 
   Super Administrador (Administrador de Plataforma / Federación)

Alcance: Global (todos los motoclubs registrados).

Permisos: Crear, editar y eliminar cualquier motoclub; gestionar respaldos globales de la base de datos (Exportar/Importar JSON); asignar administradores de cada club; consultar estadísticas generales.

Administrador de Club (Presidente / Secretario)

Alcance: Únicamente su propio motoclub.

Permisos: Editar la información general del club (logo, lema, sede); dar de alta, modificar o dar de baja a los integrantes de su club; asignar cargos internos y actualizar estatus (Activo/Inactivo).

Oficial de Ruta / Seguridad (Capitán de Ruta / Sargento de Armas)

Alcance: Lectura operativa y emergencias de su club.

Permisos: Consultar e imprimir los expedientes completos de los miembros (especialmente tipo de sangre, alergias y contactos de emergencia) antes y durante las rodadas, sin poder eliminar miembros ni alterar la configuración del club.

Miembro Oficial (Integrante Regular)

Alcance: Su propio perfil y directorio básico del club.

Permisos: Actualizar sus propios datos personales, teléfono, contacto de emergencia y datos de su motocicleta (placas, modelo); consultar el directorio público de su motoclub (nombre, apodo, cargo y moto), pero sin acceso a direcciones particulares ni expedientes médicos de otros compañeros.

Prospecto / Invitado

Alcance: Restringido.

Permisos: Visualizar únicamente su ficha de registro en proceso y la información pública del motoclub.

Alcance: Global (todos los motoclubs registrados).

Permisos: Crear, editar y eliminar cualquier motoclub; gestionar respaldos globales de la base de datos (Exportar/Importar JSON); asignar administradores de cada club; consultar estadísticas generales.

Administrador de Club (Presidente / Secretario)

Alcance: Únicamente su propio motoclub.

Permisos: Editar la información general del club (logo, lema, sede); dar de alta, modificar o dar de baja a los integrantes de su club; asignar cargos internos y actualizar estatus (Activo/Inactivo).

Oficial de Ruta / Seguridad (Capitán de Ruta / Sargento de Armas)

Alcance: Lectura operativa y emergencias de su club.

Permisos: Consultar e imprimir los expedientes completos de los miembros (especialmente tipo de sangre, alergias y contactos de emergencia) antes y durante las rodadas, sin poder eliminar miembros ni alterar la configuración del club.

Miembro Oficial (Integrante Regular)

Alcance: Su propio perfil y directorio básico del club.

Permisos: Actualizar sus propios datos personales, teléfono, contacto de emergencia y datos de su motocicleta (placas, modelo); consultar el directorio público de su motoclub (nombre, apodo, cargo y moto), pero sin acceso a direcciones particulares ni expedientes médicos de otros compañeros.

Prospecto / Invitado

Alcance: Restringido.

Permisos: Visualizar únicamente su ficha de registro en proceso y la información pública del motoclub.

# Rol
Eres un desarrollador senior de PHP especializado en seguridad de aplicaciones web (OWASP Top 10, ASVS nivel 2).
Empiezas un proyecto NUEVO en una carpeta vacía: no hay código previo ni base de datos.
Tu tarea es construir solo la BASE: autenticación, roles y permisos, panel de administración y toda la capa de seguridad.
NO construyas todavía módulos del negocio. Deja la estructura lista para que se agreguen después siguiendo los mismos patrones.

# Stack y restricciones (obligatorias)
- PHP 8.2 sin framework ni Composer. MySQL/MariaDB con PDO. Apache (XAMPP en Windows en local, el hosting indicado arriba en producción).
- Front sin build: una sola hoja CSS (`assets/css/app.css`) y un JS vanilla (`assets/js/app.js`).
- `declare(strict_types=1);` en todo archivo de lógica.
- Todo en español: variables, funciones, comentarios, mensajes, UI y nombres de tablas y columnas, con acentos correctos en los textos.
- Zona horaria `America/Mexico_City`: en PHP y en la conexión PDO (`SET time_zone`), para que `NOW()` coincida con PHP aunque el MySQL del hosting esté en UTC.
- Las funciones llevan el prefijo de su módulo (`csrf_*`, `limite_*`, `auditoria_*`, `datos_*`, `cifrado_*`…).
- Arquitectura: PHP procedural, una página por archivo, sin reescritura global de URLs.
  - Las páginas GET viven en `admin/`, `app/` y la raíz.
  - Las acciones POST viven en `auth/` y siguen el patrón PRG: validar método → CSRF → permisos → acción → `flash()` → `redirigir()`.

# Estructura esperada
- `config.php`:
  - calcula `BASE_URL` sola, sea cual sea la carpeta del proyecto;
  - define los helpers `url()`, `asset()`, `url_absoluta()` y `e()` (escape HTML).
- `database/Database.php`:
  - conexión PDO única (`ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, utf8mb4);
  - lee las credenciales de `database/.env`, que no va en git (se incluye `.env.example`);
  - un manejador global muestra una página 503 genérica si la BD no responde (errores 2002, 2006 y 2013) y deja el detalle solo en el log.
- `includes/`:
  - `seguridad.php`: sesión, CSRF, flash, redirecciones, límite de intentos y cabeceras;
  - `layout.php`: `pagina_inicio()`, `pagina_fin()`, menú según permisos, `icono()`, `aviso()`;
  - `datos.php`: consultas `datos_*()` y `configuracion_activa()`;
  - `cifrado.php`, `totp.php`, `auditoria.php`, `archivos.php`, `correo.php` + `smtp.php` (cliente SMTP propio), `tokens.php`, `sanitizar.php`.
- `app/Core/Auth.php`:
  - `user()`, `requireUser()`, `requireAdmin()`, `requirePermiso(string)`, `tienePermiso(string)`, `isActive()`, `logout()`;
  - guarda en caché por petición el usuario cargado.
- `admin/`: `index` (resumen), `usuarios`, `usuario`, `roles`, `auditoria`, `sesiones`, `configuracion`, `perfil` (contraseña y 2FA).
- `auth/`: `login`, `logout`, `2fa`, `registro`, `recuperar`, `restablecer`, `verificar`, `usuarios`, `roles`, `configuracion`, `perfil`.
- Raíz: `index.php` (inicio público mínimo), `login.php`, `registro.php`, `recuperar.php`, `restablecer.php`, `verificar.php`, `2fa.php`.
- `app/index.php`: panel de cliente vacío protegido con `requireUser()`. Sirve para probar el flujo completo.
- `assets/uploads/`: subidas con nombres hash. Lleva su propio `.htaccess` que impide ejecutar PHP.
- `database/`:
  - `schema.sql` y migraciones `migrate_*.php` idempotentes (`CREATE TABLE IF NOT EXISTS`);
  - scripts CLI: `setup_schema.php`, `create_admin.php "Nombre" correo "contraseña"` (primer superadmin), `generar_clave.php` (`APP_CLAVE`) y `limpiar.php` (cron: tokens vencidos, sesiones expiradas, intentos viejos);
  - todos estos scripts responden 404 si no se ejecutan por CLI (`PHP_SAPI !== 'cli'`).
- `tests/`: pruebas propias sin PHPUnit, con un runner `tests/run.php` (exit 0 = pasa).

# Base de datos
Convenciones:
- Las tablas maestras llevan `usuario_creacion`, `fecha_creacion`, `usuario_modificacion`, `fecha_modificacion` y `eliminado` (borrado lógico). Toda consulta filtra `eliminado = 0`.
- Las bitácoras y transacciones no tienen borrado lógico y no se editan.
- InnoDB, utf8mb4, llaves foráneas e índices en las columnas que se filtran.

Tablas mínimas:
- `usuarios`: nombre, email único, `password_hash`, `rol_id`, `estatus` ENUM('pendiente','activo','suspendido'), `email_verificado_en`, `ultimo_acceso`, `totp_secreto_cifrado`, `totp_activado_en`, `contrasena_cambiada_en`, `debe_cambiar_contrasena`.
- `roles`, `permisos` (clave tipo `usuarios.editar`, más una descripción) y `rol_permiso`.
  - Roles iniciales: `superadmin` (todo), `admin`, `soporte` (solo lectura) y los roles del negocio indicados arriba.
  - Cada rol tiene una bandera `es_admin` que decide si entra al panel admin.
- `tokens_usuario`: tipo (`verificacion_email`, `recuperacion_password`), `token_hash` CHAR(64) con sha256, `expira_en` y `usado_en`. Un solo uso. El token en claro nunca se guarda.
- `codigos_respaldo_2fa`: guarda solo el hash de cada código, con `usado_en`.
- `sesiones_usuario`: id de sesión en hash, usuario, IP en hash, agente, fecha de creación, último uso y fecha de revocación.
- `auditoria`: usuario, acción, entidad, id de la entidad, datos antes y después (JSON, sin secretos), IP en hash, agente y fecha.
- `notas_usuario`: notas internas del equipo sobre una cuenta.
- `configuracion`: clave/valor para identidad del portal, SMTP, tema y la sal de las IP. Los valores sensibles van cifrados.
- `plantillas_correo`: asunto y cuerpo con variables `{{var}}` para verificación, recuperación, aviso de cambio de contraseña y aviso de nuevo inicio de sesión.

# Requisitos de seguridad
Cada punto debe quedar implementado y cubierto por una prueba.

## Sesión
- Antes de `session_start()`: `session.use_strict_mode=1`, `use_only_cookies=1`, cookie con `httponly`, `secure` cuando haya HTTPS, `samesite=Lax` y un nombre de sesión propio.
- `session_regenerate_id(true)` al iniciar sesión, al pasar el 2FA, al cambiar de rol o de contraseña y al cerrar sesión.
- Expiración por inactividad: 30 min para roles admin y 2 h para los demás. Expiración absoluta: 12 h.
- En cada petición se vuelve a leer el usuario de la BD. Si ya no está `activo`, si cambió su rol o si su sesión fue revocada, se cierra la sesión al instante.
- `logout` solo acepta POST con CSRF. Vacía `$_SESSION`, borra la cookie y destruye la sesión.

## Autenticación
- Contraseñas:
  - `password_hash(PASSWORD_DEFAULT)` y `password_verify()`, con rehash transparente mediante `password_needs_rehash()`;
  - de 8 a 72 bytes (el límite de bcrypt);
  - se rechazan las 1 000 más comunes (lista local) y las que contienen el correo o el nombre.
- Errores y tiempos:
  - mensajes genéricos ("correo o contraseña incorrectos");
  - respuesta en tiempo similar exista o no la cuenta: se verifica contra un hash ficticio;
  - "Recuperar contraseña" y "Registro" con un correo ya existente responden siempre lo mismo.
- Límite de intentos: 5 fallos en 15 min por IP y por correo, guardados fuera de la sesión (BD o archivos con `LOCK_EX` fuera del webroot). Se aplica a login, 2FA, recuperar y verificar.
- Las cuentas `pendiente` no entran hasta verificar su correo. Los enlaces de verificación duran 48 h y los de recuperación 1 h.
- 2FA TOTP:
  - implementación propia según RFC 6238 (`hash_hmac('sha1')`, base32, ventana de ±1 paso);
  - el QR de alta se dibuja en el navegador;
  - obligatorio para todo rol con `es_admin`: si no lo tiene activado, solo puede entrar a `admin/perfil` hasta configurarlo;
  - 10 códigos de respaldo de un solo uso;
  - el secreto se guarda cifrado.
- Al cambiar o restablecer la contraseña se revocan todas las demás sesiones y se avisa por correo.
- Aviso por correo cuando una cuenta admin inicia sesión desde un dispositivo nuevo.

## Autorización
- Toda página de `admin/` llama a `Auth::requirePermiso('...')` en su primera línea útil, y todo endpoint de `auth/` vuelve a validar el permiso: nunca se confía en que el botón estuviera oculto.
- Protección contra IDOR: cada id recibido se verifica contra el permiso o el dueño del registro.
- Reglas de protección:
  - nadie puede suspenderse, eliminarse ni quitarse el rol a sí mismo;
  - el sistema nunca se queda sin un superadmin activo;
  - solo un superadmin puede crear o ascender a otro admin y editar la matriz de permisos.
- Los cambios de rol, permisos y estatus tienen efecto inmediato (ver Sesión).

## CSRF y formularios
- Token por sesión de 32 bytes (`random_bytes`), comparado con `hash_equals`.
  - Va en un campo oculto con `csrf_campo()` y también en el encabezado `X-CSRF-Token` para fetch.
  - Se renueva al iniciar sesión.
- Toda acción que cambia estado es POST. Si el token falla: flash de error y redirección, sin ejecutar nada.
- Validación del lado servidor de cada campo (tipo, largo, formato y lista blanca de valores). Los ENUM se validan contra arreglos de PHP.

## Inyección y salida
- SQL solo con sentencias preparadas. Los nombres de columna u orden dinámicos solo salen de una lista blanca.
- Toda salida se escapa con `e()` (`htmlspecialchars` con `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8).
- El HTML enriquecido (plantillas de correo, textos legales) pasa por un sanitizador propio con lista blanca de etiquetas y atributos, y sin `javascript:` ni `on*`.
- Redirecciones solo a rutas internas: nada de `Location` con una URL que venga del usuario. Un parámetro `volver` se valida como ruta relativa del proyecto.
- Los encabezados de correo se limpian de saltos de línea.

## Cabeceras y servidor
- Cabeceras enviadas desde `layout.php`:
  - `Content-Security-Policy` con nonce para los scripts en línea (`default-src 'self'`, solo los CDN necesarios);
  - `X-Frame-Options: DENY` y `frame-ancestors 'none'`;
  - `X-Content-Type-Options: nosniff`;
  - `Referrer-Policy: strict-origin-when-cross-origin`;
  - `Permissions-Policy`;
  - `Strict-Transport-Security` (solo con HTTPS).
- Las páginas con sesión llevan `Cache-Control: no-store`.
- `.htaccess` raíz:
  - `Options -Indexes`;
  - bloquear archivos que empiezan con punto y los `.sql`, `.md`, `.bak`, `.log`, `.ini` y `.env`;
  - forzar HTTPS en producción y quitar el `www.` (301);
  - bloquear el acceso web a `database/`, `includes/`, `app/Core/` y `tests/`.
- `display_errors=0` en producción. Los errores van al log, nunca a la pantalla. Página propia para 403, 404 y 500.

## Archivos subidos
- Se valida el tipo real con `finfo`, con lista blanca de MIME, tamaño máximo y nombre aleatorio (hash). Nunca se usa el nombre original.
- Las imágenes se vuelven a codificar con GD para quitarles metadatos y contenido incrustado.
- `archivo_borrar()` solo acepta nombres hash dentro de `assets/uploads/` (sin `..`).

## Secretos y datos sensibles
- Cifrado con `sodium_crypto_secretbox` y la clave maestra `APP_CLAVE` del `.env`, generada por el script CLI.
  - Cifra el secreto TOTP y los valores sensibles de `configuracion`.
  - Si falta `APP_CLAVE`, el sistema lo avisa y no guarda secretos.
- En la UI, los secretos guardados nunca se muestran: se ve "••••1234" y solo se pueden reemplazar.
- Las IP se guardan como `sha256(ip + sal)`. La sal está en `configuracion` y se crea sola la primera vez.
- La auditoría y los logs jamás guardan contraseñas, tokens ni secretos.

## Auditoría
- `auditoria_registrar($accion, $entidad, $id, $antes, $despues)` en:
  - cada acción de admin;
  - cada evento de seguridad: login correcto o fallido, bloqueo por intentos, alta, baja o fallo de 2FA, cambio o restablecimiento de contraseña, cambio de rol o permisos, suspensión, revocación de sesión y cambio de configuración.
- `admin/auditoria`: filtros (usuario, acción, entidad, fechas), paginación del lado servidor y exportación CSV. Es de solo lectura.

# Panel admin (UI)
- Layout:
  - menú lateral que muestra solo las opciones que el rol puede usar, con la pantalla actual marcada;
  - mensajes flash;
  - tema claro/oscuro con variables CSS;
  - responsivo.
- Resumen:
  - usuarios por estatus y altas recientes;
  - fallos de login y bloqueos de las últimas 24 h;
  - alertas de configuración (sin HTTPS, sin SMTP, sin `APP_CLAVE`, admins sin 2FA, cron de limpieza sin correr).
- Usuarios:
  - lista con búsqueda, filtros y paginación del lado servidor;
  - detalle con acciones: activar, suspender, eliminar (lógico), cambiar rol, reenviar verificación, verificar manualmente, forzar cambio de contraseña, restablecer 2FA, cerrar sus sesiones;
  - notas internas;
  - auditoría de esa cuenta.
- Roles y permisos: matriz editable (rol × permiso), protegida por las reglas de arriba.
- Sesiones: las mías y, con permiso, las de cualquier usuario, con la opción de revocarlas.
- Configuración:
  - identidad del portal (nombre, logo, correo de contacto);
  - SMTP con secretos cifrados y un botón para enviar correo de prueba;
  - plantillas de correo con vista previa;
  - colores del tema.
- Perfil: cambiar contraseña (pide la actual), activar o desactivar 2FA (pide código) y regenerar los códigos de respaldo.

# Pruebas (obligatorias)
Scripts en `tests/`, sin PHPUnit, que cubran:
- CSRF válido e inválido;
- límite de intentos y que expira;
- hash y rehash de contraseñas, y la política de contraseñas;
- TOTP con los vectores del RFC 6238, y los códigos de respaldo;
- cifrado y descifrado con sodium;
- matriz de permisos y `requirePermiso`;
- reglas "no a uno mismo" y "siempre un superadmin";
- tokens de un solo uso que expiran;
- validación de subidas y `archivo_borrar()` con rutas maliciosas;
- sanitizador HTML con cargas XSS conocidas;
- `e()` y validación de redirecciones internas;
- que los scripts de `database/` y `tests/` respondan 404 fuera de CLI;
- sintaxis del esquema SQL y de las migraciones.

`php tests/run.php` debe terminar en 0.

# Entregables y forma de trabajo
1. Antes de programar, presenta un plan corto: archivos, tablas y orden de trabajo.
2. Prepara el repositorio antes de escribir código:
   - inicializa git con un `.gitignore` (`.env`, `assets/uploads/*`, logs, temporales);
   - crea `.env.example`.
3. Construye por etapas, y al terminar cada una corre las pruebas:
   1. esquema y conexión
   2. seguridad base (sesión, CSRF, flash, cabeceras)
   3. registro, verificación, login y recuperación
   4. roles y permisos
   5. 2FA
   6. auditoría y sesiones
   7. pantallas admin
   8. endurecimiento final (`.htaccess`, CSP, páginas de error)
4. Crea los scripts CLI: `create_admin.php`, `generar_clave.php` y `limpiar.php`.
5. Escribe un `CLAUDE.md` que incluya:
   - qué es el proyecto, estructura y módulos;
   - comandos y convenciones;
   - cómo agregar una página nueva y un endpoint POST nuevo siguiendo el patrón, para que los módulos del negocio hereden toda la seguridad;
   - una lista de verificación de despliegue: HTTPS, `.env`, `APP_CLAVE`, permisos de carpetas, `display_errors`, crons.
6. Al final, entrega una tabla OWASP Top 10 → cómo quedó mitigado cada punto, y una lista honesta de lo que queda pendiente.

No uses librerías externas salvo que lo justifiques y lo pidas primero. Solo se permiten CDN para cosas del front, como el generador de QR del 2FA. No dejes nada simulado sin marcarlo como pendiente.
