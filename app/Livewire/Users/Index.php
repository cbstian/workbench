<?php

namespace App\Livewire\Users;

use App\Enums\WorkspaceRole;
use App\Livewire\Concerns\WithCurrentWorkspace;
use App\Livewire\Forms\WorkspaceUserForm;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Support\Impersonation;
use App\Support\ItemIcon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Users of the current workspace and their roles (E3, F-04).
 *
 * The super admin creates admins, members and client users, adds users of
 * the account, changes roles and access, removes users from the workspace,
 * and deactivates, deletes or restores the users of the account (RN-14).
 *
 * An admin sees the teams of their projects and only creates members with
 * access to those projects (RN-21, A-14, A-21).
 */
#[Title('Usuarios')]
class Index extends Component
{
    use Interactions, WithCurrentWorkspace;

    public WorkspaceUserForm $form;

    public bool $showForm = false;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    public function mount(): void
    {
        $this->authorize('viewMembers', $this->workspace);
    }

    /**
     * Whether the signed-in user is the super admin of the workspace.
     */
    #[Computed]
    public function isOwner(): bool
    {
        return auth()->user()->ownsWorkspace($this->workspace);
    }

    /**
     * Super admin of the workspace. They may also hold the admin role to be on
     * project teams, but their row is never edited, removed or deactivated
     * from this page.
     */
    #[Computed]
    public function accountOwnerId(): int
    {
        return $this->workspace->ownerId();
    }

    /**
     * Ids of the admin's projects; null for the super admin, who sees everything.
     *
     * @return list<int>|null
     */
    #[Computed]
    public function scopedProjectIds(): ?array
    {
        return $this->isOwner ? null : auth()->user()->projectIdsIn($this->workspace);
    }

    /**
     * Members the user may see: all for the super admin, the teams of their
     * projects for an admin.
     *
     * @return BelongsToMany<User, Workspace, WorkspaceMember>
     */
    private function visibleMembers(): BelongsToMany
    {
        return $this->workspace->members()
            ->when($this->scopedProjectIds !== null, fn ($query) => $query->whereHas(
                'projects',
                fn ($query) => $query->whereIn('projects.id', $this->scopedProjectIds),
            ));
    }

    /**
     * Members of the workspace with their role, clients and project count.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';
        $workspaceId = $this->workspace->id;

        return $this->visibleMembers()
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query->whereLike('users.name', $like)->orWhereLike('users.email', $like)))
            ->when(WorkspaceRole::tryFrom($this->role), fn ($query, WorkspaceRole $role) => $query->wherePivot('role', $role->value))
            ->with(['clients' => fn ($query) => $query->where('clients.workspace_id', $workspaceId)->orderBy('name')])
            ->withCount(['projects' => fn ($query) => $query->where('projects.workspace_id', $workspaceId)])
            ->orderBy('users.name')
            ->get();
    }

    /**
     * Counts per role for the filter.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function roleCounts(): array
    {
        return $this->visibleMembers()
            ->toBase()
            ->selectRaw('workspace_user.role, count(*) as total')
            ->groupBy('workspace_user.role')
            ->pluck('total', 'role')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Users of the account in the trash (logical delete, RN-14).
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function deletedUsers(): Collection
    {
        if (! $this->isOwner) {
            return new Collection;
        }

        return User::onlyTrashed()
            ->where('account_id', $this->workspace->account_id)
            ->latest('deleted_at')
            ->get();
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function clientOptions(): array
    {
        return $this->workspace->clients()->orderBy('name')->get(['id', 'name'])
            ->map(fn ($client): array => ['label' => $client->name, 'value' => $client->id])
            ->all();
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function projectOptions(): array
    {
        return $this->workspace->projects()
            ->when($this->scopedProjectIds !== null, fn ($query) => $query->whereKey($this->scopedProjectIds))
            ->orderBy('name')
            ->get(['id', 'name', 'icon'])
            ->map(fn ($project): array => ['label' => trim((app(ItemIcon::class)->emoji($project->icon) ?? '').' '.$project->name), 'value' => $project->id])
            ->all();
    }

    /**
     * @return list<array{label: string, value: int, description: string}>
     */
    #[Computed]
    public function addableUserOptions(): array
    {
        if ($this->form->mode !== WorkspaceUserForm::MODE_EXISTING) {
            return [];
        }

        return $this->form->addableUsersQuery()->orderBy('name')->get(['id', 'name', 'email'])
            ->map(fn (User $user): array => ['label' => $user->name, 'value' => $user->id, 'description' => $user->email])
            ->all();
    }

    public function create(): void
    {
        $this->authorize('createMembers', $this->workspace);

        $this->form->start(WorkspaceUserForm::MODE_CREATE, $this->workspace);
        $this->form->resetValidation();
        $this->showForm = true;
    }

