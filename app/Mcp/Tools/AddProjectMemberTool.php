<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\AddProjectMembers;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Agrega a un admin o miembro del espacio al equipo de un proyecto, por email. Úsala cuando necesitas asignar una tarea a alguien que aún no está en el equipo. Tiene que pertenecer ya al espacio; un usuario cliente no puede entrar al equipo. Las tareas solo se asignan a integrantes del equipo. Solo el Super admin puede modificar el equipo.')]
class AddProjectMemberTool extends WorkbenchTool
{
    public function handle(Request $request, AddProjectMembers $addProjectMembers): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'email' => ['required', 'email'],
        ], attributes: [
            'project' => 'proyecto',
            'email' => 'correo',
        ]);

        $project = $this->findProject($validated['project']);
        $this->authorize('manageTeam', $project, 'No tienes permiso para modificar el equipo de este proyecto. Solo el Super admin puede agregar integrantes.');

        $user = $this->workspaceTeammate($validated['email']);

        if ($project->members()->whereKey($user->id)->exists()) {
            throw new ToolError("«{$user->email}» ya es integrante del equipo de este proyecto.");
        }

        $addProjectMembers->handle($project, $this->user(), [$user->id]);

        return Response::json([
            'project' => $project->uuid,
            'added' => $user->email,
            'team' => $project->members()->orderBy('name')->get()->map(fn ($member): array => [
                'name' => $member->name,
                'email' => $member->email,
            ])->values()->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto.')->required(),
            'email' => $schema->string()->description('Email de un admin o miembro que ya pertenece al espacio de trabajo.')->required(),
        ];
    }
}
