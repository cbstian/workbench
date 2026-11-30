# Respaldos (spatie/laravel-backup)

El código está en GitHub. Lo que **no** está en git se respalda cada noche en un ZIP cifrado:

| Contenido | Origen | Dentro del ZIP |
| --- | --- | --- |
| Base de datos PostgreSQL | conexión `pgsql` (`pg_dump`, comprimido con gzip) | `db-dumps/postgresql-<base>.sql.gz` |
| Configuración y `APP_KEY` | `.env` | `.env` |
| Adjuntos de tareas y archivos de wiki | disco `local` | `storage/app/private/...` |
| Logos de clientes | disco `public` | `storage/app/public/...` |

Se excluye `storage/app/private/livewire-tmp` (subidas temporales de Livewire).

## Configuración

- Paquete: `spatie/laravel-backup` v10, configuración en `config/backup.php`.
- Destinos (`config/filesystems.php`):
  - `backups`: copia local en `storage/backups` (fuera de lo que se respalda, ignorada por git).
  - `backups-remote`: bucket S3 compatible (Backblaze B2, Cloudflare R2, Wasabi, AWS…) fuera del VPS.
  - Si un destino falla, se guarda igual en el otro y llega un correo de error por el que falló.
- Cifrado AES-256 con `BACKUP_ARCHIVE_PASSWORD`. Tras crear el ZIP se verifica que abra (`verify_backup`).
- Correo solo cuando algo sale mal (respaldo fallido, limpieza fallida o respaldo viejo/demasiado grande). Destinatario: `BACKUP_NOTIFICATION_EMAIL`. En producción se envía por Resend (`MAIL_MAILER=resend`, `RESEND_API_KEY`, y `MAIL_FROM_ADDRESS` en un dominio verificado en Resend).
- Retención (`backup:clean`): todos los de 7 días, uno diario por 16 días, uno semanal por 8 semanas, uno mensual por 4 meses, uno anual por 2 años; tope de 5000 MB por destino.

Variables del `.env`:

```dotenv
BACKUP_ARCHIVE_PASSWORD=          # obligatoria; guardarla también FUERA del VPS
BACKUP_NOTIFICATION_EMAIL=        # si queda vacía se usa MAIL_FROM_ADDRESS
BACKUP_S3_KEY=                    # keyID de la application key de Backblaze
BACKUP_S3_SECRET=                 # applicationKey
BACKUP_S3_BUCKET=workbench-backups-cbs
```

Opcionales (solo si cambia algo del entorno):

```dotenv
BACKUP_NAME=workbench             # carpeta dentro del bucket; usar otro valor en local si se prueba contra el mismo bucket
BACKUP_S3_REGION=us-east-005      # región de la cuenta Backblaze
BACKUP_S3_ENDPOINT=https://s3.us-east-005.backblazeb2.com
DB_DUMP_BINARY_PATH=              # carpeta de pg_dump si no está en el PATH o hay otra versión (p. ej. /usr/lib/postgresql/17/bin)
DB_TIMEZONE=                      # zona horaria de la sesión PostgreSQL; por defecto APP_TIMEZONE
```

## Programación

En `routes/console.php`:

| Hora | Comando |
| --- | --- |
| 01:00 | `backup:clean` |
| 01:30 | `backup:run` |
| 03:30 | `backup:monitor` (avisa si el último respaldo tiene más de 1 día) |

En el VPS basta el cron de Laravel:

```cron
* * * * * cd /ruta/a/workbench && php artisan schedule:run >> /dev/null 2>&1
```

## Requisitos del VPS

- `pg_dump` de la **misma versión mayor o superior** que el servidor PostgreSQL (`pg_dump --version`).
- Extensión PHP `zip` con soporte de cifrado (libzip ≥ 1.2).
- Espacio libre al menos igual al tamaño de los archivos respaldados (el ZIP se arma en `storage/app/backup-temp`).

## Seguridad del bucket

- Crear una llave de acceso limitada a ese bucket.
- Activar versionado u *object lock* en el bucket si el proveedor lo permite: así, aunque alguien comprometa el VPS y use la llave, no puede borrar los respaldos anteriores.
- Guardar `BACKUP_ARCHIVE_PASSWORD`, las llaves del bucket y el `APP_KEY` en un gestor de contraseñas. **Sin la contraseña el ZIP no se puede abrir**, y el `.env` que la contiene está dentro del propio ZIP.

## Comandos útiles

```bash
php artisan backup:run                          # respaldo completo ahora
php artisan backup:run --only-to-disk=backups   # solo copia local
php artisan backup:list                         # estado de cada destino
php artisan backup:monitor                      # chequeo de salud manual
```

## Restaurar o migrar a otro servidor

1. Preparar el servidor: PHP 8.5, PostgreSQL, Composer, Node, `7z` (paquete `p7zip-full` o `7zip`).
2. Clonar el repositorio y dejar el código listo:

   ```bash
   git clone <repo> workbench && cd workbench
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```

3. Descargar el ZIP más reciente del bucket (carpeta `workbench/`) con la consola del proveedor, `rclone` o `aws s3 cp --endpoint-url …`.
4. Descomprimir con la contraseña (`unzip` no soporta AES-256; usar `7z`):

   ```bash
   7z x 2026-11-26-01-30-00.zip -o/tmp/restore
   ```

5. Restaurar configuración y archivos:

   ```bash
   cp /tmp/restore/.env .env                     # ajustar DB_*, APP_URL, etc. si cambió el servidor
   cp -a /tmp/restore/storage/app/private/. storage/app/private/
   cp -a /tmp/restore/storage/app/public/.  storage/app/public/
   ```

6. Restaurar la base de datos en una base **vacía**, creada con el usuario que usará la app (el respaldo no trae dueños ni permisos, así que el usuario puede llamarse distinto al del servidor anterior). Basta con que sea dueño de la base: las extensiones `btree_gist`, `pg_trgm` y `unaccent` son de confianza desde PostgreSQL 13 y las crea el propio respaldo (vienen en `postgresql-contrib`, incluido por defecto en Debian/Ubuntu):

   ```bash
   sudo -u postgres createuser --pwprompt <usuario_app>   # si aún no existe
   sudo -u postgres createdb -O <usuario_app> workbench
   gunzip -c /tmp/restore/db-dumps/postgresql-workbench.sql.gz | psql -U <usuario_app> -d workbench -v ON_ERROR_STOP=1 --single-transaction
   ```

   Con `ON_ERROR_STOP` y `--single-transaction`, si algo falla no queda una base a medias: se corrige y se vuelve a correr.

7. Terminar:

   ```bash
   php artisan storage:link
   php artisan migrate --force   # solo aplica migraciones nuevas del código, si las hay
   php artisan optimize
   ```

8. Configurar el cron del scheduler y borrar `/tmp/restore`.

Conviene ensayar esta restauración en una máquina aparte cada pocos meses: un respaldo que nunca se ha restaurado no está probado.