    public function addExisting(): void
    {
        $this->authorize('manageMembers', $this->workspace);

        $this->form->start(WorkspaceUserForm::MODE_EXISTING, $this->workspace);
        $this->form->resetValidation();
        unset($this->addableUserOptions);
        $this->showForm = true;
    }

    public function edit(string $uuid): void
    {
        $user = $this->findMember($uuid);
        $this->authorize('update', $user);

        $this->form->setUser($user, $this->workspace);
        $this->form->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize(
            $this->form->mode === WorkspaceUserForm::MODE_CREATE ? 'createMembers' : 'manageMembers',
            $this->workspace,
        );

        if ($this->form->mode === WorkspaceUserForm::MODE_EDIT) {
            $this->authorize('update', $this->form->user);
            $this->form->update(auth()->user());
        } elseif ($this->form->mode === WorkspaceUserForm::MODE_EXISTING) {
            $this->form->addExisting(auth()->user());
        } else {
            $this->form->store(auth()->user());
        }

        $this->toast()->success(match ($this->form->mode) {
            WorkspaceUserForm::MODE_CREATE => 'Usuario creado',
            WorkspaceUserForm::MODE_EXISTING => 'Usuario agregado al espacio',
            default => 'Usuario actualizado',
        })->send();

        $this->showForm = false;
        $this->refreshLists();
    }

    public function toggleActive(string $uuid): void
    {
        $user = $this->findMember($uuid);
        $this->authorize('deactivate', $user);

        $user->forceFill($user->deactivated_at === null
            ? ['deactivated_at' => now(), 'deactivated_by_id' => auth()->id()]
            : ['deactivated_at' => null, 'deactivated_by_id' => null])->save();

        $user->deactivated_at === null
            ? $this->toast()->success('Acceso reactivado', e($user->name).' puede volver a entrar.')->send()
            : $this->toast()->success('Acceso desactivado', e($user->name).' ya no puede entrar. Sus datos se conservan.')->send();

        $this->refreshLists();
    }

    /**
     * See the app as this user; a floating bar brings the super admin back.
     */
    public function impersonate(string $uuid): void
    {
        $user = $this->findMember($uuid);
        $this->authorize('impersonate', $user);

        app(Impersonation::class)->start(auth()->user(), $user);

        $this->redirectRoute('dashboard');
    }

    public function confirmRemove(string $uuid): void
    {
        $user = $this->findMember($uuid);

        if ($this->refusesAccountOwner($user)) {
            return;
        }

        $this->dialog()
            ->question('¿Quitar a '.e($user->name).' de '.e($this->workspace->name).'?', 'Pierde el acceso a este espacio, a sus proyectos y a sus asignaciones. Su usuario sigue existiendo.')
            ->confirm('Quitar del espacio', 'remove', $uuid)
            ->cancel('Cancelar')
            ->send();
    }

    public function remove(string $uuid): void
    {
        $this->authorize('manageMembers', $this->workspace);
        $user = $this->findMember($uuid);

        if ($this->refusesAccountOwner($user)) {
            return;
        }

        $this->workspace->members()->detach($user->id);

        $this->toast()->success('Usuario quitado del espacio')->send();
        $this->refreshLists();
    }

    public function confirmDelete(string $uuid): void
    {
        $user = $this->findMember($uuid);

        $this->dialog()
            ->question('¿Eliminar a '.e($user->name).'?', 'No podrá entrar a ningún espacio. El borrado es lógico: su información se conserva y puedes restaurarlo.')
            ->confirm('Eliminar usuario', 'delete', $uuid)
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(string $uuid): void
    {
        $user = $this->findMember($uuid);
        $this->authorize('delete', $user);

        $user->delete();
        $user->forceFill(['deleted_by_id' => auth()->id()])->saveQuietly();

        $this->toast()->success('Usuario eliminado', 'Puedes restaurarlo desde «Usuarios eliminados».')->send();
        $this->refreshLists();
    }

    public function restore(string $uuid): void
    {
        $user = User::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $this->authorize('restore', $user);

        $user->restore();
        $user->forceFill(['deleted_by_id' => null])->saveQuietly();

        $this->toast()->success('Usuario restaurado')->send();
        $this->refreshLists();
    }

    /**
     * The super admin cannot be removed from their own workspace: they would
     * leave every project team and lose their assignments.
     */
    private function refusesAccountOwner(User $user): bool
    {
        if ($user->id !== $this->accountOwnerId) {
            return false;
        }

        $this->toast()->error('No se puede quitar al Super admin', 'Es el dueño de la cuenta: siempre tiene acceso a este espacio.')->send();

        return true;
    }

    private function findMember(string $uuid): User
    {
        return $this->workspace->members()->where('users.uuid', $uuid)->firstOrFail();
    }

    private function refreshLists(): void
    {
        unset($this->members, $this->roleCounts, $this->deletedUsers, $this->scopedProjectIds);
    }

    public function render(): View
    {
        return view('livewire.users.index');
    }
}
