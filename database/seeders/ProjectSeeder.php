<?php

namespace Database\Seeders;

use App\Enums\ProjectPriorityLevel;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * Demo projects: distinct, realistic names with a fixed icon, description
     * and project priority, so the demo (and the board) reads like real work.
     * The order matters: BoardSeeder sets due dates and pauses by position.
     *
     * @var list<array{0: string, 1: string, 2: ProjectPriorityLevel, 3: string}>
     */
    private const PROJECTS = [
        ['Tienda online', '🛒', ProjectPriorityLevel::High, 'Nueva tienda con pagos, despacho y catálogo sincronizado con el ERP.'],
        ['App de reservas', '📱', ProjectPriorityLevel::Urgent, 'App móvil para reservar horas, con recordatorios y pagos en línea.'],
        ['Facturación electrónica', '🧾', ProjectPriorityLevel::High, 'Emisión de boletas y facturas conectada al SII.'],
        ['Rediseño sitio corporativo', '🌐', ProjectPriorityLevel::Low, 'Nueva arquitectura de información y sistema de diseño compartido.'],
        ['Panel de ventas', '📊', ProjectPriorityLevel::Medium, 'Indicadores diarios de ventas y metas por vendedor.'],
        ['Integración ERP', '🔌', ProjectPriorityLevel::High, 'Sincronización de productos, stock y precios con el ERP.'],
        ['Portal de clientes', '🧭', ProjectPriorityLevel::Medium, 'Acceso para clientes con avance de proyectos y documentación.'],
        ['Mantención de servidores', '🛠️', ProjectPriorityLevel::Low, 'Actualizaciones, respaldos y monitoreo mensual.'],
        ['Campaña de verano', '📣', ProjectPriorityLevel::None, 'Landing, correos y anuncios para la temporada de verano.'],
        ['Sistema de inventario', '📦', ProjectPriorityLevel::Medium, 'Control de bodegas, ingresos y mermas.'],
        ['Auditoría de seguridad', '🧪', ProjectPriorityLevel::Urgent, 'Revisión de accesos, dependencias y respaldos.'],
        ['Workbench', '💡', ProjectPriorityLevel::High, 'Sistema propio para proyectos, tareas y documentación.'],
        ['Wiki del equipo', '📝', ProjectPriorityLevel::Low, 'Documentación técnica y funcional para el equipo de soporte.'],
        ['Curso de Laravel', '🎓', ProjectPriorityLevel::None, 'Material y grabaciones para el curso interno.'],
    ];

    /**
     * Seed demo projects into the demo user's workspace.
     */
    public function run(): void
    {
        $owner = User::query()->where('email', 'demo@workbench.test')->firstOrFail();
        $workspace = $owner->ownedWorkspaces()->firstOrFail();

        foreach (self::PROJECTS as [$name, $icon, $priority, $description]) {
            if ($workspace->projects()->where('name', $name)->exists()) {
                continue;
            }

            Project::factory()->for($workspace)->create([
                'name' => $name,
                'icon' => $icon,
                'priority' => $priority,
                'description' => $description,
                'due_on' => null,
            ]);
        }
    }
}
