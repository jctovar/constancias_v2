# Despliegue en momai

Servidor: `momai.iztacala.unam.mx` (Debian 13, PHP 8.4 + php-fpm, nginx, MySQL local).

La app se sirve bajo el prefijo `/constancias/` del vhost `momai.iztacala.unam.mx`
(nginx `sites-available/momai.conf`), mismo patrón que `/tramites/` y `/sup/`.

## Ruta y usuario

- Código: `/var/www/constancias` (propietario `root`, `storage/` y `bootstrap/cache/` en `www-data`).
- PHP-FPM corre como `www-data`.

## Sincronizar código (deploy)

```bash
cd /var/www/constancias
sudo git pull
sudo composer install --no-dev --no-interaction --optimize-autoloader
sudo php artisan migrate --force
sudo php artisan optimize      # config + route + view + filament cache
sudo systemctl restart constancias-queue.service   # si cambió el código de jobs
```

El repo es público: `https://github.com/jctovar/constancias_v2.git`.

## Configuración inicial (ya aplicada)

- `.env` (copia de `.env.example` con valores de producción): `APP_ENV=production`,
  `APP_URL=https://momai.iztacala.unam.mx/constancias`, MySQL en `127.0.0.1` (bd `constancias`).
- `php artisan key:generate` y `php artisan storage:link` ya ejecutados.
- Las plantillas se sirven desde `storage/app/public/templates` vía
  `location ^~ /constancias/storage/`.

## Cola de correos (systemd)

`/etc/systemd/system/constancias-queue.service` corre
`php artisan queue:work --sleep=3 --tries=3 --max-time=3600` como `www-data`.

```bash
sudo systemctl status constancias-queue.service
sudo systemctl restart constancias-queue.service
```

## Scheduler (cron)

Crontab de root:

```
* * * * * cd /var/www/constancias && /usr/bin/sudo -u www-data /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Ejecuta `constancias:dispatch-scheduled` cada 5 minutos (definido en `routes/console.php`).

## Correo (SMTP)

Envía a través del relay Gmail institucional (mismo patrón que `/tramites/`):

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.googlemail.com
MAIL_PORT=465
MAIL_USERNAME=constancias@iztacala.unam.mx
MAIL_PASSWORD=… (app password, en .env)
MAIL_FROM_ADDRESS="constancias@iztacala.unam.mx"
MAIL_FROM_NAME="Constancias de la FES Iztacala"
```

Verificado con envío real (correo de prueba y `CertificateMail` con PDF adjunto).

## Plantillas heredadas

- Copiadas desde `idril` (`/var/www/idril.iztacala.unam.mx/constancias/public/images`):
  `rosa.png`, `jornadas2.jpeg`, `constancia1.png`, `constancia_alicia.png`
  (además de las 4 canónicas). Versionadas en el repo.
- 19 plantillas personalizadas (`*constancia2.jpg`, `*constancia-1-.png`, `normal.png`)
  **ya no existen** en el viejo; los eventos que las usan caen al fondo estándar
  (`estandar.jpg`). 57 eventos conservan su diseño original, 19 usan el estándar.

## Pendientes antes del corte

1. **Dominio de los QR**: `CONSTANCIAS_PUBLIC_BASE_URL` hoy es
   `https://momai.iztacala.unam.mx/constancias`; los QR ya impresos usan el dominio
   viejo (`idril.iztacala.unam.mx/constancias`). Hay que definir el definitivo.
