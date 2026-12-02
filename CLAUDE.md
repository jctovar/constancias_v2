# Constancias v2

Sistema de constancias de la FES Iztacala (UNAM): emite constancias, reconocimientos y registros de titulación en PDF con QR y las envía por correo. Reescritura de `../old_constancias` (CodeIgniter 4) en Laravel 13 + Filament 5, PHP 8.4. Repo: https://github.com/jctovar/constancias_v2. Destino: momai (132.247.85.197).

## Documentos clave
- Diseño: `docs/superpowers/specs/2026-12-02-constancias-v2-design.md`
- Plan de implementación: `PLAN.md` (tareas con casillas; marcar al terminar cada paso)

## Reglas del proyecto
- Responder y escribir interfaz, mensajes y comentarios de usuario en español (México).
- Nunca modificar ni regenerar el `folio` de una constancia existente (17-18 dígitos, no UUID); la ruta pública `GET /certificate/pdf/{folio}` debe seguir funcionando (hay QR impresos).
- Autorización siempre con políticas de Laravel: `admin` ve todo, `user` solo sus eventos.
- Contraseñas con bcrypt. El MD5 heredado solo se acepta para rehashear en el login.
- Tests primero (Pest). Cada tarea termina con tests en verde y un commit.
- Cola `database`; el envío de correo va siempre por `CertificateDispatcher`, nunca directo desde la interfaz.
- Nada de secretos en el repo; todo en `.env` (con `.env.example` actualizado).
- No portar código del sistema viejo salvo la lógica del PDF y del correo descrita en el plan.

## Comandos (una vez creado el scaffold, Task 1)
- `php artisan test` / `./vendor/bin/pest`
- `php artisan constancias:import-legacy [--dry-run]`
- `php artisan queue:work`
- `php artisan serve`

## Sistema viejo (referencia)
Ruta: `/Users/jctovar/Desarrollo/old_constancias`. Lógica a portar: `app/Controllers/Certificate.php` (PDF y correo), `app/Controllers/Crud.php` (campos y etiquetas), `app/Controllers/Upload.php` (CSV). Tablas: `events`, `certificates`, `signatures`, `events_signatures`, `accounts`, `roles`.

## Base de datos
Desarrollo contra el MySQL de momai (base `constancias`, credenciales en `.env`, que no se commitea). Las tablas del sistema viejo se renombraron a `legacy_*` en esa misma base; la conexión `legacy` las lee con el prefijo.

## Datos sensibles
`docs/constancias.sql` (volcado de producción) tiene nombres, correos y hashes: está en `.gitignore`; nunca subirlo ni imprimir filas.

## Pendientes externos
Acceso SSH/SMTP a momai y definición del dominio de los QR (ver spec §6).
