# Workbench

Sistema web para gestionar tareas, proyectos y documentación por workspace, con clientes y una wiki por workspace y por proyecto.

## Stack

- Laravel 13 y PHP 8.3 o superior
- Livewire 4 (componentes de clase con vista separada)
- TallStackUI 4 y Tailwind CSS 4
- Laravel Fortify (login y recuperación de contraseña)
- Laravel MCP y Laravel Passport (servidor MCP con OAuth 2.1)
- ApexCharts
- spatie/laravel-permission 8
- PostgreSQL
- Laravel Boost (Cursor) y Pest

## Cómo levantarlo

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan passport:keys   # llaves OAuth del servidor MCP; una sola vez
npm run build        # o `composer run dev` para desarrollo con recarga
```

En local corre en http://dev.workbench.local (nginx + PostgreSQL).

| URL | Qué hay |
| --- | --- |
| `/` | Landing |
| `/login` | Inicio de sesión |
| `/forgot-password` | Recuperar contraseña (el correo queda en `storage/logs/laravel.log`) |
| `/dashboard` | Panel: inicio |
| `/projects` | Panel: tabla de proyectos |

Usuario de demostración (creado por `php artisan db:seed`): `demo@workbench.test` / `password`.

## Servidor MCP

Los administradores conectan un cliente MCP (Claude, ChatGPT, Cursor, VS Code) a `POST {APP_URL}/mcp`. El cliente se registra solo (`POST /oauth/register`) y el usuario autoriza la conexión en el navegador, eligiendo un espacio de trabajo.

Quién puede conectar, qué herramientas expone y cómo se fija el espacio: `docs/arquitectura/autenticacion.md`. La URL también aparece en Ajustes, sección Conexiones MCP.

### Qué tiene que estar en el servidor

| Ajuste | Valor |
| --- | --- |
| `APP_URL` | Origen público HTTPS, sin barra final. Los documentos `/.well-known/oauth-protected-resource` y `/.well-known/oauth-authorization-server` se arman con esa URL. Tiene que coincidir con la que configura el cliente. |
| Llaves de Passport | `php artisan passport:keys` una vez, o `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY` en el entorno. |
| Esquemas de escritorio | `config/mcp.php`: `cursor`, `vscode` y `claude`. Las redirecciones `http`/`https` de la web quedan permitidas (`redirect_domains` = `*`). |
| Registro de clientes | Público, limitado a 10 peticiones por minuto. El endpoint MCP admite 120 por minuto y exige el alcance `mcp:use`. |
| Limpieza de tokens | `passport:purge` a las 04:00 (`routes/console.php`). Hace falta el cron del scheduler. |
| Sesión web | El consentimiento usa la sesión de Fortify (`SESSION_DRIVER=database`). Las peticiones a `/mcp` autentican con el token de Passport. |

El despliegue usa el servidor HTTP registrado en `routes/ai.php`. `php artisan mcp:start` abre un servidor por stdio y se queda esperando entrada.

Si nginx (u otro proxy) termina TLS y PHP recibe la petición por HTTP, Laravel tiene que confiar en ese proxy. Si no, anuncia `http://` en el descubrimiento OAuth y los clientes la rechazan. En `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: '*');
});
```

`*` corresponde a un PHP que solo es alcanzable desde el proxy. Si el proceso también escucha en una red abierta, limita `at` a las IP de ese proxy.

### Comandos

En el servidor, después de `composer install` y `php artisan migrate` (las tablas `oauth_*` y `mcp_connections` van en las migraciones):

```bash
php artisan passport:keys
php artisan config:cache
```

`passport:keys` escribe `storage/oauth-private.key` y `storage/oauth-public.key`. Esos archivos están en `.gitignore` (`/storage/*.key`). Para varios nodos, o un secreto fuera del disco, copia el PEM al entorno en una sola línea, con `\n` en cada salto:

```dotenv
PASSPORT_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----\n...\n-----END PRIVATE KEY-----"
PASSPORT_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"
```

Con esas variables definidas, Passport usa el entorno. Volver a generar las llaves invalida los tokens que ya están en circulación.

El cron del scheduler (el mismo de los respaldos) ejecuta `passport:purge`:

```cron
* * * * * cd /ruta/a/workbench && php artisan schedule:run >> /dev/null 2>&1
```

### Conectar un cliente

1. El usuario es super admin o admin del espacio. Solo esos perfiles pasan la pantalla de consentimiento.
2. En el cliente, conector personalizado con la URL `{APP_URL}/mcp`. En local: `http://dev.workbench.local/mcp`. Fuera de localhost el cliente exige HTTPS.
3. El cliente abre el navegador. El usuario inicia sesión y elige el espacio. Cada conexión queda fijada a ese espacio; otro espacio es otra conexión.
4. Para cortarla: Ajustes → Conexiones MCP → Revocar. Revoca los tokens de ese cliente.

Para probar el servidor en local sin un cliente externo:

```bash
php artisan mcp:inspector mcp
```

## Calidad

```bash
php artisan test --compact     # Pest
vendor/bin/pint --format agent # estilo de código
```

## Documentación

- Plan del sistema (flujo canónico por etapas): `docs/flujo-canonico.md`
- Requerimientos originales: `docs/insumos/`
- Permisos: `docs/permisos.md`
- Arquitectura frontend (estructura, layouts, assets): `docs/arquitectura/frontend.md`
- Sistema de diseño (colores, tipografía, claro/oscuro): `docs/arquitectura/diseno.md`
- Componentes Blade (catálogo y reglas): `docs/arquitectura/componentes.md`
- Livewire (lógica y vista separadas): `docs/arquitectura/livewire.md`
- Autenticación (Fortify): `docs/arquitectura/autenticacion.md`
- Marca y logos: `docs/marca/README.md`
