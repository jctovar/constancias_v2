# Constancias v2 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reescribir el sistema de constancias de la FES Iztacala en Laravel 13 + Filament 5, con búsqueda global de constancias y envío por correo en cola, migrando el histórico del MySQL viejo al de momai.

**Architecture:** App Laravel con panel Filament (Eventos, Constancias, Firmas, Usuarios), una ruta pública que entrega el PDF por UUID (compatible con los QR ya impresos), PDF con mPDF desde Blade, envío por jobs en cola `database`, y un comando Artisan idempotente que importa desde la base vieja.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5, mPDF 8, MySQL, Pest, Supervisor (momai).

**Spec:** `docs/superpowers/specs/2026-12-02-constancias-v2-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, Filament 5, MySQL de momai (132.247.85.197). Repo: https://github.com/jctovar/constancias_v2
- Interfaz y mensajes en español (México): `APP_LOCALE=es_MX`, zona horaria `America/Mexico_City`.
- Nunca alterar el folio de una constancia ya emitida (los existentes son números de 17-18 dígitos, no UUID; las nuevas usan UUID v4); la ruta pública `GET /certificate/pdf/{folio}` debe seguir existiendo.
- El PDF conserva la apariencia actual (Letter horizontal, mismos textos, QR de pie, QR vCard por firmante).
- Roles: `admin` ve todo; `user` solo sus eventos (política de Laravel, no condicionales en vistas).
- Contraseñas con bcrypt; los MD5 heredados se rehashean al primer login exitoso.
- Cola con driver `database`. Sin Redis.
- Secretos solo en `.env`; nunca en el repo.
- Base de desarrollo: MySQL de momai, base `constancias`. Las tablas del sistema viejo viven en la MISMA base con prefijo `legacy_` (`legacy_events`, `legacy_certificates`, …) para no chocar con las de Laravel; la conexión `legacy` aplica ese prefijo (`LEGACY_DB_PREFIX`), así que el importador usa nombres sin prefijo (`DB::connection('legacy')->table('events')`). El usuario MySQL solo tiene permisos sobre esa base. Al terminar la migración en producción se eliminan las `legacy_*`.
- No portar `Certificate_org.php`, `Examples.php`, GroceryCrud ni vistas de ejemplo.
- El volcado real está en `docs/constancias.sql` (ignorado por git; contiene datos personales y hashes, nunca subirlo ni imprimir filas). El esquema del spec §5 ya está verificado contra él.

## Review Focus

1. CSV de participantes con BOM, codificación Latin-1, filas vacías, duplicados exactos o correos inválidos: se rechazan con mensaje por fila, nunca error 500 (Task 6).
2. Folio inexistente o con formato extraño en la ruta pública: 404 genérico idéntico en ambos casos; el rate limit frena la enumeración de folios numéricos consecutivos (Task 7).
3. Evento sin plantilla (`template` vacío), sin firmantes o sin texto: el PDF se genera con plantilla `estandar.jpg` y sin tabla de firmas (Task 7).
4. Nombres o textos con `<`, `&` o comillas en el PDF y el correo: se escapan, excepto el cuerpo del evento (HTML del editor) (Tasks 7, 9).
5. Reintento de un job de correo tras fallo parcial: no genera dos envíos `sent` para la misma entrega (Task 9).
6. Usuario inactivo (`is_active=false`) con contraseña MD5 correcta: no puede entrar y su hash no se migra (Task 3).

---

### Task 1: Scaffold del proyecto

**Files:**
- Create: proyecto Laravel 13 en la raíz del repo; `config/constancias.php`; `.env.example`
- Modify: `composer.json`, `config/app.php`, `config/database.php`

**Interfaces:**
- Produces: `config('constancias.public_base_url')` (string, por defecto `env('CONSTANCIAS_PUBLIC_BASE_URL', env('APP_URL'))`), conexión `legacy` (MySQL, variables `LEGACY_DB_*`).

- [ ] **Step 1:** Instalar Laravel 13 en la raíz (sin borrar `docs/`, `PLAN.md`, `CLAUDE.md`), Filament 5 (`filament/filament`), `mpdf/mpdf` y Pest.
- [ ] **Step 2:** Configurar locale `es_MX`, zona horaria, conexión `legacy`, `QUEUE_CONNECTION=database` y `config/constancias.php`.
- [ ] **Step 3:** Test `tests/Feature/SmokeTest.php::test_home_redirects_to_panel_login` y ejecutar `php artisan test` → PASS.
- [ ] **Step 4:** Commit `chore: scaffold laravel 13 + filament 5`.

### Task 2: Migraciones, modelos y enums

**Files:**
- Create: migraciones de `users`, `events`, `signers`, `event_signer`, `certificates`, `certificate_deliveries`; `app/Models/{Event,Signer,Certificate,CertificateDelivery}.php`, `app/Enums/{Role,EventKind,DeliveryStatus}.php`; factories; `tests/Feature/SchemaTest.php`
- Modify: `app/Models/User.php`

**Interfaces:**
- Produces: `Role{Admin,User}`; `EventKind{Certificate=1,Recognition=2,Degree=3}` (valores iguales a `event_options` viejo); `DeliveryStatus{Pending,Sent,Failed}`. Relaciones: `Event::user()`, `Event::signers()`, `Event::certificates()`, `Certificate::event()`, `Certificate::deliveries()`, `Signer::events()`. `certificates.folio` único (string 50); índices en `recipient_email` y `recipient_name`. `users.legacy_id` nullable único.

- [x] **Step 1:** Esquema confirmado contra el volcado (ver spec §5 «Hallazgos»).
- [ ] **Step 2:** Tests: `test_certificate_folio_is_unique`, `test_deleting_event_cascades_certificates`, `test_event_kind_values_match_legacy`.
- [ ] **Step 3:** Escribir migraciones, modelos, enums y factories (`folio` por defecto con `Str::uuid()`).
- [ ] **Step 4:** `php artisan test --filter=SchemaTest` → PASS.
- [ ] **Step 5:** Commit `feat: schema, models, enums`.

### Task 3: Autenticación, roles y políticas

**Files:**
- Create: `app/Policies/{EventPolicy,CertificatePolicy,SignerPolicy,UserPolicy}.php`, `app/Auth/LegacyPasswordUpgrade.php` (listener/hook de login), `tests/Feature/AuthTest.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php`, `app/Models/User.php` (`canAccessPanel`)

**Interfaces:**
- Produces: `User::isAdmin(): bool`. Login por email/contraseña en el panel; `canAccessPanel` exige `is_active`. Política: `user` solo ve/edita eventos con `user_id` propio y constancias de ellos; solo `admin` gestiona usuarios.

- [ ] **Step 1:** Tests: `test_md5_password_logs_in_and_is_rehashed_to_bcrypt`, `test_inactive_user_with_correct_md5_cannot_login_and_hash_unchanged`, `test_user_cannot_view_other_users_event`, `test_non_admin_cannot_access_users_resource`. Fallan.
- [ ] **Step 2:** Implementar el rehash: si `password` no empieza con `$2y$` y `md5($input) === password`, autenticar y guardar `Hash::make($input)`.
- [ ] **Step 3:** Implementar políticas y `canAccessPanel`; tests → PASS.
- [ ] **Step 4:** Commit `feat: auth with legacy md5 upgrade, roles and policies`.

### Task 4: Comando de importación del histórico

**Files:**
- Create: `app/Console/Commands/ImportLegacy.php`, `app/Legacy/LegacyImporter.php`, `tests/Feature/ImportLegacyTest.php`

**Interfaces:**
- Consumes: modelos y enums de Task 2; conexión `legacy` de Task 1. Los tests del importador siembran tablas `legacy_*` en SQLite en memoria (prefijo `legacy_` en la conexión de test). `users.password` tiene cast `hashed`: el importador debe insertar con el query builder para copiar el MD5 sin rehashearlo.
- Produces: `php artisan constancias:import-legacy {--dry-run}`; `LegacyImporter::run(bool $dryRun): array` devuelve conteos `['users'=>n,'events'=>n,'signers'=>n,'certificates'=>n,'deliveries'=>n]`. Idempotente: clave `legacy_id` por tabla; correr dos veces no duplica.

- [ ] **Step 1:** Tests con una base `legacy` SQLite en memoria sembrada con filas viejas: `test_imports_all_tables_with_same_counts`, `test_folio_is_preserved_verbatim`, `test_orphan_certificates_go_to_placeholder_event`, `test_event_with_unknown_owner_goes_to_admin`, `test_pivot_rows_with_missing_side_are_skipped_and_reported`, `test_non_md5_password_is_not_imported_as_valid_hash`, `test_emails_are_trimmed_and_invalid_ones_kept`, `test_second_run_does_not_duplicate`, `test_notified_certificate_gets_one_sent_delivery_with_attempts_equal_to_old_counter`, `test_md5_hash_is_copied_verbatim`, `test_dry_run_writes_nothing`.
- [ ] **Step 2:** Implementar mapeo de columnas según spec §5 (`event_options`→`EventKind`, `event_footer==1`→`footer_dark`, `event_send=='Envio programado'`→`auto_send`, `account_status`→`is_active`, `role_id`→`Role`). El comando imprime una tabla de conteos origen vs destino y falla (exit 1) si no coinciden.
- [ ] **Step 3:** Tests → PASS.
- [ ] **Step 4:** Commit `feat: legacy import command`.

### Task 5: Recursos Firmas, Usuarios y Eventos

**Files:**
- Create: `app/Filament/Resources/{SignerResource,UserResource,EventResource}.php` y sus páginas; `tests/Feature/Filament/EventResourceTest.php`

**Interfaces:**
- Consumes: políticas de Task 3.
- Produces: `EventResource` con campos nombre, fecha, correo de contacto, texto (editor rico), plantilla (select de imágenes en `storage/app/templates`), pie oscuro, tipo, envío programado, firmantes (multiselect), y `user_id` fijado al usuario actual cuando no es admin; acción de fila “Constancias” que lleva a la tabla de constancias filtrada por evento (Task 8).

- [ ] **Step 1:** Tests Livewire: `test_user_sees_only_own_events`, `test_admin_sees_all_events_and_owner_column`, `test_event_requires_name_date_email`, `test_user_event_gets_current_user_id`.
- [ ] **Step 2:** Implementar recursos con etiquetas en español (las de `displayAs` del sistema viejo).
- [ ] **Step 3:** Tests → PASS. Commit `feat: events, signers and users resources`.

### Task 6: Importación de participantes por CSV

**Files:**
- Create: `app/Services/ParticipantCsvImporter.php`, acción Filament en `EventResource` (“Subir CSV”), `tests/Feature/ParticipantCsvImporterTest.php`

**Interfaces:**
- Produces: `ParticipantCsvImporter::parse(string $path): ParsedCsv` con `rows` (arrays `name`, `email`, `custom_text?`) y `errors` (`[linea => mensaje]`); `::import(Event $event, ParsedCsv $csv): int` crea constancias con folio UUID v4 nuevo y devuelve cuántas. Formato de columnas: el del CSV viejo (verificar con un archivo de `old_constancias/writable/uploads`).

- [ ] **Step 1:** Tests: `test_parses_utf8_with_bom`, `test_parses_latin1_file`, `test_skips_blank_rows`, `test_reports_invalid_email_per_line`, `test_same_email_different_name_in_same_event_is_allowed`, `test_exact_duplicate_name_email_text_in_event_is_reported_not_created`, `test_rejects_file_over_max_size`, `test_import_creates_certificates_with_unique_uuids`.
- [ ] **Step 2:** Implementar detección de codificación, validación por fila y límite de tamaño (config `constancias.csv_max_kb`, por defecto 1024). La acción muestra vista previa con errores antes de confirmar.
- [ ] **Step 3:** Tests → PASS. Commit `feat: participant csv import with preview`.

### Task 7: PDF y ruta pública de verificación

**Files:**
- Create: `app/Services/CertificatePdf.php`, `resources/views/certificate/pdf.blade.php`, `routes/web.php` (ruta), `app/Http/Controllers/CertificatePdfController.php`, `tests/Feature/CertificatePdfTest.php`
- Copy: plantillas y fuentes (`ConeriaScript.ttf`, `Anantha.ttf`) a `storage/app/templates` y `resources/fonts`

**Interfaces:**
- Produces: `CertificatePdf::render(Certificate $c): string` (bytes PDF); `CertificatePdf::publicUrl(Certificate $c): string` = `config('constancias.public_base_url') . '/certificate/pdf/' . $c->uuid`. Ruta `GET /certificate/pdf/{folio}` con `throttle:60,1`, responde `application/pdf` inline o 404.

- [ ] **Step 1:** Tests: `test_known_uuid_returns_pdf_inline`, `test_unknown_uuid_returns_404`, `test_malformed_folio_returns_404_same_body_as_unknown`, `test_sequential_folio_scan_is_throttled`, `test_event_without_template_uses_estandar`, `test_event_without_signers_renders`, `test_recipient_name_is_escaped`, `test_public_url_uses_configured_base`, `test_route_is_throttled`.
- [ ] **Step 2:** Portar el HTML del PDF viejo (`Certificate::pdf`) a Blade: etiqueta por tipo (“Otorga la presente constancia” / “…el presente reconocimiento” / “Registro de Opción de Titulación”), color de pie por `footer_dark`, fecha “Los Reyes Iztacala, {mes año}” en español, QR de pie con `publicUrl`, QR vCard por firmante, nombre en mayúsculas, SetProtection `print`.
- [ ] **Step 3:** Tests → PASS; abrir un PDF generado y compararlo visualmente con uno del sistema viejo. Commit `feat: certificate pdf and public route`.

### Task 8: Recurso Constancias con búsqueda y filtros

**Files:**
- Create: `app/Filament/Resources/CertificateResource.php` y páginas; `app/Filament/Exports/CertificateExporter.php`; `tests/Feature/Filament/CertificateSearchTest.php`

**Interfaces:**
- Consumes: relaciones de Task 2, políticas de Task 3.
- Produces: tabla con columnas participante, correo, folio (enlace al PDF), evento, fecha del evento, estado de envío; búsqueda de texto libre sobre participante, correo y folio; filtros: evento (select con búsqueda), rango de fechas del evento (desde/hasta), tipo, estado de envío (pendiente/enviada/fallida/sin envíos); acción de exportar CSV de lo filtrado; acciones de fila/masivas de envío se añaden en Task 9.

- [ ] **Step 1:** Tests: `test_search_by_participant_name`, `test_search_by_email_and_folio`, `test_filter_by_event`, `test_filter_by_date_range_inclusive`, `test_filter_by_delivery_status`, `test_user_never_sees_other_users_certificates_even_with_filters`, `test_export_contains_only_filtered_rows`.
- [ ] **Step 2:** Implementar con consulta que une `events` por `with()` y limita por política/`user_id` en `getEloquentQuery()`.
- [ ] **Step 3:** Tests → PASS. Commit `feat: certificates search, filters and export`.

### Task 9: Envío por correo con cola e historial

**Files:**
- Create: `app/Mail/CertificateMail.php`, `resources/views/mail/certificate.blade.php`, `app/Jobs/SendCertificateJob.php`, `app/Services/CertificateDispatcher.php`, `app/Console/Commands/DispatchScheduledCertificates.php`, `tests/Feature/DeliveryTest.php`
- Modify: `app/Filament/Resources/CertificateResource.php` (acciones), `routes/console.php` (scheduler)

**Interfaces:**
- Consumes: `CertificatePdf::render`, `DeliveryStatus`.
- Produces: `CertificateDispatcher::queue(Certificate $c, ?User $by = null): CertificateDelivery` (crea entrega `Pending` y encola `SendCertificateJob(deliveryId)`); `SendCertificateJob` (tries=3, backoff 60/300s) marca `Sent` con `sent_at` y `attempts`, o `Failed` con `error`; es idempotente: si la entrega ya está `Sent`, no reenvía. Comando `constancias:dispatch-scheduled {--limit=50}` encola constancias sin entrega `Sent` de eventos con `auto_send`. Acciones: “Enviar/Reenviar” por fila, envío masivo por selección y “Enviar pendientes del evento”.
- Correo: remitente `constancias@iztacala.unam.mx` “Constancias de la FES Iztacala”, BCC al mismo, asunto “Envío de constancia para {Nombre}”, PDF adjunto `{folio}.pdf`, texto y firma del correo actual.

- [ ] **Step 1:** Tests con `Mail::fake()` y `Queue::fake()`: `test_queue_creates_pending_delivery_and_dispatches_job`, `test_job_sends_mail_with_pdf_attachment_and_marks_sent`, `test_job_failure_marks_failed_with_error_message`, `test_job_on_already_sent_delivery_does_not_send_again`, `test_scheduled_command_respects_limit_and_skips_sent`, `test_bulk_action_queues_one_job_per_certificate`, `test_resend_creates_new_delivery_row`, `test_recipient_name_escaped_in_mail`.
- [ ] **Step 2:** Implementar según Interfaces; programar el comando cada 5 minutos.
- [ ] **Step 3:** Tests → PASS. Probar con un SMTP de prueba (Mailpit) un envío real. Commit `feat: queued certificate delivery with history`.

### Task 10: Despliegue en momai

**Files:**
- Create: `docs/deploy.md`, `deploy/supervisor-constancias.conf`, `deploy/crontab.txt`

- [ ] **Step 1:** Con el acceso SSH que dará el usuario, verificar PHP 8.4, extensiones (mbstring, gd, intl, pdo_mysql), MySQL y servidor web.
- [ ] **Step 2:** Crear base y usuario en el MySQL de momai; desplegar por `git pull` + `composer install --no-dev` + `php artisan migrate --force` + `optimize`.
- [ ] **Step 3:** Configurar Supervisor (`queue:work`), cron del scheduler y HTTPS. Documentar en `docs/deploy.md`.
- [ ] **Step 4:** Verificar: login, un PDF por UUID, un correo real a un buzón de prueba, worker vivo. Commit `docs: deployment`.

### Task 11: Ensayo y corte de migración

**Files:**
- Create: `docs/cutover.md`

- [ ] **Step 1:** Cargar el volcado de producción en una base `legacy` de momai y correr `constancias:import-legacy --dry-run`, luego real; repetir hasta que los conteos coincidan.
- [ ] **Step 2:** Verificar por muestra: 20 folios antiguos devuelven PDF; 3 usuarios MD5 entran y se rehashean.
- [ ] **Step 3:** Ventana de corte: congelar el sistema viejo, importación final, validar conteos, apuntar dominio (según la definición pendiente de los QR), conservar el sistema viejo de solo lectura una semana. Documentar en `docs/cutover.md`.

---

## Self-Review

- **Cobertura del spec:** búsqueda y filtros (T8), correo con cola/estado/masivo/reenvío/historial (T9), seguridad (T3, T6, T7), migración (T4, T11), ruta pública compatible con QR (T7), CSV validado (T6), despliegue (T10). Sin huecos.
- **Consistencia de tipos:** `CertificateDelivery`/`DeliveryStatus`, `CertificatePdf::render/publicUrl` y `ParticipantCsvImporter` se usan con los mismos nombres en todas las tareas.
- **Bloqueos externos:** volcado de la base (T2, T4, T11), acceso a momai y SMTP (T10), dominio de los QR (T11).
