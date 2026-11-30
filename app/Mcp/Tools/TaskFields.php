<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * Optional task fields shared by create-task and update-task. Limits mirror
 * App\Livewire\Forms\TaskForm; names are resolved inside the project.
 */
final class TaskFields
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['nullable', 'string'],
            'priority' => ['nullable', 'string'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'assignees' => ['nullable', 'array'],
            'assignees.*' => ['email'],
            'labels' => ['nullable', 'array'],
            'labels.*' => ['string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'ends_on.after_or_equal' => 'La fecha de término no puede ser anterior a la de inicio.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'project' => 'proyecto',
            'parent_task' => 'tarea padre',
            'task' => 'tarea',
            'name' => 'nombre',
            'description' => 'descripción',
            'status' => 'estado',
            'priority' => 'prioridad',
            'starts_on' => 'fecha de inicio',
            'ends_on' => 'fecha de término',
            'assignees' => 'responsables',
            'assignees.*' => 'responsable',
            'labels' => 'etiquetas',
            'labels.*' => 'etiqueta',
        ];
    }

    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('Descripción en Markdown.'),
            'status' => $schema->string()->description('Nombre de un estado del proyecto (ver list-projects).'),
            'priority' => $schema->string()->description('Nombre de una prioridad del proyecto (ver list-projects).'),
            'starts_on' => $schema->string()->description('Fecha de inicio, formato AAAA-MM-DD.'),
            'ends_on' => $schema->string()->description('Fecha de término, formato AAAA-MM-DD.'),
            'assignees' => $schema->array()->items($schema->string())->description('Emails de integrantes del equipo del proyecto.'),
            'labels' => $schema->array()->items($schema->string())->description('Nombres de etiquetas del proyecto.'),
        ];
    }
}
