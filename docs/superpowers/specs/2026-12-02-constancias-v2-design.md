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
- Los PDF emitidos llevan QR a `https://idril.iztacala.unam.mx/constancias/certificate/pdf/{uuid}`. Esa URL debe seguir respondiendo con el PDF.
- Hospedaje en momai (acceso SSH y MySQL por definir; ver pendientes).
- Idioma de la interfaz: español (México).

## 4. Enfoques considerados

- **A. Esquema nuevo + script de importación (ELEGIDO por el usuario).** Tablas con convenciones de Laravel, llaves foráneas y tabla de entregas; script repetible que copia desde la base vieja.
- B. Conservar nombres viejos y mapear Eloquent encima. Descartado: arrastra deuda y no optimiza el modelo.
- C. Importar tal cual y normalizar después. Descartado: dos migraciones de datos y dos cortes sin beneficio.

## 5. Decisiones tomadas

### Modelo de datos nuevo

Inferido del código viejo. El esquema real debe verificarse contra un volcado (ver pendientes).

| Tabla nueva | Origen | Notas |
|---|---|---|
| `users` | `accounts` | `name`, `email`, `password`, `is_active` (de `account_status`), `role` (de `roles`). `legacy_id` para trazabilidad. |
| `events` | `events` | `name`, `event_date`, `contact_email`, `body_text`, `template`, `footer_dark` (bool, de `event_footer`), `kind` (enum: constancia, reconocimiento, titulación; de `event_options`), `auto_send` (bool, de `event_send`), `user_id` FK. |
| `signers` | `signatures` | `name`, `job_title`, `email`. |
| `event_signer` | `events_signatures` | pivote con FK reales. |
| `certificates` | `certificates` | `event_id` FK, `uuid` (único, el original), `recipient_name`, `recipient_email`, `custom_text`, `issued_at`. Índices en `uuid`, `recipient_email` y `recipient_name`. |
| `certificate_deliveries` | nueva | `certificate_id` FK, `status` (pending, sent, failed), `attempts`, `error`, `sent_at`, `triggered_by` (user o programado). Reemplaza el contador `certificate_notification`. |

- Todas con `created_at` y `updated_at`. El `uuid` de cada constancia se copia sin cambios.
- Los envíos históricos (`certificate_notification` > 0) se importan como una entrega `sent` por cada constancia, con fecha desconocida (nula). El conteo exacto no se conserva.
- Roles: administrador (ve todo) y usuario normal (solo sus eventos). Se implementa con políticas de Laravel, no con condicionales en las vistas.

### Panel (Filament 5)
- Recursos: Eventos, Constancias, Firmas, Usuarios (solo administrador).
- **Constancias**: tabla con búsqueda global y filtros (evento, rango de fechas, tipo, estado de envío), acciones de ver PDF, enviar, reenviar, y exportar a CSV. Acciones masivas de envío.
- Carga de CSV de participantes por evento, con validación (formato, correos válidos, límite de tamaño, deduplicación por correo dentro del evento) y vista previa antes de importar.

### PDF
- mPDF, con plantilla Blade equivalente al HTML actual (misma tipografía, QR de pie, QR vCard de firmantes).
- Generado bajo demanda desde la ruta pública.

### Ruta pública de verificación
- `GET /certificate/pdf/{uuid}` entrega el PDF, tal como hoy, para que los QR impresos sigan funcionando.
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

- **Dominio de los QR** (usuario): ¿`idril.iztacala.unam.mx` pasará a apuntar a momai o idril redirigirá a momai? Mientras no se defina, la ruta pública se construye compatible con ambos y la URL base es configurable.
- **Volcado de la base actual** (usuario): necesario para confirmar el esquema real y ensayar la importación.
- **Acceso a momai** (usuario): usuario SSH, versión de PHP/MySQL disponibles, servidor web, y credenciales SMTP.
- Detalles menores (límite de tamaño del CSV, política de reintentos) los fija quien construya, dentro de lo descrito.

## 7. Revisión como constructor

Con este documento se puede planificar sin volver a preguntar, salvo por los tres pendientes de la sección 6. El esquema de la sección 5 es una inferencia del código y se ajusta contra el volcado antes de escribir las migraciones.
