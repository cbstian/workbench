<?php

namespace App\Console\Commands;

use App\Actions\Workspaces\GrantAdminRoleToSuperAdmin;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Gives a super admin the admin role in the workspaces of their account, so
 * they can be on project teams and be assigned to tasks (RN-18).
 */
class GrantSuperAdminRole extends Command
{
    /**
     * @var string
     */
    protected $signature = 'workbench:grant-admin
                            {email : Correo del Super admin}
                            {--workspace= : Nombre o UUID del espacio (por defecto, todos los de su cuenta)}';

    /**
     * @var string
     */
    protected $description = 'Da el rol de admin a un Super admin en los espacios de su cuenta';

    public function handle(GrantAdminRoleToSuperAdmin $grant): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $this->components->error("No existe un usuario con el correo {$email}.");

            return self::FAILURE;
        }

        if (! $user->isSuperAdmin()) {
            $this->components->error("{$user->email} no es Super admin: no es dueño de ninguna cuenta.");

            return self::FAILURE;
        }

        $workspaces = $this->workspacesOf($user);

        if ($workspaces === null) {
            return self::FAILURE;
        }

        if ($workspaces->isEmpty()) {
            $this->components->warn("{$user->email} aún no tiene espacios en su cuenta. Al crear uno quedará como admin.");

            return self::SUCCESS;
        }

        foreach ($workspaces as $workspace) {
            $result = $grant->handle($user, $workspace);

            $this->components->twoColumnDetail($workspace->name, match ($result) {
                GrantAdminRoleToSuperAdmin::GRANTED => '<fg=green>rol admin asignado</>',
                GrantAdminRoleToSuperAdmin::UPGRADED => '<fg=green>cambiado a admin</>',
                default => '<fg=gray>ya era admin</>',
            });
        }

        $this->components->info("{$user->email} es admin en ".trans_choice('{1} 1 espacio|[2,*] :count espacios', $workspaces->count()).'. Ya puede estar en equipos de proyecto y recibir tareas.');

        return self::SUCCESS;
    }

    /**
     * Workspaces to update: the one asked for (it must belong to the user's
     * account) or all of the account. Null after reporting an error.
     *
     * @return Collection<int, Workspace>|null
     */
    private function workspacesOf(User $user): ?Collection
    {
        $owned = Workspace::query()->where('account_id', $user->ownedAccount->id)->orderBy('name');
        $wanted = $this->option('workspace');

        if ($wanted === null || $wanted === '') {
            return $owned->get();
        }

        $matches = (clone $owned)
            ->when(
                Str::isUuid($wanted),
                fn ($query) => $query->where('uuid', $wanted),
                fn ($query) => $query->whereRaw('lower(name) = ?', [mb_strtolower(trim($wanted))]),
            )
            ->get();

        if ($matches->isEmpty()) {
            $exists = Workspace::query()
                ->when(Str::isUuid($wanted), fn ($query) => $query->where('uuid', $wanted), fn ($query) => $query->whereRaw('lower(name) = ?', [mb_strtolower(trim($wanted))]))
                ->exists();

            $this->components->error($exists
                ? "{$user->email} no es Super admin del espacio «{$wanted}»: pertenece a otra cuenta."
                : "No existe el espacio «{$wanted}» en la cuenta de {$user->email}.");

            return null;
        }

        return $matches;
    }
}
