# Diccionario de datos · Puntobiker

> Archivo generado con `php database/diccionario.php` a partir de `information_schema` de la base `u350294101_puntobikerqa` el 12/12/2026 11:21. **No lo edites a mano:** cambia los `COMMENT` en `database/schema.sql` (y una migración) y vuelve a generarlo.

**29 tablas · 398 columnas** · Motor InnoDB · utf8mb4 · Zona horaria de fechas: America/Mexico_City

## Convenciones

- **PK** llave primaria · **FK** llave foránea · **UQ** valor único · **Nulo** = acepta NULL.
- **Maestra**: lleva `usuario_creacion`, `fecha_creacion`, `usuario_modificacion`, `fecha_modificacion` y `eliminado` (borrado lógico). Toda consulta filtra `eliminado = 0`.
- **Bitácora**: solo inserciones; no se edita ni se borra desde la aplicación.
- `usuario_creacion` / `usuario_modificacion` apuntan a `usuarios.id` como relación **lógica** (sin FK física).
- Ningún campo guarda contraseñas, tokens, secretos ni IP en claro: se guardan hashes o valores cifrados con `APP_CLAVE`.

## Índice

| Área | Tabla | Tipo | Columnas | Descripción |
|---|---|---|---:|---|
| Repositorio | [`archivos`](#archivos) | Maestra (borrado lógico) | 17 | Repositorio de imágenes y documentos PÚBLICOS del portal. Maestra. No apto para datos personales ni médicos |
| Bitácoras | [`auditoria`](#auditoria) | Bitácora (solo inserciones) | 10 | Bitácora de auditoría. Solo inserciones: no se edita ni se borra desde la aplicación |
| Bitácoras | [`intentos_acceso`](#intentos_acceso) | Bitácora (solo inserciones) | 4 | Fallos de acceso para el límite de intentos. Bitácora (limpiar.php borra los de más de 1 día) |
| Bitácoras | [`pagos_eventos`](#pagos_eventos) | Bitácora (solo inserciones) | 17 | Avisos (webhooks) recibidos de las pasarelas de pago, ya verificados. Bitácora: no se edita desde la app ni se borra con limpiar.php |
| Cuentas y acceso | [`codigos_respaldo_2fa`](#codigos_respaldo_2fa) | Transaccional / relación | 5 | Códigos de respaldo del 2FA. Regenerarlos borra los anteriores |
| Cuentas y acceso | [`legales_aceptaciones`](#legales_aceptaciones) | Bitácora (solo inserciones) | 5 | Qué versión de cada documento legal aceptó cada usuario y cuándo (evidencia de consentimiento). Bitácora: solo inserciones |
| Cuentas y acceso | [`notas_usuario`](#notas_usuario) | Maestra (borrado lógico) | 8 | Notas internas del equipo sobre una cuenta. Maestra |
| Cuentas y acceso | [`sesiones_usuario`](#sesiones_usuario) | Transaccional / relación | 8 | Sesiones iniciadas, para listarlas y revocarlas. También detecta dispositivos nuevos |
| Cuentas y acceso | [`tokens_usuario`](#tokens_usuario) | Transaccional / relación | 7 | Tokens de un solo uso para verificar correo y recuperar contraseña. Transaccional (limpiar.php borra los viejos) |
| Cuentas y acceso | [`usuarios`](#usuarios) | Maestra (borrado lógico) | 18 | Cuentas de acceso de todos los roles. Maestra |
| Configuración | [`configuracion`](#configuracion) | Transaccional / relación | 5 | Configuración del portal en clave-valor: identidad, SMTP, tema y sal de IP |
| Configuración | [`documentos_legales`](#documentos_legales) | Bitácora (solo inserciones) | 9 | Versiones publicadas de Términos y condiciones y Aviso de privacidad. Solo inserciones: una versión publicada nunca se edita ni se borra (historial) |
| Configuración | [`plantillas_correo`](#plantillas_correo) | Maestra (borrado lógico) | 13 | Plantillas de los correos del sistema. Maestra |
| Negocio | [`insignias`](#insignias) | Maestra (borrado lógico) | 13 | Catálogo de parches e insignias que se ganan en eventos y retos de ruta. Públicos. Maestra |
| Negocio | [`insignias_otorgadas`](#insignias_otorgadas) | Maestra (borrado lógico) | 12 | Parches e insignias ganados por integrantes o clubes (vitrina pública del club). Maestra |
| Negocio | [`integrantes`](#integrantes) | Maestra (borrado lógico) | 16 | Integrantes de cada motoclub, con o sin cuenta en el portal. Una cuenta pertenece a un solo motoclub. Maestra |
| Negocio | [`integrante_documentos`](#integrante_documentos) | Maestra (borrado lógico) | 15 | Documentos privados del expediente de cada integrante, cifrados en disco fuera de la carpeta pública. Se descargan solo con club.expedientes.ver. Maestra |
| Negocio | [`integrante_emergencias`](#integrante_emergencias) | Maestra (borrado lógico) | 24 | Ficha médica y de emergencia de cada integrante (datos cifrados) y su QR público para casco o pulsera. La captura el integrante. Maestra |
| Negocio | [`integrante_expedientes`](#integrante_expedientes) | Maestra (borrado lógico) | 18 | Expediente privado de cada integrante: datos personales (los sensibles cifrados), trayectoria y notas. Solo lo consulta quien tiene club.expedientes.ver en su club. Maestra |
| Negocio | [`integrante_historial`](#integrante_historial) | Transaccional / relación | 8 | Historial de cada integrante en su club (altas, bajas, cargos, etapas, reconocimientos, sanciones y notas). Bitácora: no se edita ni se borra |
| Negocio | [`integrante_motos`](#integrante_motos) | Maestra (borrado lógico) | 27 | Motocicletas de cada integrante: datos, placa, vigencias y foto (privados, series y póliza cifradas). Las captura el integrante. Maestra |
| Negocio | [`motoclubs`](#motoclubs) | Maestra (borrado lógico) | 51 | Directorio de motoclubs: solicitudes de alta y clubes aprobados por la administración. Maestra |
| Negocio | [`motoclub_capitulos`](#motoclub_capitulos) | Maestra (borrado lógico) | 11 | Capítulos o sedes adicionales de cada motoclub (públicos en su ficha). Maestra |
| Negocio | [`motoclub_fotos`](#motoclub_fotos) | Maestra (borrado lógico) | 11 | Galería pública de fotos de cada motoclub (rodadas, parches, playeras). Maestra |
| Negocio | [`retos`](#retos) | Maestra (borrado lógico) | 25 | Eventos y retos de ruta que publica el portal para ganar parches o insignias. Públicos al publicarse. Maestra |
| Negocio | [`reto_participaciones`](#reto_participaciones) | Maestra (borrado lógico) | 18 | Inscripciones y evidencias de integrantes o clubes en eventos y retos. Las valida la administración. Maestra |
| Roles y permisos | [`permisos`](#permisos) | Maestra (borrado lógico) | 9 | Catálogo de permisos. Maestra. Se crean por migración, no desde la interfaz |
| Roles y permisos | [`roles`](#roles) | Maestra (borrado lógico) | 12 | Catálogo de roles. Maestra. Define quién entra al panel de administración |
| Roles y permisos | [`rol_permiso`](#rol_permiso) | Transaccional / relación | 2 | Matriz rol x permiso. Una fila = el rol tiene ese permiso. Solo un superadmin la edita |

## Repositorio

### archivos

Repositorio de imágenes y documentos PÚBLICOS del portal. Maestra. No apto para datos personales ni médicos

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del archivo |
| 2 | `titulo` | `varchar(150)` | No | — |  | Título visible en el repositorio (por defecto, el nombre original sin extensión) |
| 3 | `descripcion` | `varchar(500)` | No | `` |  | Descripción o uso previsto del archivo (texto plano) |
| 4 | `tipo` | `enum('imagen','documento')` | No | — |  | imagen = JPG, PNG, WEBP o GIF recodificada con GD. documento = PDF, DOCX, XLSX, PPTX o CSV |
| 5 | `nombre_archivo` | `varchar(64)` | No | — | UQ | Nombre en disco dentro de assets/uploads: 32 hex aleatorios + extensión. Nunca se usa el nombre original |
| 6 | `nombre_original` | `varchar(200)` | No | — |  | Nombre con el que se subió, limpio. Solo se muestra y se usa al descargar |
| 7 | `mime` | `varchar(120)` | No | — |  | Tipo MIME real detectado con finfo (no el que declara el navegador) |
| 8 | `extension` | `varchar(10)` | No | — |  | Extensión asignada por el sistema según el tipo real |
| 9 | `tamano` | `int(10) unsigned` | No | — |  | Tamaño en bytes del archivo guardado (tras recodificar si es imagen) |
| 10 | `ancho` | `smallint(5) unsigned` | Sí | NULL |  | Ancho en píxeles (solo imágenes). Máximo 2560 tras recodificar |
| 11 | `alto` | `smallint(5) unsigned` | Sí | NULL |  | Alto en píxeles (solo imágenes). Máximo 2560 tras recodificar |
| 12 | `sha256` | `char(64)` | No | — |  | Huella sha256 del archivo guardado. Evita subir duplicados |
| 13 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que subió el archivo (relación lógica con usuarios.id) |
| 14 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de subida (America/Mexico_City) |
| 15 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que editó título o descripción, o lo eliminó (relación lógica con usuarios.id) |
| 16 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 17 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado (el archivo físico se borra del disco). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `tipo`: `imagen`, `documento`

**Índices**

- `ix_archivos_fecha` (Índice): `fecha_creacion`
- `ix_archivos_sha256` (Índice): `sha256`
- `ix_archivos_tipo` (Índice): `tipo`, `eliminado`
- `PRIMARY` (Llave primaria): `id`
- `uq_archivos_nombre` (Único): `nombre_archivo`

## Bitácoras

### auditoria

Bitácora de auditoría. Solo inserciones: no se edita ni se borra desde la aplicación

**Tipo:** Bitácora (solo inserciones) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `bigint(20) unsigned` auto | No | — | PK | Identificador interno del evento |
| 2 | `usuario_id` | `int(10) unsigned` | Sí | NULL |  | Quién hizo la acción (relación lógica con usuarios.id, sin FK para conservar el historial). NULL = anónimo o sistema |
| 3 | `accion` | `varchar(60)` | No | — |  | Evento (login_correcto, login_fallido, rol_cambiado, configuracion_cambiada...) |
| 4 | `entidad` | `varchar(60)` | No | `` |  | Tabla o concepto afectado (usuarios, roles, configuracion...) |
| 5 | `entidad_id` | `varchar(64)` | Sí | NULL |  | Identificador del registro afectado |
| 6 | `datos_antes` | `longtext` | Sí | NULL |  | Estado anterior relevante. Nunca contiene contraseñas, tokens ni secretos |
| 7 | `datos_despues` | `longtext` | Sí | NULL |  | Estado posterior relevante. Nunca contiene contraseñas, tokens ni secretos |
| 8 | `ip_hash` | `char(64)` | No | `` |  | sha256(IP + sal). Vacío si viene de la consola |
| 9 | `agente` | `varchar(255)` | No | `` |  | User-Agent del navegador, o cli |
| 10 | `fecha` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora del evento (America/Mexico_City) |

**Índices**

- `ix_auditoria_accion` (Índice): `accion`, `fecha`
- `ix_auditoria_entidad` (Índice): `entidad`, `entidad_id`
- `ix_auditoria_fecha` (Índice): `fecha`
- `ix_auditoria_usuario` (Índice): `usuario_id`, `fecha`
- `PRIMARY` (Llave primaria): `id`

### intentos_acceso

Fallos de acceso para el límite de intentos. Bitácora (limpiar.php borra los de más de 1 día)

**Tipo:** Bitácora (solo inserciones) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `bigint(20) unsigned` auto | No | — | PK | Identificador interno del intento |
| 2 | `ambito` | `varchar(30)` | No | — |  | Dónde ocurrió el fallo (login, 2fa, recuperar, verificar, registro, restablecer, perfil) |
| 3 | `clave_hash` | `char(64)` | No | — |  | sha256 de la IP (ya con hash y sal) o del correo o cuenta. Nunca en claro |
| 4 | `fecha` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora del fallo. Cuentan los de los últimos 15 minutos (5 = bloqueo) |

**Índices**

- `ix_intentos_busqueda` (Índice): `ambito`, `clave_hash`, `fecha`
- `ix_intentos_fecha` (Índice): `fecha`
- `PRIMARY` (Llave primaria): `id`

### pagos_eventos

Avisos (webhooks) recibidos de las pasarelas de pago, ya verificados. Bitácora: no se edita desde la app ni se borra con limpiar.php

**Tipo:** Bitácora (solo inserciones) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `bigint(20) unsigned` auto | No | — | PK | Identificador interno del aviso |
| 2 | `pasarela` | `enum('stripe','mercadopago','conekta')` | No | — |  | Pasarela que envió el aviso (webhook) |
| 3 | `evento_id` | `varchar(120)` | No | — |  | Identificador del evento en la pasarela (evt_ de Stripe, id de notificación de Mercado Pago o de evento de Conekta). Evita procesar dos veces |
| 4 | `tipo` | `varchar(80)` | No | — |  | Tipo de evento (checkout.session.completed, payment, order.paid...) |
| 5 | `modo` | `enum('prueba','produccion')` | Sí | NULL |  | Modo del evento según la pasarela (livemode) |
| 6 | `referencia` | `varchar(120)` | Sí | NULL |  | Identificador del pago u orden en la pasarela (cs_, pago de Mercado Pago, ord_ de Conekta) |
| 7 | `referencia_externa` | `varchar(120)` | Sí | NULL |  | Referencia propia del portal enviada al crear el cobro (client_reference_id, external_reference o metadata.referencia) |
| 8 | `estado` | `varchar(40)` | Sí | NULL |  | Estado del pago CONFIRMADO con la API de la pasarela (paid, approved, pending...), no el del aviso |
| 9 | `monto` | `decimal(12,2)` | Sí | NULL |  | Monto confirmado con la API, en unidades (no centavos) |
| 10 | `moneda` | `char(3)` | Sí | NULL |  | Moneda ISO 4217 en mayúsculas (MXN) |
| 11 | `firma` | `enum('valida','no_configurada')` | No | — |  | valida = firma verificada con el secreto o llave del webhook. no_configurada = sin secreto: se aceptó solo porque la API confirmó el evento |
| 12 | `resultado` | `enum('registrado','procesado','ignorado','error')` | No | — |  | registrado = verificado y guardado (aún sin módulo de cobros). procesado = aplicado a un cobro. ignorado = no aplica (modo distinto, prueba, tipo no usado). error = falló y se acepta reintento |
| 13 | `detalle` | `varchar(500)` | No | `` |  | Explicación del resultado para el administrador (sin datos de tarjeta ni secretos) |
| 14 | `intentos` | `smallint(5) unsigned` | No | `1` |  | Veces que llegó el aviso mientras su resultado era error |
| 15 | `ip_hash` | `char(64)` | No | `` |  | sha256 con sal de la IP de origen. Nunca en claro |
| 16 | `fecha_recepcion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora en que llegó el primer aviso (America/Mexico_City) |
| 17 | `fecha_procesado` | `datetime` | Sí | NULL |  | Fecha y hora del último procesamiento |

**Valores permitidos**

- `pasarela`: `stripe`, `mercadopago`, `conekta`
- `modo`: `prueba`, `produccion`
- `firma`: `valida`, `no_configurada`
- `resultado`: `registrado`, `procesado`, `ignorado`, `error`

**Índices**

- `ix_pagos_eventos_externa` (Índice): `referencia_externa`
- `ix_pagos_eventos_fecha` (Índice): `fecha_recepcion`
- `ix_pagos_eventos_referencia` (Índice): `pasarela`, `referencia`
- `PRIMARY` (Llave primaria): `id`
- `uq_pagos_eventos_evento` (Único): `pasarela`, `evento_id`

## Cuentas y acceso

### codigos_respaldo_2fa

Códigos de respaldo del 2FA. Regenerarlos borra los anteriores

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del código |
| 2 | `usuario_id` | `int(10) unsigned` | No | — | FK | Dueño del código (FK usuarios.id) → [`usuarios.id`](#usuarios) |
| 3 | `codigo_hash` | `char(64)` | No | — |  | sha256 del código normalizado (10 caracteres). El código en claro solo se muestra una vez al usuario |
| 4 | `usado_en` | `datetime` | Sí | NULL |  | Cuándo se usó. NULL = disponible. Un solo uso |
| 5 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de generación (se generan 10 a la vez) |

**Índices**

- `ix_respaldo_usuario` (Índice): `usuario_id`, `usado_en`
- `PRIMARY` (Llave primaria): `id`

**Llaves foráneas**

- `fk_respaldo_usuario`: `usuario_id` → `usuarios.id` (al borrar: CASCADE, al actualizar: RESTRICT)

### legales_aceptaciones

Qué versión de cada documento legal aceptó cada usuario y cuándo (evidencia de consentimiento). Bitácora: solo inserciones

**Tipo:** Bitácora (solo inserciones) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `bigint(20) unsigned` auto | No | — | PK | Identificador interno de la aceptación |
| 2 | `usuario_id` | `int(10) unsigned` | No | — | FK | Usuario que aceptó → [`usuarios.id`](#usuarios) |
| 3 | `documento_id` | `int(10) unsigned` | No | — | FK | Versión exacta aceptada (documentos_legales.id) → [`documentos_legales.id`](#documentos_legales) |
| 4 | `fecha` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de la aceptación (America/Mexico_City) |
| 5 | `ip_hash` | `char(64)` | No | `` |  | sha256 con sal de la IP desde la que aceptó. Nunca en claro |

**Índices**

- `ix_legales_aceptaciones_documento` (Índice): `documento_id`
- `PRIMARY` (Llave primaria): `id`
- `uq_legales_aceptaciones` (Único): `usuario_id`, `documento_id`

**Llaves foráneas**

- `fk_aceptaciones_documento`: `documento_id` → `documentos_legales.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_aceptaciones_usuario`: `usuario_id` → `usuarios.id` (al borrar: CASCADE, al actualizar: RESTRICT)

### notas_usuario

Notas internas del equipo sobre una cuenta. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la nota |
| 2 | `usuario_id` | `int(10) unsigned` | No | — | FK | Cuenta sobre la que trata la nota (FK usuarios.id) → [`usuarios.id`](#usuarios) |
| 3 | `nota` | `text` | No | — |  | Texto de la nota (1 a 2000 caracteres). Solo visible para el equipo |
| 4 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Autor de la nota (relación lógica con usuarios.id) |
| 5 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación |
| 6 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó la nota (relación lógica con usuarios.id) |
| 7 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 8 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada. Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_notas_usuario` (Índice): `usuario_id`, `eliminado`
- `PRIMARY` (Llave primaria): `id`

**Llaves foráneas**

- `fk_notas_usuario`: `usuario_id` → `usuarios.id` (al borrar: CASCADE, al actualizar: RESTRICT)

### sesiones_usuario

Sesiones iniciadas, para listarlas y revocarlas. También detecta dispositivos nuevos

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la sesión |
| 2 | `usuario_id` | `int(10) unsigned` | No | — | FK | Usuario de la sesión (FK usuarios.id) → [`usuarios.id`](#usuarios) |
| 3 | `sesion_hash` | `char(64)` | No | — | UQ | sha256 del id de sesión PHP. Se actualiza al regenerar el id |
| 4 | `ip_hash` | `char(64)` | No | — |  | sha256(IP + sal). La IP nunca se guarda en claro |
| 5 | `agente` | `varchar(255)` | No | `` |  | User-Agent del navegador (recortado a 255) |
| 6 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Inicio de la sesión |
| 7 | `ultimo_uso` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Última petición (se actualiza como máximo una vez por minuto) |
| 8 | `revocada_en` | `datetime` | Sí | NULL |  | Cuándo se cerró o revocó. NULL = vigente. Una sesión revocada se cierra en la siguiente petición |

**Índices**

- `ix_sesiones_ultimo_uso` (Índice): `ultimo_uso`
- `ix_sesiones_usuario` (Índice): `usuario_id`, `revocada_en`
- `PRIMARY` (Llave primaria): `id`
- `uq_sesiones_hash` (Único): `sesion_hash`

**Llaves foráneas**

- `fk_sesiones_usuario`: `usuario_id` → `usuarios.id` (al borrar: CASCADE, al actualizar: RESTRICT)

### tokens_usuario

Tokens de un solo uso para verificar correo y recuperar contraseña. Transaccional (limpiar.php borra los viejos)

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del token |
| 2 | `usuario_id` | `int(10) unsigned` | No | — | FK | Dueño del token (FK usuarios.id) → [`usuarios.id`](#usuarios) |
| 3 | `tipo` | `enum('verificacion_email','recuperacion_password')` | No | — |  | verificacion_email = enlace de alta (48 h). recuperacion_password = enlace para restablecer contraseña (1 h) |
| 4 | `token_hash` | `char(64)` | No | — | UQ | sha256 del token en hexadecimal. El token en claro solo viaja en el correo |
| 5 | `expira_en` | `datetime` | No | — |  | Vencimiento. Después de esta fecha el token no sirve |
| 6 | `usado_en` | `datetime` | Sí | NULL |  | Cuándo se usó o invalidó. NULL = vigente. Un solo uso |
| 7 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de emisión |

**Valores permitidos**

- `tipo`: `verificacion_email`, `recuperacion_password`

**Índices**

- `ix_tokens_expira` (Índice): `expira_en`
- `ix_tokens_usuario_tipo` (Índice): `usuario_id`, `tipo`
- `PRIMARY` (Llave primaria): `id`
- `uq_tokens_hash` (Único): `token_hash`

**Llaves foráneas**

- `fk_tokens_usuario`: `usuario_id` → `usuarios.id` (al borrar: CASCADE, al actualizar: RESTRICT)

### usuarios

Cuentas de acceso de todos los roles. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del usuario |
| 2 | `nombre` | `varchar(120)` | No | — |  | Nombre completo (letras, espacios, punto, guion y apóstrofo) |
| 3 | `email` | `varchar(190)` | No | — | UQ | Correo de acceso, guardado en minúsculas. Único incluso entre cuentas eliminadas |
| 4 | `password_hash` | `varchar(255)` | No | — |  | Hash de la contraseña con password_hash (bcrypt). Nunca se guarda la contraseña |
| 5 | `rol_id` | `int(10) unsigned` | No | — | FK | Rol de la cuenta (FK roles.id). Cambiarlo cierra sus sesiones → [`roles.id`](#roles) |
| 6 | `estatus` | `enum('pendiente','activo','suspendido')` | No | `pendiente` |  | pendiente = falta verificar el correo. activo = puede entrar. suspendido = bloqueada por un administrador |
| 7 | `email_verificado_en` | `datetime` | Sí | NULL |  | Cuándo se verificó el correo (enlace, restablecimiento o verificación manual). NULL = sin verificar |
| 8 | `ultimo_acceso` | `datetime` | Sí | NULL |  | Último inicio de sesión correcto |
| 9 | `totp_secreto_cifrado` | `varchar(255)` | Sí | NULL |  | Secreto TOTP del 2FA cifrado con APP_CLAVE (sodium secretbox, formato v1:base64). Nunca en claro |
| 10 | `totp_activado_en` | `datetime` | Sí | NULL |  | Cuándo se activó el 2FA. NULL = 2FA desactivado |
| 11 | `totp_ultimo_paso` | `bigint(20)` | Sí | NULL |  | Último paso TOTP aceptado (tiempo/30 s). Impide reutilizar el mismo código |
| 12 | `contrasena_cambiada_en` | `datetime` | Sí | NULL |  | Último cambio o restablecimiento de contraseña |
| 13 | `debe_cambiar_contrasena` | `tinyint(1)` | No | `0` |  | 1 = en su próximo acceso solo puede ir a su perfil hasta cambiar la contraseña |
| 14 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó la cuenta (relación lógica con usuarios.id). Igual al propio id si se registró solo. NULL = consola |
| 15 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de alta (America/Mexico_City) |
| 16 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó la cuenta (relación lógica con usuarios.id) |
| 17 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 18 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada (no puede entrar). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `estatus`: `pendiente`, `activo`, `suspendido`

**Índices**

- `ix_usuarios_estatus` (Índice): `estatus`, `eliminado`
- `ix_usuarios_fecha_creacion` (Índice): `fecha_creacion`
- `ix_usuarios_rol` (Índice): `rol_id`
- `PRIMARY` (Llave primaria): `id`
- `uq_usuarios_email` (Único): `email`

**Llaves foráneas**

- `fk_usuarios_rol`: `rol_id` → `roles.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

**Referenciada por:** `codigos_respaldo_2fa.usuario_id`, `integrantes.usuario_id`, `legales_aceptaciones.usuario_id`, `motoclubs.solicitante_id`, `notas_usuario.usuario_id`, `sesiones_usuario.usuario_id`, `tokens_usuario.usuario_id`

## Configuración

### configuracion

Configuración del portal en clave-valor: identidad, SMTP, tema y sal de IP

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `clave` | `varchar(80)` | No | — | PK | Clave con formato area.nombre (portal.nombre, smtp.host, tema.color_primario, seguridad.sal_ip...) |
| 2 | `valor` | `text` | No | — |  | Valor. Si cifrado = 1 contiene el texto cifrado (v1:base64) y la interfaz solo muestra la máscara |
| 3 | `cifrado` | `tinyint(1)` | No | `0` |  | 1 = valor cifrado con APP_CLAVE (secretos como smtp.contrasena) |
| 4 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que cambió el valor (relación lógica con usuarios.id) |
| 5 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora del último cambio |

**Índices**

- `PRIMARY` (Llave primaria): `clave`

### documentos_legales

Versiones publicadas de Términos y condiciones y Aviso de privacidad. Solo inserciones: una versión publicada nunca se edita ni se borra (historial)

**Tipo:** Bitácora (solo inserciones) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la versión |
| 2 | `tipo` | `enum('terminos','privacidad')` | No | — |  | terminos = Términos y condiciones. privacidad = Aviso de privacidad (LFPDPPP) |
| 3 | `version` | `smallint(5) unsigned` | No | — |  | Número consecutivo por tipo (1, 2, 3...). La más alta es la vigente |
| 4 | `titulo` | `varchar(150)` | No | — |  | Título mostrado en la página pública |
| 5 | `contenido` | `mediumtext` | No | — |  | Texto fuente en formato simple (# títulos, - listas, **negritas**). Se convierte a HTML escapando todo al mostrarse |
| 6 | `resumen_cambios` | `varchar(500)` | No | `` |  | Qué cambió respecto a la versión anterior (obligatorio desde la versión 2) |
| 7 | `sha256` | `char(64)` | No | — |  | Huella del contenido. Impide publicar una versión idéntica a la vigente |
| 8 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que publicó la versión (relación lógica con usuarios.id) |
| 9 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de publicación = inicio de vigencia (America/Mexico_City) |

**Valores permitidos**

- `tipo`: `terminos`, `privacidad`

**Índices**

- `ix_documentos_legales_fecha` (Índice): `tipo`, `fecha_creacion`
- `PRIMARY` (Llave primaria): `id`
- `uq_documentos_legales_version` (Único): `tipo`, `version`

**Referenciada por:** `legales_aceptaciones.documento_id`

### plantillas_correo

Plantillas de los correos del sistema. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la plantilla |
| 2 | `clave` | `varchar(60)` | No | — | UQ | Clave con la que el código busca la plantilla (minúsculas, números y guion bajo). No cambia en las de sistema |
| 3 | `nombre` | `varchar(120)` | No | — |  | Nombre visible en la configuración |
| 4 | `descripcion` | `varchar(255)` | No | `` |  | Para qué se usa la plantilla y cuándo se envía |
| 5 | `sistema` | `tinyint(1)` | No | `0` |  | 1 = la usa el código del portal: no se elimina ni cambia su clave o variables. 0 = creada por un administrador |
| 6 | `asunto` | `varchar(200)` | No | — |  | Asunto del correo. Admite variables {{var}} |
| 7 | `cuerpo_html` | `mediumtext` | No | — |  | Cuerpo HTML limpiado con el sanitizador de lista blanca. Admite variables {{var}} que se escapan al enviar |
| 8 | `variables` | `varchar(255)` | No | `` |  | Variables disponibles separadas por coma (informativo para quien edita) |
| 9 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id). NULL = semilla |
| 10 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación |
| 11 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que editó la plantilla (relación lógica con usuarios.id) |
| 12 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última edición |
| 13 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada. Toda consulta filtra eliminado = 0 |

**Índices**

- `PRIMARY` (Llave primaria): `id`
- `uq_plantillas_clave` (Único): `clave`

## Negocio

### insignias

Catálogo de parches e insignias que se ganan en eventos y retos de ruta. Públicos. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del parche o insignia |
| 2 | `nombre` | `varchar(80)` | No | — |  | Nombre visible (por ejemplo, Ruta de los Volcanes 2026) |
| 3 | `descripcion` | `varchar(300)` | No | `` |  | Qué reconoce o cómo se gana |
| 4 | `clase` | `enum('parche','insignia')` | No | `parche` |  | parche = reconocimiento físico o bordado de un evento o ruta. insignia = logro digital |
| 5 | `forma` | `enum('circulo','escudo','hexagono','rombo')` | No | `circulo` |  | Silueta con la que se dibuja cuando no tiene imagen |
| 6 | `color` | `char(7)` | No | `#ff5500` |  | Color de fondo en hexadecimal (#rrggbb) del dibujo generado |
| 7 | `icono` | `varchar(20)` | No | `moto` |  | Icono del dibujo generado (lista blanca INSIGNIA_ICONOS) |
| 8 | `imagen` | `varchar(80)` | Sí | NULL |  | Imagen propia en assets/uploads (nombre hash). Es pública. NULL = se dibuja con forma, color e icono |
| 9 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 10 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 11 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 12 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 13 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada por el superadmin (se retira de las vitrinas y los retos quedan sin parche). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `clase`: `parche`, `insignia`
- `forma`: `circulo`, `escudo`, `hexagono`, `rombo`

**Índices**

- `ix_insignias_eliminado` (Índice): `eliminado`, `nombre`
- `PRIMARY` (Llave primaria): `id`

**Referenciada por:** `insignias_otorgadas.insignia_id`, `retos.insignia_id`

### insignias_otorgadas

Parches e insignias ganados por integrantes o clubes (vitrina pública del club). Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del otorgamiento |
| 2 | `insignia_id` | `int(10) unsigned` | No | — | FK | Parche o insignia ganada (FK insignias.id) → [`insignias.id`](#insignias) |
| 3 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Club que la ganó o club del integrante al ganarla (FK motoclubs.id) → [`motoclubs.id`](#motoclubs) |
| 4 | `integrante_id` | `int(10) unsigned` | Sí | NULL | FK | Integrante que la ganó (FK integrantes.id). NULL = la ganó el club → [`integrantes.id`](#integrantes) |
| 5 | `reto_id` | `int(10) unsigned` | Sí | NULL | FK | Evento o reto en que se ganó (FK retos.id) → [`retos.id`](#retos) |
| 6 | `participacion_id` | `int(10) unsigned` | Sí | NULL | UQ FK | Participación aprobada que la otorgó (FK reto_participaciones.id). Única → [`reto_participaciones.id`](#reto_participaciones) |
| 7 | `otorgada_en` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora en que se otorgó |
| 8 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que la otorgó (relación lógica con usuarios.id) |
| 9 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 10 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que la revocó (relación lógica con usuarios.id) |
| 11 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la revocación |
| 12 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = revocada. Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_otorgadas_club` (Índice): `motoclub_id`, `eliminado`
- `ix_otorgadas_insignia` (Índice): `insignia_id`
- `ix_otorgadas_integrante` (Índice): `integrante_id`, `eliminado`
- `ix_otorgadas_reto` (Índice): `reto_id`
- `PRIMARY` (Llave primaria): `id`
- `uq_otorgadas_participacion` (Único): `participacion_id`

**Llaves foráneas**

- `fk_otorgadas_insignia`: `insignia_id` → `insignias.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_otorgadas_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_otorgadas_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_otorgadas_participacion`: `participacion_id` → `reto_participaciones.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_otorgadas_reto`: `reto_id` → `retos.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### integrantes

Integrantes de cada motoclub, con o sin cuenta en el portal. Una cuenta pertenece a un solo motoclub. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del integrante |
| 2 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Motoclub al que pertenece (FK motoclubs.id) → [`motoclubs.id`](#motoclubs) |
| 3 | `usuario_id` | `int(10) unsigned` | Sí | NULL | FK | Cuenta del portal ligada (FK usuarios.id). NULL = integrante capturado por su club, sin cuenta → [`usuarios.id`](#usuarios) |
| 4 | `usuario_vigente` | `int(10) unsigned` | Sí | NULL | UQ | Columna calculada: usuario_id mientras el integrante esté activo y no eliminado. Su índice único impide que una cuenta pertenezca a más de un motoclub. Al darlo de baja la cuenta queda libre |
| 5 | `nombre` | `varchar(120)` | No | — |  | Nombre completo del integrante |
| 6 | `apodo` | `varchar(60)` | No | `` |  | Apodo o nombre de ruta (opcional) |
| 7 | `cargo` | `varchar(60)` | No | `` |  | Cargo dentro del club (Presidente, Secretario, Capitán de ruta...). Vacío = integrante sin cargo |
| 8 | `estatus` | `enum('activo','inactivo')` | No | `activo` |  | activo = integrante vigente del club. inactivo = dado de baja por el club |
| 9 | `correo_invitacion` | `varchar(190)` | No | `` |  | Correo al que se envió la invitación para ligar una cuenta (minúsculas). Vacío = sin invitación pendiente |
| 10 | `invitacion_hash` | `char(64)` | Sí | NULL | UQ | sha256 del token de invitación (el token en claro solo viaja en el correo). NULL = sin invitación pendiente |
| 11 | `invitacion_vence` | `datetime` | Sí | NULL |  | Vencimiento de la invitación (7 días tras enviarla) |
| 12 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 13 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de alta (America/Mexico_City) |
| 14 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 15 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 16 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `estatus`: `activo`, `inactivo`

**Índices**

- `ix_integrantes_club` (Índice): `motoclub_id`, `eliminado`
- `ix_integrantes_usuario` (Índice): `usuario_id`
- `PRIMARY` (Llave primaria): `id`
- `uq_integrantes_invitacion` (Único): `invitacion_hash`
- `uq_integrantes_usuario_vigente` (Único): `usuario_vigente`

**Llaves foráneas**

- `fk_integrantes_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_integrantes_usuario`: `usuario_id` → `usuarios.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

**Referenciada por:** `insignias_otorgadas.integrante_id`, `integrante_documentos.integrante_id`, `integrante_emergencias.integrante_id`, `integrante_expedientes.integrante_id`, `integrante_historial.integrante_id`, `integrante_motos.integrante_id`, `reto_participaciones.integrante_id`

### integrante_documentos

Documentos privados del expediente de cada integrante, cifrados en disco fuera de la carpeta pública. Se descargan solo con club.expedientes.ver. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del documento |
| 2 | `integrante_id` | `int(10) unsigned` | No | — | FK | Integrante dueño del documento (FK integrantes.id) → [`integrantes.id`](#integrantes) |
| 3 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Club del integrante (FK motoclubs.id). Acota las consultas al club → [`motoclubs.id`](#motoclubs) |
| 4 | `tipo` | `enum('identificacion','licencia','tarjeta_circulacion','seguro','responsiva','otro')` | No | — |  | Tipo de documento |
| 5 | `descripcion` | `varchar(150)` | No | `` |  | Descripción breve (opcional) |
| 6 | `vence` | `date` | Sí | NULL |  | Vigencia del documento (licencia, seguro). NULL = no vence o no se capturó |
| 7 | `archivo` | `char(36)` | No | — | UQ | Nombre del archivo cifrado en storage/expedientes (hash de 32 hex + .cif). Nunca es público |
| 8 | `nombre_original` | `varchar(200)` | No | — |  | Nombre original del archivo (para la descarga) |
| 9 | `mime` | `varchar(100)` | No | — |  | Tipo MIME real (detectado por contenido): PDF o imagen |
| 10 | `tamano` | `int(10) unsigned` | No | — |  | Tamaño en bytes del archivo sin cifrar |
| 11 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que lo subió (relación lógica con usuarios.id) |
| 12 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de subida (America/Mexico_City) |
| 13 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 14 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 15 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado (el archivo cifrado se borra del disco). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `tipo`: `identificacion`, `licencia`, `tarjeta_circulacion`, `seguro`, `responsiva`, `otro`

**Índices**

- `ix_documentos_club` (Índice): `motoclub_id`
- `ix_documentos_integrante` (Índice): `integrante_id`, `eliminado`
- `PRIMARY` (Llave primaria): `id`
- `uq_documentos_archivo` (Único): `archivo`

**Llaves foráneas**

- `fk_documentos_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_documentos_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### integrante_emergencias

Ficha médica y de emergencia de cada integrante (datos cifrados) y su QR público para casco o pulsera. La captura el integrante. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la ficha de emergencia |
| 2 | `integrante_id` | `int(10) unsigned` | No | — | UQ FK | Integrante dueño de la ficha (FK integrantes.id). Una por integrante → [`integrantes.id`](#integrantes) |
| 3 | `sangre_cifrado` | `text` | Sí | NULL |  | Tipo de sangre cifrado con APP_CLAVE. NULL = no capturado |
| 4 | `alergias_cifrado` | `text` | Sí | NULL |  | Alergias (medicamentos, alimentos, picaduras) cifradas con APP_CLAVE |
| 5 | `padecimientos_cifrado` | `text` | Sí | NULL |  | Padecimientos o condiciones médicas cifrados con APP_CLAVE |
| 6 | `medicamentos_cifrado` | `text` | Sí | NULL |  | Medicamentos que toma cifrados con APP_CLAVE |
| 7 | `indicaciones_cifrado` | `text` | Sí | NULL |  | Indicaciones para quien lo atienda (por ejemplo, lentes de contacto o prótesis) cifradas con APP_CLAVE |
| 8 | `seguro_cifrado` | `text` | Sí | NULL |  | Seguro de gastos médicos (aseguradora, póliza y teléfono) cifrado con APP_CLAVE |
| 9 | `contactos_cifrado` | `text` | Sí | NULL |  | Contactos de emergencia (hasta 3, JSON con nombre, parentesco y teléfono) cifrados con APP_CLAVE |
| 10 | `donador` | `enum('','si','no')` | No | `` |  | Donador de órganos: si, no o vacío = no indicado |
| 11 | `qr_codigo` | `char(12)` | Sí | NULL | UQ | Código aleatorio de la liga pública del QR (/e/CODIGO). NULL = nunca se activó. Al regenerarlo el anterior deja de servir |
| 12 | `qr_activo` | `tinyint(1)` | No | `0` |  | 1 = la liga del QR muestra la ficha. 0 = desactivada |
| 13 | `qr_medica` | `tinyint(1)` | No | `1` |  | 1 = el QR muestra los datos médicos (sangre, alergias, padecimientos, medicamentos, indicaciones, donador) |
| 14 | `qr_contactos` | `tinyint(1)` | No | `1` |  | 1 = el QR muestra los contactos de emergencia |
| 15 | `qr_seguro` | `tinyint(1)` | No | `0` |  | 1 = el QR muestra el seguro médico |
| 16 | `qr_autorizado_en` | `datetime` | Sí | NULL |  | Fecha y hora en que se autorizó publicar la ficha en el QR (consentimiento) |
| 17 | `qr_autorizado_por` | `int(10) unsigned` | Sí | NULL |  | Usuario que dio la autorización: el propio integrante o, si no tiene cuenta, el Administrador de Club (relación lógica con usuarios.id) |
| 18 | `qr_consultas` | `int(10) unsigned` | No | `0` |  | Veces que se ha abierto la liga del QR |
| 19 | `qr_ultima_consulta` | `datetime` | Sí | NULL |  | Fecha y hora de la última vez que se abrió la liga del QR |
| 20 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 21 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 22 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 23 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 24 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `donador`: ``, `si`, `no`

**Índices**

- `PRIMARY` (Llave primaria): `id`
- `uq_emergencias_codigo` (Único): `qr_codigo`
- `uq_emergencias_integrante` (Único): `integrante_id`

**Llaves foráneas**

- `fk_emergencias_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### integrante_expedientes

Expediente privado de cada integrante: datos personales (los sensibles cifrados), trayectoria y notas. Solo lo consulta quien tiene club.expedientes.ver en su club. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del expediente |
| 2 | `integrante_id` | `int(10) unsigned` | No | — | UQ FK | Integrante dueño del expediente (FK integrantes.id). Uno por integrante → [`integrantes.id`](#integrantes) |
| 3 | `fecha_nacimiento` | `date` | Sí | NULL |  | Fecha de nacimiento. NULL = no capturada |
| 4 | `ciudad` | `varchar(80)` | No | `` |  | Ciudad o municipio donde vive |
| 5 | `telefono_cifrado` | `text` | Sí | NULL |  | Teléfono personal cifrado con APP_CLAVE (sodium secretbox). NULL = no capturado |
| 6 | `domicilio_cifrado` | `text` | Sí | NULL |  | Domicilio cifrado con APP_CLAVE. NULL = no capturado |
| 7 | `curp_cifrado` | `text` | Sí | NULL |  | CURP cifrada con APP_CLAVE. NULL = no capturada |
| 8 | `licencia_cifrado` | `text` | Sí | NULL |  | Número de licencia de conducir cifrado con APP_CLAVE. NULL = no capturado |
| 9 | `licencia_vence` | `date` | Sí | NULL |  | Vencimiento de la licencia de conducir (sin cifrar: sirve para avisar vencimientos) |
| 10 | `etapa` | `enum('simpatizante','prospecto','miembro','honorario','veterano')` | No | `miembro` |  | Etapa dentro del club: simpatizante (hangaround), prospecto, miembro con parche completo, honorario o veterano |
| 11 | `fecha_ingreso` | `date` | Sí | NULL |  | Fecha en que ingresó al club (puede ser anterior a su alta en el portal) |
| 12 | `fecha_parche` | `date` | Sí | NULL |  | Fecha en que recibió los colores o parche completo |
| 13 | `notas_cifrado` | `text` | Sí | NULL |  | Notas internas del club sobre el integrante, cifradas con APP_CLAVE. Solo las ve quien consulta expedientes |
| 14 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 15 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 16 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 17 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 18 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `etapa`: `simpatizante`, `prospecto`, `miembro`, `honorario`, `veterano`

**Índices**

- `ix_expedientes_licencia` (Índice): `licencia_vence`
- `PRIMARY` (Llave primaria): `id`
- `uq_expedientes_integrante` (Único): `integrante_id`

**Llaves foráneas**

- `fk_expedientes_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### integrante_historial

Historial de cada integrante en su club (altas, bajas, cargos, etapas, reconocimientos, sanciones y notas). Bitácora: no se edita ni se borra

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del suceso |
| 2 | `integrante_id` | `int(10) unsigned` | No | — | FK | Integrante al que se refiere (FK integrantes.id) → [`integrantes.id`](#integrantes) |
| 3 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Club en el que ocurrió (FK motoclubs.id). Acota las consultas al club → [`motoclubs.id`](#motoclubs) |
| 4 | `tipo` | `enum('alta','baja','reactivacion','cargo','etapa','reconocimiento','sancion','nota')` | No | — |  | Tipo de suceso. alta, baja, reactivacion, cargo y etapa los registra el sistema. reconocimiento, sancion y nota los captura el club |
| 5 | `detalle` | `varchar(300)` | No | `` |  | Descripción del suceso (por ejemplo, Cargo: Tesorero) |
| 6 | `fecha` | `date` | No | — |  | Fecha en que ocurrió el suceso (el club puede capturar sucesos pasados) |
| 7 | `usuario_id` | `int(10) unsigned` | Sí | NULL |  | Usuario que lo registró (relación lógica con usuarios.id). NULL = sistema o migración |
| 8 | `fecha_registro` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora en que se registró en el portal |

**Valores permitidos**

- `tipo`: `alta`, `baja`, `reactivacion`, `cargo`, `etapa`, `reconocimiento`, `sancion`, `nota`

**Índices**

- `ix_historial_club` (Índice): `motoclub_id`
- `ix_historial_integrante` (Índice): `integrante_id`, `fecha`
- `PRIMARY` (Llave primaria): `id`

**Llaves foráneas**

- `fk_historial_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_historial_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### integrante_motos

Motocicletas de cada integrante: datos, placa, vigencias y foto (privados, series y póliza cifradas). Las captura el integrante. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la motocicleta |
| 2 | `integrante_id` | `int(10) unsigned` | No | — | FK | Integrante dueño o conductor de la moto (FK integrantes.id) → [`integrantes.id`](#integrantes) |
| 3 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Club del integrante (FK motoclubs.id). Acota las consultas al club → [`motoclubs.id`](#motoclubs) |
| 4 | `marca` | `varchar(40)` | No | — |  | Marca (texto libre con sugerencias: Harley-Davidson, Honda, Italika…) |
| 5 | `modelo` | `varchar(60)` | No | — |  | Modelo o línea (por ejemplo, Fat Boy o CB500X) |
| 6 | `anio` | `smallint(5) unsigned` | Sí | NULL |  | Año modelo. NULL = no capturado |
| 7 | `cilindrada` | `smallint(5) unsigned` | Sí | NULL |  | Cilindrada en centímetros cúbicos. NULL = no capturada |
| 8 | `tipo` | `enum('deportiva','touring','custom','doble_proposito','naked','cafe_racer','scooter','trimoto','otra')` | No | `otra` |  | Tipo o estilo de motocicleta |
| 9 | `color` | `varchar(40)` | No | `` |  | Color principal |
| 10 | `apodo` | `varchar(40)` | No | `` |  | Nombre o apodo que le da su dueño (opcional) |
| 11 | `placa` | `varchar(12)` | No | `` |  | Placa (en mayúsculas). Privada: solo la ven el integrante y quien consulta expedientes |
| 12 | `placa_estado` | `varchar(40)` | No | `` |  | Entidad que emitió la placa (de MOTOCLUB_ESTADOS) o texto libre si es de otro país |
| 13 | `serie_cifrado` | `text` | Sí | NULL |  | Número de serie (NIV o VIN) cifrado con APP_CLAVE. NULL = no capturado |
| 14 | `motor_cifrado` | `text` | Sí | NULL |  | Número de motor cifrado con APP_CLAVE. NULL = no capturado |
| 15 | `kilometraje` | `int(10) unsigned` | Sí | NULL |  | Kilometraje aproximado al último registro |
| 16 | `seguro_aseguradora` | `varchar(60)` | No | `` |  | Aseguradora de la moto |
| 17 | `poliza_cifrado` | `text` | Sí | NULL |  | Número de póliza del seguro de la moto cifrado con APP_CLAVE |
| 18 | `seguro_vence` | `date` | Sí | NULL |  | Vencimiento del seguro (sin cifrar: sirve para avisar) |
| 19 | `tarjeta_vence` | `date` | Sí | NULL |  | Vencimiento de la tarjeta de circulación o refrendo (sin cifrar: sirve para avisar) |
| 20 | `notas` | `text` | Sí | NULL |  | Modificaciones, accesorios y notas de la moto |
| 21 | `foto` | `char(36)` | Sí | NULL | UQ | Foto cifrada en storage/expedientes (hash de 32 hex + .cif). NULL = sin foto. Nunca es pública |
| 22 | `principal` | `tinyint(1)` | No | `0` |  | 1 = moto principal del integrante (solo una) |
| 23 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 24 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 25 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 26 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 27 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada (la foto cifrada se borra del disco). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `tipo`: `deportiva`, `touring`, `custom`, `doble_proposito`, `naked`, `cafe_racer`, `scooter`, `trimoto`, `otra`

**Índices**

- `ix_motos_club` (Índice): `motoclub_id`
- `ix_motos_integrante` (Índice): `integrante_id`, `eliminado`
- `ix_motos_vencimientos` (Índice): `seguro_vence`, `tarjeta_vence`
- `PRIMARY` (Llave primaria): `id`
- `uq_motos_foto` (Único): `foto`

**Llaves foráneas**

- `fk_motos_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_motos_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### motoclubs

Directorio de motoclubs: solicitudes de alta y clubes aprobados por la administración. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del motoclub |
| 2 | `nombre` | `varchar(120)` | No | — |  | Nombre del motoclub. No se repite entre clubes vigentes (sin distinguir mayúsculas ni acentos) |
| 3 | `siglas` | `varchar(20)` | No | `` |  | Siglas o abreviatura (opcional) |
| 4 | `lema` | `varchar(160)` | No | `` |  | Lema del club (opcional, público) |
| 5 | `descripcion` | `varchar(1000)` | No | `` |  | Presentación del club en texto plano (pública) |
| 6 | `ciudad` | `varchar(80)` | No | — |  | Ciudad o municipio de la sede |
| 7 | `estado` | `varchar(80)` | No | — |  | Estado o provincia de la sede: en México uno de la lista fija MOTOCLUB_ESTADOS. En otro país texto libre |
| 8 | `pais` | `char(2)` | No | `MX` |  | País de la sede: código ISO 3166-1 alfa-2 (lista de includes/datos/mundo_paises.php). MX = México |
| 9 | `anio_fundacion` | `smallint(5) unsigned` | Sí | NULL |  | Año de fundación (opcional) |
| 10 | `logo` | `varchar(64)` | No | `` |  | Logo: nombre hash del archivo en assets/uploads (imagen recodificada, pública). Vacío = sin logo |
| 11 | `slug` | `varchar(60)` | Sí | NULL | UQ | Liga pública de la ficha: puntobiker.com/SLUG (letras, números, guion y guion bajo). Única. NULL = sin liga (solicitud rechazada) |
| 12 | `tipo` | `enum('MC','RC','MG','independiente')` | No | `MC` |  | Tipo de agrupación: MC = Motoclub, RC = Riding Club, MG = Motogrupo, independiente = agrupación independiente |
| 13 | `colores` | `varchar(200)` | No | `` |  | Colores oficiales del club (texto libre, público) |
| 14 | `significado_escudo` | `varchar(1000)` | No | `` |  | Significado del escudo, parche y colores (texto plano, público) |
| 15 | `historia` | `text` | No | `` |  | Historia, trayectoria, anécdotas e hitos en carretera (texto plano, público) |
| 16 | `fundadores` | `varchar(300)` | No | `` |  | Fundadores del club (texto libre, público) |
| 17 | `estilos_moto` | `varchar(255)` | No | `` |  | Estilos de motocicleta que admiten: claves de MOTOCLUB_ESTILOS separadas por coma |
| 18 | `enfoques` | `varchar(255)` | No | `` |  | Enfoque del club: claves de MOTOCLUB_ENFOQUES separadas por coma |
| 19 | `acepta_prospectos` | `tinyint(1)` | No | `1` |  | 1 = acepta nuevos prospectos. 0 = cupo cerrado |
| 20 | `requisitos_ingreso` | `varchar(1000)` | No | `` |  | Requisitos de ingreso: asistencia mínima, periodo de prueba (prospect o hangaround), etc. (texto plano) |
| 21 | `punto_reunion` | `varchar(300)` | No | `` |  | Punto de encuentro habitual (texto). Su visibilidad la define reunion_visibilidad |
| 22 | `reunion_horario` | `varchar(200)` | No | `` |  | Días y horarios de reunión o salida |
| 23 | `reunion_mapa` | `varchar(500)` | No | `` |  | Enlace de mapa del punto de reunión (Google Maps u OpenStreetMap, reconstruido y validado) |
| 24 | `reunion_visibilidad` | `enum('publica','registrados','oculta')` | No | `registrados` |  | Quién ve el punto de reunión en la ficha: publica = todos, registrados = usuarios con sesión, oculta = nadie |
| 25 | `frecuencia_rodadas` | `varchar(300)` | No | `` |  | Frecuencia de rodadas: salidas de fin de semana, nocturnas, viajes largos (texto libre) |
| 26 | `mostrar_mesa` | `tinyint(1)` | No | `1` |  | 1 = la ficha pública muestra la mesa directiva (integrantes activos con cargo: apodo o nombre). 0 = oculta |
| 27 | `facebook` | `varchar(255)` | No | `` |  | Facebook oficial (URL reconstruida y validada) |
| 28 | `instagram` | `varchar(255)` | No | `` |  | Instagram oficial (URL reconstruida y validada) |
| 29 | `tiktok` | `varchar(255)` | No | `` |  | TikTok oficial (URL reconstruida y validada) |
| 30 | `youtube` | `varchar(255)` | No | `` |  | Canal de YouTube oficial (URL reconstruida y validada) |
| 31 | `x` | `varchar(255)` | No | `` |  | Cuenta de X (antes Twitter) oficial (URL reconstruida y validada) |
| 32 | `threads` | `varchar(255)` | No | `` |  | Perfil de Threads oficial (URL reconstruida y validada) |
| 33 | `sitio_web` | `varchar(255)` | No | `` |  | Sitio web propio del club (solo https, URL reconstruida y validada) |
| 34 | `otras_redes` | `text` | No | `` |  | Otras redes o ligas del club: una URL https por renglón (hasta 10). La red se reconoce por el dominio |
| 35 | `correo_publico` | `varchar(190)` | No | `` |  | Correo de contacto público del club |
| 36 | `whatsapp` | `varchar(15)` | No | `` |  | WhatsApp del club: solo dígitos con lada de país (52 + 10 dígitos en México) |
| 37 | `eventos` | `text` | No | `` |  | Eventos propios: aniversario, bendición de cascos, rodadas con causa (uno por renglón) |
| 38 | `alianzas` | `varchar(1000)` | No | `` |  | Alianzas o hermandades con otros clubes (uno por renglón) |
| 39 | `videos` | `text` | No | `` |  | Enlaces https a videos de rodadas (YouTube, Facebook, Instagram, TikTok o Vimeo), uno por renglón |
| 40 | `telefono` | `varchar(20)` | No | `` |  | Teléfono de contacto de la solicitud (privado: solo lo ve la administración del portal) |
| 41 | `estatus` | `enum('revision','activo','rechazado','suspendido')` | No | `revision` |  | revision = solicitud en espera. activo = aprobado por la administración. rechazado = solicitud no aprobada (con motivo). suspendido = dado de baja temporalmente |
| 42 | `solicitante_id` | `int(10) unsigned` | No | — | FK | Usuario que solicitó el alta y queda como su administrador (FK usuarios.id) → [`usuarios.id`](#usuarios) |
| 43 | `cargo_solicitante` | `varchar(60)` | No | `Presidente` |  | Cargo del solicitante dentro del club (se copia a su registro de integrante al aprobar) |
| 44 | `revision_nota` | `varchar(500)` | No | `` |  | Motivo del rechazo o de la suspensión, o nota interna de la aprobación (por ejemplo, la referencia del pago recibido) |
| 45 | `revisado_por` | `int(10) unsigned` | Sí | NULL |  | Administrador que aprobó o rechazó la solicitud (relación lógica con usuarios.id) |
| 46 | `fecha_revision` | `datetime` | Sí | NULL |  | Cuándo se aprobó o rechazó la solicitud |
| 47 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 48 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de la solicitud (America/Mexico_City) |
| 49 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 50 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 51 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado por el superadmin (sus integrantes quedan de baja y la liga se libera). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `tipo`: `MC`, `RC`, `MG`, `independiente`
- `reunion_visibilidad`: `publica`, `registrados`, `oculta`
- `estatus`: `revision`, `activo`, `rechazado`, `suspendido`

**Índices**

- `ix_motoclubs_estatus` (Índice): `estatus`, `eliminado`
- `ix_motoclubs_nombre` (Índice): `nombre`
- `ix_motoclubs_solicitante` (Índice): `solicitante_id`
- `ix_motoclubs_ubicacion` (Índice): `pais`, `estado`
- `PRIMARY` (Llave primaria): `id`
- `uq_motoclubs_slug` (Único): `slug`

**Llaves foráneas**

- `fk_motoclubs_solicitante`: `solicitante_id` → `usuarios.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

**Referenciada por:** `insignias_otorgadas.motoclub_id`, `integrantes.motoclub_id`, `integrante_documentos.motoclub_id`, `integrante_historial.motoclub_id`, `integrante_motos.motoclub_id`, `motoclub_capitulos.motoclub_id`, `motoclub_fotos.motoclub_id`, `reto_participaciones.motoclub_id`

### motoclub_capitulos

Capítulos o sedes adicionales de cada motoclub (públicos en su ficha). Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del capítulo |
| 2 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Motoclub al que pertenece (FK motoclubs.id) → [`motoclubs.id`](#motoclubs) |
| 3 | `nombre` | `varchar(120)` | No | — |  | Nombre del capítulo o sede (por ejemplo, Capítulo Saltillo) |
| 4 | `ciudad` | `varchar(80)` | No | — |  | Ciudad, municipio o alcaldía del capítulo |
| 5 | `estado` | `varchar(80)` | No | — |  | Estado o provincia del capítulo: en México uno de la lista fija MOTOCLUB_ESTADOS. En otro país texto libre |
| 6 | `pais` | `char(2)` | No | `MX` |  | País del capítulo: código ISO 3166-1 alfa-2. MX = México |
| 7 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 8 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 9 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 10 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 11 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_capitulos_club` (Índice): `motoclub_id`, `eliminado`
- `PRIMARY` (Llave primaria): `id`

**Llaves foráneas**

- `fk_capitulos_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### motoclub_fotos

Galería pública de fotos de cada motoclub (rodadas, parches, playeras). Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la foto |
| 2 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Motoclub dueño de la foto (FK motoclubs.id) → [`motoclubs.id`](#motoclubs) |
| 3 | `archivo` | `varchar(64)` | No | — | UQ | Nombre hash del archivo en assets/uploads (imagen recodificada sin EXIF, pública) |
| 4 | `titulo` | `varchar(150)` | No | `` |  | Pie de foto (texto plano, opcional) |
| 5 | `ancho` | `smallint(5) unsigned` | Sí | NULL |  | Ancho en píxeles tras recodificar (máximo 1600) |
| 6 | `alto` | `smallint(5) unsigned` | Sí | NULL |  | Alto en píxeles tras recodificar (máximo 1600) |
| 7 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que subió la foto (relación lógica con usuarios.id) |
| 8 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de subida (America/Mexico_City) |
| 9 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó o eliminó la foto (relación lógica con usuarios.id) |
| 10 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 11 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminada (el archivo se borra del disco). Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_fotos_club` (Índice): `motoclub_id`, `eliminado`
- `PRIMARY` (Llave primaria): `id`
- `uq_fotos_archivo` (Único): `archivo`

**Llaves foráneas**

- `fk_fotos_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

### retos

Eventos y retos de ruta que publica el portal para ganar parches o insignias. Públicos al publicarse. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del evento o reto |
| 2 | `tipo` | `enum('evento','ruta')` | No | `ruta` |  | evento = rodada o reunión con fecha y lugar. ruta = reto de recorrido que se cumple dentro del periodo |
| 3 | `titulo` | `varchar(120)` | No | — |  | Título público |
| 4 | `descripcion` | `text` | Sí | NULL |  | Descripción pública: de qué se trata, itinerario y recomendaciones (texto plano) |
| 5 | `modalidad` | `enum('integrante','motoclub')` | No | `integrante` |  | integrante = cada integrante participa y gana el parche. motoclub = participa el club y el parche es del club |
| 6 | `inicio` | `datetime` | No | — |  | Desde cuándo se puede participar o fecha y hora del evento |
| 7 | `fin` | `datetime` | No | — |  | Fecha y hora límite para participar y enviar la evidencia |
| 8 | `lugar` | `varchar(160)` | No | `` |  | Lugar del evento o región de la ruta |
| 9 | `estado` | `varchar(80)` | No | `` |  | Estado de México de la lista MOTOCLUB_ESTADOS. Vacío = varios o fuera de México |
| 10 | `estados_extra` | `varchar(800)` | No | `` |  | Otros estados de México que recorre la ruta además del principal: nombres separados por barra vertical |
| 11 | `punto_partida` | `varchar(160)` | No | `` |  | Punto de partida de la ruta |
| 12 | `punto_llegada` | `varchar(160)` | No | `` |  | Punto de llegada o meta de la ruta |
| 13 | `paradas` | `text` | Sí | NULL |  | Paradas intermedias de la ruta: una por renglón (hasta 8) como nombre o dirección y opcionalmente coordenadas (lat, lng) |
| 14 | `ruta_trazo` | `mediumtext` | Sí | NULL |  | Trazo de la ruta en JSON (lista de pares lat lng simplificada) tomado de un archivo GPX. NULL = sin trazo |
| 15 | `distancia_km` | `smallint(5) unsigned` | Sí | NULL |  | Distancia aproximada en kilómetros. NULL = no aplica |
| 16 | `mapa_url` | `varchar(500)` | No | `` |  | Liga https al mapa de la ruta o del lugar |
| 17 | `requisitos` | `text` | Sí | NULL |  | Qué evidencia se debe enviar para validar la participación |
| 18 | `requiere_foto` | `tinyint(1)` | No | `1` |  | 1 = la evidencia debe incluir una foto |
| 19 | `insignia_id` | `int(10) unsigned` | Sí | NULL | FK | Parche o insignia que se gana al validar la participación (FK insignias.id). NULL = sin parche → [`insignias.id`](#insignias) |
| 20 | `estatus` | `enum('borrador','publicado','cerrado','cancelado')` | No | `borrador` |  | borrador = solo la administración lo ve. publicado = visible y abierto. cerrado = terminado. cancelado |
| 21 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 22 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 23 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 24 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 25 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado por el superadmin (sus participaciones y parches otorgados también). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `tipo`: `evento`, `ruta`
- `modalidad`: `integrante`, `motoclub`
- `estatus`: `borrador`, `publicado`, `cerrado`, `cancelado`

**Índices**

- `ix_retos_estatus` (Índice): `estatus`, `eliminado`, `inicio`
- `ix_retos_insignia` (Índice): `insignia_id`
- `PRIMARY` (Llave primaria): `id`

**Llaves foráneas**

- `fk_retos_insignia`: `insignia_id` → `insignias.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

**Referenciada por:** `insignias_otorgadas.reto_id`, `reto_participaciones.reto_id`

### reto_participaciones

Inscripciones y evidencias de integrantes o clubes en eventos y retos. Las valida la administración. Maestra

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno de la participación |
| 2 | `reto_id` | `int(10) unsigned` | No | — | FK | Evento o reto (FK retos.id) → [`retos.id`](#retos) |
| 3 | `motoclub_id` | `int(10) unsigned` | No | — | FK | Club que participa o club del integrante (FK motoclubs.id) → [`motoclubs.id`](#motoclubs) |
| 4 | `integrante_id` | `int(10) unsigned` | Sí | NULL | FK | Integrante que participa (FK integrantes.id). NULL = participa el club completo (modalidad motoclub) → [`integrantes.id`](#integrantes) |
| 5 | `estatus` | `enum('inscrito','enviada','aprobada','rechazada')` | No | `inscrito` |  | inscrito = aún sin evidencia. enviada = evidencia en revisión. aprobada = parche otorgado. rechazada = puede corregir y reenviar |
| 6 | `comentario` | `text` | Sí | NULL |  | Relato o datos que envía el participante como evidencia |
| 7 | `kilometros` | `smallint(5) unsigned` | Sí | NULL |  | Kilómetros recorridos que reporta el participante |
| 8 | `evidencia` | `char(36)` | Sí | NULL | UQ | Foto de evidencia cifrada en storage/expedientes (hash de 32 hex + .cif). Privada: la ven el participante, su club y la administración |
| 9 | `enviada_en` | `datetime` | Sí | NULL |  | Fecha y hora del último envío de evidencia |
| 10 | `revision_nota` | `varchar(300)` | No | `` |  | Nota de la administración al aprobar o motivo del rechazo |
| 11 | `revisada_por` | `int(10) unsigned` | Sí | NULL |  | Usuario que aprobó o rechazó (relación lógica con usuarios.id) |
| 12 | `revisada_en` | `datetime` | Sí | NULL |  | Fecha y hora de la revisión |
| 13 | `participante` | `varchar(24)` | Sí | NULL | UQ | Columna calculada: reto e integrante (o club) mientras no esté eliminada. Su índice único impide inscribirse dos veces |
| 14 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id) |
| 15 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 16 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 17 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 18 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = se retiró del reto (la evidencia se borra del disco). Toda consulta filtra eliminado = 0 |

**Valores permitidos**

- `estatus`: `inscrito`, `enviada`, `aprobada`, `rechazada`

**Índices**

- `ix_participaciones_club` (Índice): `motoclub_id`
- `ix_participaciones_integrante` (Índice): `integrante_id`
- `ix_participaciones_reto` (Índice): `reto_id`, `estatus`
- `PRIMARY` (Llave primaria): `id`
- `uq_participaciones_evidencia` (Único): `evidencia`
- `uq_participaciones_participante` (Único): `participante`

**Llaves foráneas**

- `fk_participaciones_integrante`: `integrante_id` → `integrantes.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_participaciones_motoclub`: `motoclub_id` → `motoclubs.id` (al borrar: RESTRICT, al actualizar: RESTRICT)
- `fk_participaciones_reto`: `reto_id` → `retos.id` (al borrar: RESTRICT, al actualizar: RESTRICT)

**Referenciada por:** `insignias_otorgadas.participacion_id`

## Roles y permisos

### permisos

Catálogo de permisos. Maestra. Se crean por migración, no desde la interfaz

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del permiso |
| 2 | `clave` | `varchar(80)` | No | — | UQ | Clave del permiso con formato modulo.accion (ej. usuarios.editar). Es la que usa Auth::requirePermiso() |
| 3 | `descripcion` | `varchar(255)` | No | — |  | Qué permite hacer, visible en la matriz de permisos |
| 4 | `grupo` | `varchar(60)` | No | `General` |  | Agrupación visual en la matriz (Panel, Usuarios, Negocio...) |
| 5 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id). NULL = semilla o sistema |
| 6 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 7 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 8 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 9 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_permisos_eliminado` (Índice): `eliminado`
- `PRIMARY` (Llave primaria): `id`
- `uq_permisos_clave` (Único): `clave`

**Referenciada por:** `rol_permiso.permiso_id`

### roles

Catálogo de roles. Maestra. Define quién entra al panel de administración

**Tipo:** Maestra (borrado lógico) · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `id` | `int(10) unsigned` auto | No | — | PK | Identificador interno del rol |
| 2 | `clave` | `varchar(40)` | No | — | UQ | Clave fija usada en el código (superadmin, admin, soporte, admin_club, oficial_ruta, miembro, prospecto). No se traduce ni se cambia |
| 3 | `nombre` | `varchar(100)` | No | — |  | Nombre visible del rol en la interfaz |
| 4 | `descripcion` | `varchar(255)` | No | `` |  | Descripción del alcance del rol |
| 5 | `es_admin` | `tinyint(1)` | No | `0` |  | 1 = el rol entra al panel de administración (admin/) y, si está activo el interruptor, se le exige 2FA. 0 = solo la aplicación (app/) |
| 6 | `exige_2fa` | `tinyint(1)` | No | `0` |  | 1 = sus usuarios deben activar la verificación en dos pasos. Los roles con es_admin = 1 la exigen siempre. El superadmin lo cambia en Roles y permisos |
| 7 | `orden` | `smallint(6)` | No | `0` |  | Orden de aparición en listas y en la matriz de permisos |
| 8 | `usuario_creacion` | `int(10) unsigned` | Sí | NULL |  | Usuario que creó el registro (relación lógica con usuarios.id). NULL = semilla o sistema |
| 9 | `fecha_creacion` | `datetime` | No | `CURRENT_TIMESTAMP` |  | Fecha y hora de creación (America/Mexico_City) |
| 10 | `usuario_modificacion` | `int(10) unsigned` | Sí | NULL |  | Último usuario que modificó el registro (relación lógica con usuarios.id) |
| 11 | `fecha_modificacion` | `datetime` | Sí | NULL |  | Fecha y hora de la última modificación |
| 12 | `eliminado` | `tinyint(1)` | No | `0` |  | Borrado lógico: 1 = eliminado. Toda consulta filtra eliminado = 0 |

**Índices**

- `ix_roles_eliminado` (Índice): `eliminado`
- `PRIMARY` (Llave primaria): `id`
- `uq_roles_clave` (Único): `clave`

**Referenciada por:** `rol_permiso.rol_id`, `usuarios.rol_id`

### rol_permiso

Matriz rol x permiso. Una fila = el rol tiene ese permiso. Solo un superadmin la edita

**Tipo:** Transaccional / relación · **Motor:** InnoDB · **Cotejamiento:** utf8mb4_unicode_ci

| # | Campo | Tipo | Nulo | Defecto | Llaves | Descripción |
|---:|---|---|:-:|---|:-:|---|
| 1 | `rol_id` | `int(10) unsigned` | No | — | PK FK | Rol que recibe el permiso (FK roles.id) → [`roles.id`](#roles) |
| 2 | `permiso_id` | `int(10) unsigned` | No | — | PK FK | Permiso otorgado (FK permisos.id) → [`permisos.id`](#permisos) |

**Índices**

- `ix_rol_permiso_permiso` (Índice): `permiso_id`
- `PRIMARY` (Llave primaria): `rol_id`, `permiso_id`

**Llaves foráneas**

- `fk_rol_permiso_permiso`: `permiso_id` → `permisos.id` (al borrar: CASCADE, al actualizar: RESTRICT)
- `fk_rol_permiso_rol`: `rol_id` → `roles.id` (al borrar: CASCADE, al actualizar: RESTRICT)
