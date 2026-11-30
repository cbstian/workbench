# Autenticación (Laravel Fortify)

## Qué está activo

| Función | Estado | Motivo |
| --- | --- | --- |
| Inicio de sesión | ✅ | |
| Recuperación de contraseña (olvidé / restablecer) | ✅ | |
| Cerrar sesión | ✅ | Vuelve a `/login` |
| Registro | ❌ | Los usuarios se crean por consola (RN-01) |
| Doble factor y passkeys | ❌ | Fuera de alcance; se quitaron sus migraciones |
| Verificación de correo | ❌ | No se necesita por ahora |

Configuración: `config/fortify.php` (`features` solo con `resetPasswords()`, `home` = `/dashboard`, `redirects.logout` = `/login`).

## Piezas

| Archivo | Rol |
| --- | --- |
| `app/Providers/FortifyServiceProvider.php` | Asocia cada pantalla a su vista y define el límite de intentos (5 por minuto por correo + IP) |
| `app/Actions/Fortify/ResetUserPassword.php` | Guarda la nueva contraseña |
| `app/Actions/Fortify/PasswordValidationRules.php` | Reglas de contraseña (`Password::default()` + confirmación) |
| `resources/views/auth/*.blade.php` | Login, olvidé mi contraseña, nueva contraseña (layout `layouts::guest`) |
| `lang/es/*.php`, `lang/es.json` | Mensajes en español (errores, estados y correo de recuperación) |

## Rutas (registradas por Fortify)

| Método | URL | Nombre |
| --- | --- | --- |
| GET / POST | `/login` | `login` / `login.store` |
| POST | `/logout` | `logout` |
| GET / POST | `/forgot-password` | `password.request` / `password.email` |
| GET | `/reset-password/{token}` | `password.reset` |
| POST | `/reset-password` | `password.update` |

Las rutas del panel usan el middleware `auth`; un visitante sin sesión es redirigido a `/login`.

## Correo en local

`MAIL_MAILER=log`: el correo de recuperación no se envía, se escribe en `storage/logs/laravel.log`. Para probar: pedir el enlace en `/forgot-password`, buscar `reset-password/` en el log y abrir esa URL.

## Usuario de demostración

`php artisan db:seed` crea (o actualiza) el usuario:

- Correo: `demo@workbench.test`
- Contraseña: `password`

Solo para desarrollo local. La creación de usuarios por consola (comando artisan, F-01) llega con la etapa E1.

## Servidor MCP (OAuth con Laravel Passport)

Los administradores conectan clientes MCP (Claude, ChatGPT, Cursor…) al servidor `POST /mcp` (`laravel/mcp`, registrado en `routes/ai.php`). La autenticación es OAuth 2.1 con Passport; el resto del panel sigue con sesión de Fortify.

**Quién puede conectar:** el Super admin y quien tenga rol Admin en el espacio (`App\Support\McpAccess`). Miembros y usuarios cliente no. Una vez conectados, las herramientas aplican las mismas políticas que la web: el Admin solo alcanza los proyectos de cuyo equipo forma parte y la wiki del espacio es solo del Super admin. El MCP gestiona tareas (crear, editar, subtareas, comentar, papelera) y lee o crea páginas de wiki; no crea ni edita proyectos.

**Conexión por espacio de trabajo:** cada cliente MCP se registra solo (`POST /oauth/register`, limitado a 10 por minuto) y obtiene su propio cliente OAuth. En la pantalla de consentimiento (`resources/views/auth/mcp-authorize.blade.php`) el usuario elige un espacio; `App\Http\Controllers\Mcp\ApproveMcpAuthorization` guarda la conexión en `mcp_connections` (usuario + cliente OAuth → espacio) y deja que Passport emita el código. Para trabajar en otro espacio se agrega otra conexión en el cliente MCP.

**En cada petición** `App\Http\Middleware\EnsureMcpConnection` (después de `auth:api`) busca la conexión del token y fija el espacio en `App\Mcp\McpContext` (el MCP no usa la sesión ni `CurrentWorkspace`). Si no hay conexión o el usuario perdió el acceso (desactivado, ya no es admin, espacio en la papelera) responde 403 y revoca los tokens, para que el próximo intento vuelva a pedir consentimiento.

**Ajustes → Conexiones MCP** muestra la URL del servidor y las conexiones del usuario, con un botón para revocarlas (revoca los tokens y borra la conexión).

**Llaves de Passport:** en local `php artisan passport:keys` las crea en `storage/oauth-*.key` (ignoradas por git). En producción se definen `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY` en el entorno (o se corre `passport:keys` una vez en el servidor). `passport:purge` corre a diario a las 04:00 (`routes/console.php`).

**Probar en local:** `php artisan mcp:inspector mcp` o un conector personalizado en el cliente MCP con la URL `{APP_URL}/mcp`.
