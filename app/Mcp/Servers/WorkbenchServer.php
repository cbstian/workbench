<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddProjectMemberTool;
use App\Mcp\Tools\CommentOnTaskTool;
use App\Mcp\Tools\CreateLabelTool;
use App\Mcp\Tools\CreateProjectStatusTool;
use App\Mcp\Tools\CreateProjectTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\CreateWikiPageTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\GetWikiPageTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ListWikiPagesTool;
use App\Mcp\Tools\ProjectOverviewTool;
use App\Mcp\Tools\UpdateProjectTool;
use App\Mcp\Tools\UpdateTaskChecklistTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Mcp\Tools\UpdateWikiPageTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * MCP server for admins, pinned to the workspace of their connection.
 * Projects, their workflow and their tasks, plus wiki pages.
 */
#[Name('Workbench')]
#[Version('1.5.0')]
#[Instructions(<<<'MD'
    Servidor MCP de Workbench. Esta conexión trabaja sobre un único espacio de trabajo, elegido al autorizarla; para otro espacio se crea otra conexión. Ninguna herramienta recibe el espacio: ya está fijado.

    - Empieza con list-projects: entrega una línea por proyecto con su UUID, estado general (state: active, paused, overdue, completed o empty) y avance de tareas; al Super admin también las organizaciones del espacio. Con detail: full agrega estados de tarea, prioridades de tarea, etiquetas e integrantes de cada proyecto.
    - Para trabajar sobre un proyecto usa project-overview: en una llamada trae su flujo (nombres válidos de estados, prioridades, etiquetas y equipo), las tareas abiertas por estado, las vencidas, por vencer y en curso, y los últimos comentarios. Prefiérelo a encadenar list-tasks y get-task.
    - Las listas de tareas vienen en una línea por tarea; get-task da la descripción, lista de verificación (checklist), subtareas y comentarios de una. update-task-checklist agrega, marca, desmarca o quita ítems de la checklist.
    - Proyectos, tareas y páginas se identifican por UUID. Estados, prioridades de tarea y etiquetas se indican por nombre; la prioridad del proyecto por none, low, medium, high o urgent (o su nombre en español); responsables e integrantes por email; organizaciones (clients) por nombre. En la interfaz los clients se llaman «organizaciones»: agrupan proyectos y usuarios cliente.
    - Solo el Super admin crea proyectos (create-project) y agrega integrantes al equipo (add-project-member). Un admin del equipo edita los datos del proyecto (update-project) y crea etiquetas (create-label) y estados (create-project-status).
    - Puedes gestionar tareas y subtareas (un nivel), comentarlas y enviarlas a la papelera, y leer, crear o editar páginas de wiki (update-wiki-page). Las tareas solo se asignan a integrantes del equipo. Las tareas recurrentes traen recurrence (regla, pausa y próxima fecha); la repetición se configura en Workbench, no por MCP.
    - Hay tres tipos de wiki: la de un proyecto (project), la propia de una organización (organization, por nombre o UUID; solo Super admin) y la del espacio de trabajo (sin ninguno de los dos; solo Super admin). list-wiki-pages y create-wiki-page aceptan project u organization, nunca ambos; una subpágina queda en la wiki de su padre.
    - Visibilidad para el cliente: una página de proyecto se muestra con is_visible_to_client (el cliente del proyecto la ve solo si sus páginas padre también son visibles y el proyecto es visible para el cliente); una página de organización también usa is_visible_to_client (la ven los usuarios de esa organización si sus páginas padre también son visibles); una página de la wiki del espacio se comparte con clientes por nombre (shared_with_clients), y cada uno la ve solo si las páginas padre también están compartidas con él. Revisa effectively_visible y visibility_warnings en la respuesta.
    - Las fechas van en formato AAAA-MM-DD. Las descripciones y páginas usan Markdown.
    MD)]
class WorkbenchServer extends Server
{
    protected array $tools = [
        ListProjectsTool::class,
        ProjectOverviewTool::class,
        CreateProjectTool::class,
        UpdateProjectTool::class,
        CreateLabelTool::class,
        CreateProjectStatusTool::class,
        AddProjectMemberTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        UpdateTaskChecklistTool::class,
        DeleteTaskTool::class,
        CommentOnTaskTool::class,
        ListWikiPagesTool::class,
        GetWikiPageTool::class,
        CreateWikiPageTool::class,
        UpdateWikiPageTool::class,
    ];
}
