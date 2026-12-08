<?php

namespace App\Livewire\Clients;

use App\Livewire\Concerns\SummarizesClient;
use App\Livewire\Concerns\WithCurrentWorkspace;
use App\Livewire\Forms\ClientForm;
use App\Models\Client;
use App\Models\Page;
use App\Support\Impersonation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * Organizations (clients) of the current workspace, managed only by the super
 * admin (E2, F-03). Each row shows its projects, users and task progress; the
 * quick view summarizes them with the latest documentation.
 */
#[Title('Organizaciones')]
class Index extends Component
{
    use Interactions, SummarizesClient, WithCurrentWorkspace, WithFileUploads;

    public ClientForm $form;

    public bool $showForm = false;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showPreview = false;

    public ?string $previewUuid = null;

    public function mount(): void
    {
        $this->authorize('viewAny', [Client::class, $this->workspace]);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';

        return $this->workspace->clients()
            ->when($this->search !== '', fn ($query) => $query->whereLike('name', $like))
            ->withSummary()
            ->orderBy('name')
            ->get();
    }

    /**
     * Open the quick view of an organization.
     */
    public function preview(string $uuid): void
    {
        $this->previewUuid = $this->findClient($uuid)->uuid;
        $this->showPreview = true;

        unset($this->previewClient, $this->previewPages);
    }

    /**
     * Organization shown in the quick view, with what the modal reads.
     */
    #[Computed]
    public function previewClient(): ?Client
    {
        if ($this->previewUuid === null) {
            return null;
        }

        return $this->workspace->clients()->where('uuid', $this->previewUuid)->withSummary()->first();
    }

    /**
     * Latest pages of the previewed organization and its projects.
     *
     * @return Collection<int, Page>
     */
    #[Computed]
    public function previewPages(): Collection
    {
        return $this->previewClient !== null ? $this->recentClientPages($this->previewClient) : new Collection;
    }

    public function create(): void
    {
        $this->authorize('create', [Client::class, $this->workspace]);

        $this->form->reset();
        $this->form->resetValidation();
        $this->form->setWorkspace($this->workspace);
        $this->showForm = true;
    }

    public function edit(string $uuid): void
    {
        $client = $this->findClient($uuid);
        $this->authorize('update', $client);

        $this->form->resetValidation();
        $this->form->setClient($client);
        $this->showForm = true;
    }

    public function save(): void
    {
        if ($this->form->client !== null) {
            $this->authorize('update', $this->form->client);
            $this->form->update();
            $this->toast()->success('Organización actualizada')->send();
        } else {
            $this->authorize('create', [Client::class, $this->workspace]);
            $this->form->store(auth()->user());
            $this->toast()->success('Organización creada', 'Ya puedes relacionarle proyectos y usuarios cliente.')->send();
        }

        $this->showForm = false;
        unset($this->clients, $this->previewClient);
        $this->dispatch('clients-changed');
    }

    /**
     * Discard the logo picked in the upload field (TallStackUI delete button).
     */
    public function deleteUpload(): void
    {
        $this->form->logo = null;
    }

    public function confirmDelete(string $uuid): void
    {
        $client = $this->findClient($uuid);

        $this->dialog()
            ->question('¿Enviar «'.e($client->name).'» a la papelera?', 'Sus proyectos siguen activos, sin organización, hasta que la restaures.')
            ->confirm('Enviar a la papelera', 'delete', $uuid)
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(string $uuid): void
    {
        $client = $this->findClient($uuid);
        $this->authorize('delete', $client);

        $client->delete();

        $this->toast()->success('Organización enviada a la papelera', 'Puedes restaurarla desde la papelera.')->send();
        $this->showPreview = false;
        unset($this->clients);
        $this->dispatch('clients-changed');
    }

    /**
     * See the app as one of the client's users; the floating bar brings the
     * super admin back to this page.
     */
    public function impersonate(string $clientUuid, string $userUuid): void
    {
        $user = $this->findClient($clientUuid)->users()->where('users.uuid', $userUuid)->firstOrFail();
        $this->authorize('impersonate', $user);

        app(Impersonation::class)->start(auth()->user(), $user, 'clients.index');

        $this->redirectRoute('dashboard');
    }

    private function findClient(string $uuid): Client
    {
        return $this->workspace->clients()->where('uuid', $uuid)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.clients.index');
    }
}
