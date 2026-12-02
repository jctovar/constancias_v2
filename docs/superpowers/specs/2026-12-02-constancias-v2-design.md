# Constancias v2: diseño

Fecha: 2026-12-02. Estado: borrador para aprobación.
Repo destino: https://github.com/jctovar/constancias_v2
Proyecto origen: `/Users/jctovar/Desarrollo/old_constancias` (CodeIgniter 4 + GroceryCrud + mPDF).

## 1. Intención y por qué

El sistema de constancias de la FES Iztacala (UNAM) emite constancias, reconocimientos y registros de titulación en PDF con QR y las envía por correo. Se reescribe en Laravel 13 + Filament 5 (PHP 8.4) y se aloja en momai (132.247.85.197), con el MySQL de momai.

Motivos dados por el usuario:
1. Actualizar el código a Laravel (CodeIgniter 4 + GroceryCrud queda atrás).
2. Mejorar la seguridad.
3. Funcionalidades nuevas. Dolores concretos del sistema actual:
   - **No se puede buscar una constancia específica** (por evento, fechas ni participante).
   - **El envío por correo es deficiente.**
4. Conservar todo el histórico de datos.

## 2. Metas, no-metas, anti-metas

**Metas**
- Búsqueda global de constancias: texto libre (participante, correo, folio) y filtros por nombre de evento, rango de fechas del evento, tipo y estado de envío. Exportar a CSV lo filtrado.
- Envío por correo con cola, reintentos, estado por constancia, envío masivo (por evento o selección), reenvío individual e historial.
- Seguridad: contraseñas con bcrypt (rehash de MD5 al primer login), roles y políticas, consultas por Eloquent, validación de CSV, protección de rutas públicas.
- Migración sin pérdida del histórico, repetible y verificable.
- Las constancias ya emitidas (QR impresos) siguen verificables.

**No-metas**
- No se cambia el diseño visual del PDF (misma apariencia, mismos textos).
- No se agregan funciones fuera de las pedidas (firma electrónica, multi-institución, etc.).

**Anti-metas** (fracaso aunque "funcione")
- Perder o alterar un UUID/folio ya emitido.
- Que un usuario no administrador vea eventos o constancias ajenos.
- Que un fallo de correo pierda el rastro del envío.

## 3. Restricciones

- Laravel 13, Filament 5, PHP 8.4, MySQL de momai.
- Los PDF emitidos llevan QR a `https://idril.iztacala.unam.mx/constancias/certificate/pdf/{folio}`. Esa URL debe seguir respondiendo con el PDF.
- Hospedaje en momai (acceso SSH y MySQL por definir; ver pendientes).
- Idioma de la interfaz: español (México).

## 4. Enfoques considerados

- **A. Esquema nuevo + script de importación (ELEGIDO por el usuario).** Tablas con convenciones de Laravel, llaves foráneas y tabla de entregas; script repetible que copia desde la base vieja.
- B. Conservar nombres viejos y mapear Eloquent encima. Descartado: arrastra deuda y no optimiza el modelo.
- C. Importar tal cual y normalizar después. Descartado: dos migraciones de datos y dos cortes sin beneficio.

## 5. Decisiones tomadas

### Modelo de datos nuevo

Verificado contra el volcado real (`docs/constancias.sql`, ignorado por git: contiene datos personales). Ver "Hallazgos del volcado" abajo.

| Tabla nueva | Origen | Notas |
|---|---|---|
| `users` | `accounts` (17) | `name`, `email` único, `password` (255), `is_active` (de `account_status`), `role` (`admin`/`user`), `legacy_id`. |
| `events` | `events` (1,842) | `name`, `event_date`, `contact_email` (nullable), `body_text`, `template` (nullable), `footer_dark` (bool: `event_footer == 1`), `kind` (1 constancia, 2 reconocimiento, 3 titulación; nulo viejo => 1), `auto_send` (bool), `user_id` FK, `legacy_id`. |
| `signers` | `signatures` (30) | `name`, `job_title` (puede contener `<br>`), `email` (nullable), `legacy_id`. |
| `event_signer` | `events_signatures` (2,026) | PK (`event_id`,`signer_id`), `sort_order` (de `priority`). |
| `certificates` | `certificates` (35,311) | `event_id` FK, `folio` único (string 50; NO es un UUID), `recipient_name`, `recipient_email` (nullable), `custom_text` (nullable), `legacy_id`. Índices en `recipient_name` y `recipient_email`. |
| `certificate_deliveries` | nueva | `certificate_id` FK, `status`, `attempts`, `error`, `sent_at`, `triggered_by`. |

- `created_at` y `updated_at` en todas; en datos importados, `created_at` = timestamp viejo.
- **Folio:** los folios existentes son números de 17-18 dígitos casi consecutivos (p. ej. ...266, ...267), por lo que son enumerables. Se conservan tal cual (hay QR impresos). Las constancias nuevas usan un UUID v4 como folio.
- `certificate_notification` > 0 se importa como UNA entrega `sent` con `attempts` = ese contador y `sent_at` nulo (el conteo se conserva; la fecha no existe).
- No se importan `sessions` ni `logs` (sesiones caducadas / tabla vacía) ni `roles` (solo se usan los roles 1 y 2).
- Anti-duplicado de participantes: misma tupla (evento, nombre, correo, texto), como la llave única vieja. NO por correo: 11,220 constancias comparten correo con otra del mismo evento.

