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

Solo para desarrollo local. El seeder también le da el rol admin en su espacio «Personal».

## Comandos de consola

| Comando | Qué hace |
| --- | --- |
| `php artisan workbench:super-admin [--name=] [--email=] [--password=] [--account=] [--workspace=]` | Crea un usuario Super admin con su Cuenta (F-01). Con `--workspace=` crea además un primer espacio. En cada espacio de su Cuenta (también los que cree después desde la web) queda además con rol admin, para poder estar en equipos y recibir tareas |
| `php artisan workbench:grant-admin {email} [--workspace=nombre\|uuid]` | Da el rol admin a un Super admin existente en los espacios de su Cuenta (todos, o el indicado). Idempotente; sube miembro o cliente a admin; rechaza a quien no es Super admin de ese espacio. Ver `docs/permisos.md` |

## Servidor MCP (OAuth con Laravel Passport)

Los administradores conectan clientes MCP (Claude, ChatGPT, Cursor…) al servidor `POST /mcp` (`laravel/mcp`, registrado en `routes/ai.php`). La autenticación es OAuth 2.1 con Passport; el resto del panel sigue con sesión de Fortify.

**Quién puede conectar:** el Super admin y quien tenga rol Admin en el espacio (`App\Support\McpAccess`). Miembros y usuarios cliente no. Una vez conectados, las herramientas aplican las mismas políticas que la web: el Admin solo alcanza los proyectos de cuyo equipo forma parte y la wiki del espacio es solo del Super admin.

**Herramientas** (el espacio es el de la conexión; no se envía en cada llamada). Fechas en `AAAA-MM-DD`. Estados, prioridades de tarea y etiquetas por nombre; integrantes y responsables por email; clientes por nombre o UUID.

| Herramienta | Quién | Entradas |
| --- | --- | --- |
| `list-projects` | Quien ve el proyecto | `search` opcional. Devuelve estados (nombre, categoría, si es inicial), prioridades de tarea, etiquetas, prioridad del proyecto, equipo y cliente. |
| `create-project` | Super admin (`ProjectPolicy::create`) | `name` obligatorio. Opcionales: `description`, `icon` (por defecto 📁), `client`, `is_visible_to_client`, `priority` (`none`, `low`, `medium`, `high`, `urgent` o su nombre en español), `due_on`, `paused`, `team` (emails de admins o miembros del espacio). Nace con los estados y prioridades por defecto y sin etiquetas, igual que el formulario web. El Super admin no entra al equipo salvo que su email vaya en `team`. |
| `update-project` | Super admin o admin del equipo (`projects.update`) | `project` (UUID). El resto igual que al crear, solo los campos enviados; `null` vacía descripción, icono, cliente o fecha. |
| `create-label` | Super admin o admin del equipo (`projects.configure`) | `project`, `name`, `color` (`#RRGGBB`) opcional. |
| `create-project-status` | Super admin o admin del equipo (`projects.configure`) | `project`, `name`, `category` (`backlog`, `unstarted`, `started`, `completed`, `cancelled` o su nombre en español), `color` opcional. No queda como estado inicial. |
| `add-project-member` | Super admin (`manageTeam`) | `project`, `email` de un admin o miembro que ya pertenece al espacio. |
| `list-tasks`, `get-task`, `create-task`, `update-task`, `delete-task` | Según la política de tareas | `create-task` acepta `project` o `parent_task`, `name`, `description`, `status`, `priority`, `starts_on`, `ends_on`, `labels` y `assignees` (emails del equipo). |
| `comment-on-task` | Quien puede comentar el hilo interno | `task`, `body`. |
| `list-wiki-pages`, `get-wiki-page`, `create-wiki-page`, `update-wiki-page` | Wiki del proyecto para el equipo; wiki del espacio solo Super admin (`PagePolicy`: quien edita la página cambia su visibilidad, igual que en el editor web) | `create-wiki-page`: `title`, `project` o `parent_page`, `body`, `icon` y visibilidad opcional. `update-wiki-page`: `page` (UUID) y solo los campos enviados de `title`, `icon`, `body` (`null` vacía icono o contenido) y visibilidad; no mueve la página ni cambia etiquetas. **Visibilidad:** en páginas de proyecto `is_visible_to_client` (por defecto `false`); en la wiki del espacio `shared_with_clients` (nombres o UUID de clientes, reemplaza la lista; `[]` o `is_visible_to_client: false` deja de compartirla). `list-wiki-pages` y `get-wiki-page` devuelven `is_visible_to_client`, `effectively_visible` (si el cliente de verdad la ve, según `ClientPortal`) y, en la wiki del espacio, `shared_with_clients`; `get`, `create` y `update` además `visibility_warnings` (página padre no visible o no compartida con ese cliente, proyecto sin cliente o no visible) y, en la wiki del espacio, `visible_to_clients`. |

**Conexión por espacio de trabajo:** cada cliente MCP se registra solo (`POST /oauth/register`, limitado a 10 por minuto) y obtiene su propio cliente OAuth. En la pantalla de consentimiento (`resources/views/auth/mcp-authorize.blade.php`) el usuario elige un espacio; `App\Http\Controllers\Mcp\ApproveMcpAuthorization` guarda la conexión en `mcp_connections` (usuario + cliente OAuth → espacio) y deja que Passport emita el código. Para trabajar en otro espacio se agrega otra conexión en el cliente MCP.

**En cada petición** `App\Http\Middleware\EnsureMcpConnection` (después de `auth:api`) busca la conexión del token y fija el espacio en `App\Mcp\McpContext` (el MCP no usa la sesión ni `CurrentWorkspace`). Si no hay conexión o el usuario perdió el acceso (desactivado, ya no es admin, espacio en la papelera) responde 403 y revoca los tokens, para que el próximo intento vuelva a pedir consentimiento.

**Ajustes → Conexiones MCP** muestra la URL del servidor y las conexiones del usuario, con un botón para revocarlas (revoca los tokens y borra la conexión).

**Llaves, `APP_URL`, esquemas de escritorio (`config/mcp.php`) y comandos de despliegue:** `README.md`, sección Servidor MCP. `passport:purge` corre a diario a las 04:00 (`routes/console.php`).

**Probar en local:** `php artisan mcp:inspector mcp` o un conector personalizado en el cliente MCP con la URL `{APP_URL}/mcp`.
