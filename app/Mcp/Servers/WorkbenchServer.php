<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CommentOnTaskTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\CreateWikiPageTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\GetWikiPageTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ListWikiPagesTool;
use App\Mcp\Tools\UpdateTaskTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * MCP server for admins: tasks of the projects they reach and wiki pages, in
 * the workspace their connection is pinned to. It never creates projects.
 */
#[Name('Workbench')]
#[Version('1.0.0')]
#[Instructions(<<<'MD'
    Servidor MCP de Workbench. Esta conexión trabaja sobre un único espacio de trabajo, elegido al autorizarla; para otro espacio se crea otra conexión.

    - Empieza con list-projects: entrega los proyectos a los que tienes acceso con sus estados, prioridades, etiquetas e integrantes.
    - Proyectos, tareas y páginas se identifican por UUID. Estados, prioridades y etiquetas se indican por nombre; responsables por email.
    - Puedes gestionar tareas y subtareas (un nivel), comentarlas y enviarlas a la papelera, y leer o crear páginas de wiki. No puedes crear ni editar proyectos.
    - Las fechas van en formato AAAA-MM-DD. Las descripciones y páginas usan Markdown.
    MD)]
class WorkbenchServer extends Server
{
    protected array $tools = [
        ListProjectsTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        DeleteTaskTool::class,
        CommentOnTaskTool::class,
        ListWikiPagesTool::class,
        GetWikiPageTool::class,
        CreateWikiPageTool::class,
    ];
}