#### Hallazgos del volcado
- **5,161 constancias huérfanas** (42 `event_id` inexistentes, incluido 0; 1,354 ya notificadas). Se importan bajo un evento sustituto "Constancias históricas sin evento" del administrador, con `legacy_event_id` en el reporte; no se descartan.
- Eventos con dueño `account_id = 0` (inexistente) se asignan al administrador principal.
- 1 fila de `events_signatures` huérfana en cada lado (firmante o evento inexistente): se omite y se reporta.
- 94 eventos con `event_options` nulo, 586 sin `event_email`, 1,766 sin plantilla: valores por defecto (constancia, sin contacto, `estandar.jpg`).
- Constancias: 170 sin correo, 732 con correo inválido (incluye los 170), 222 con espacios: se recortan; las inválidas se importan y no se pueden enviar.
- Cuentas: 16 de 17 con hash MD5 de 32 caracteres; 1 cuenta habilitada (rol usuario, 0 eventos) tiene una contraseña que no es MD5 (8 caracteres): no se importa como hash válido, requiere restablecer contraseña.
- Envío programado: ningún evento con `Envio programado` tiene constancias pendientes hoy. Aun así el planificador queda apagado por defecto (`CONSTANCIAS_SCHEDULER_ENABLED=false`).
- El orden de firmantes del PDF viejo es por nombre; `priority` (0 a 2) se conserva en `sort_order` pero el PDF mantiene el orden por nombre para no alterar constancias históricas (decisión del diseñador; reconsiderar).
- `event_text` de 27 eventos contiene marcadores `{event_name}`, `{type}`, `{date}` que el sistema viejo nunca sustituyó; se importan tal cual.

### Panel (Filament 5)
- Recursos: Eventos, Constancias, Firmas, Usuarios (solo administrador).
- **Constancias**: tabla con búsqueda global y filtros (evento, rango de fechas, tipo, estado de envío), acciones de ver PDF, enviar, reenviar, y exportar a CSV. Acciones masivas de envío.
- Carga de CSV de participantes por evento, con validación (formato, correos válidos, límite de tamaño, deduplicación por correo dentro del evento) y vista previa antes de importar.

### PDF
- mPDF, con plantilla Blade equivalente al HTML actual (misma tipografía, QR de pie, QR vCard de firmantes).
- Generado bajo demanda desde la ruta pública.

### Ruta pública de verificación
- `GET /certificate/pdf/{folio}` entrega el PDF, tal como hoy, para que los QR impresos sigan funcionando.
- Limitada por rate limit. Responde 404 genérico si el UUID no existe.
- Dominio y prefijo (`/constancias`) configurables por `APP_URL` y un valor de configuración; el QR de los PDF nuevos usa la URL base configurada.

### Correo
- Cola de Laravel con driver `database`, worker bajo Supervisor en momai.
- Un job por constancia, con reintentos y backoff. Registra su resultado en `certificate_deliveries`.
- El PDF se genera dentro del job y se adjunta directamente (hoy se descarga vía HTTP desde la propia app).
- Envío programado: un comando agendado (scheduler) encola las constancias pendientes de los eventos con `auto_send`, por lotes controlados para no saturar el SMTP.
- Mismo remitente y texto de correo de hoy, en una plantilla Mailable en Blade.

### Seguridad
- bcrypt; los MD5 se rehashean al primer login exitoso (se compara con md5 solo si el hash no es bcrypt).
- Autorización por políticas; CSRF, validación de entradas, subidas de archivo en disco privado.
- Secretos en `.env`, no en el repo. HTTPS obligatorio en momai.

### Migración de datos
- Comando Artisan `constancias:import-legacy` que lee la base vieja (conexión `legacy` en `.env`) y escribe en la nueva.
- Idempotente (se puede correr varias veces antes del corte) y con reporte de conteos por tabla y verificación de muestras (UUID, correos).
- Corte: congelar escrituras en el sistema viejo, correr una importación final, validar conteos, apuntar el dominio.

### Limpieza respecto al proyecto viejo
- No se porta `Certificate_org.php`, `Examples.php`, `GroceryCrud*`, ni vistas de ejemplo.
- Las plantillas de fondo (`public/images/*.jpg`) y los archivos de firma/imagen del correo se copian al almacenamiento de la nueva app.

## 6. Pendiente de definir (con quién)

> Resuelto: el volcado de la base (`docs/constancias.sql`).

- **Dominio de los QR** (usuario): ¿`idril.iztacala.unam.mx` pasará a apuntar a momai o idril redirigirá a momai? Mientras no se defina, la ruta pública se construye compatible con ambos y la URL base es configurable.
- **Acceso a momai** (usuario): usuario SSH, versión de PHP/MySQL disponibles, servidor web, y credenciales SMTP.
- Detalles menores (límite de tamaño del CSV, política de reintentos) los fija quien construya, dentro de lo descrito.

## 7. Revisión como constructor

Con este documento se puede planificar sin volver a preguntar, salvo por los tres pendientes de la sección 6. El esquema de la sección 5 es una inferencia del código y se ajusta contra el volcado antes de escribir las migraciones.
