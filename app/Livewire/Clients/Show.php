<?php

namespace App\Livewire\Clients;

use App\Actions\Wiki\CreatePage;
use App\Livewire\Concerns\SummarizesClient;
use App\Livewire\Concerns\WithWikiTree;
use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use App\Models\Workspace;
use App\Rules\ItemIconValue;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Detail page of an organization (client), super admin only: a summary of its
 * projects, users and progress, the tree of its own wiki and the pages of its
 * projects' wikis. The tab lives in the URL.
 *
 * Opening an organization of another workspace switches to that workspace.
 */
class Show extends Component
{
    use SummarizesClient, WithWikiTree;

    /**
     * @var list<string>
     */
    public const TABS = ['resumen', 'wiki', 'paginas'];

    #[Locked]
    public Client $client;

    #[Url(as: 'vista', except: 'resumen')]
    public string $tab = 'resumen';

    #[Url(as: 'q', except: '')]
    public ?string $search = '';

    public bool $showForm = false;

    public string $title = '';

    public ?string $icon = '📄';

    public ?int $parentId = null;

    public function mount(): void
    {
        $this->authorize('view', $this->client);

        $currentWorkspace = app(CurrentWorkspace::class);

        if ($currentWorkspace->get()?->id !== $this->client->workspace_id) {
            $currentWorkspace->switchTo($this->client->workspace);
        }

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'resumen';
        }
    }

    protected function wikiWorkspace(): Workspace
    {
        return $this->client->workspace;
    }

    protected function wikiProject(): ?Project
    {
        return null;
    }

    protected function wikiClient(): ?Client
    {
        return $this->client;
    }

    public function updatedTab(string $value): void
    {
        if (! in_array($value, self::TABS, true)) {
            $this->tab = 'resumen';
        }
    }

    /**
     * The organization with what the summary reads.
     */
    #[Computed]
    public function summaryClient(): Client
    {
        return Client::query()->whereKey($this->client->id)->withSummary()->firstOrFail();
    }

    /**
     * @return Collection<int, Page>
     */
    #[Computed]
    public function recentPages(): Collection
    {
        return $this->recentClientPages($this->client, 8);
    }

    /**
     * Projects whose wiki the user may open, with their pages.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projectPages(): Collection
    {
        return $this->clientProjectPages($this->client, trim((string) $this->search));
    }

    public function create(?int $parentId = null): void
    {
        $this->authorize('viewClientWiki', [Page::class, $this->client]);

        $this->reset('title', 'icon');
        $this->resetValidation();
        $this->parentId = $parentId;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('viewClientWiki', [Page::class, $this->client]);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'parentId' => ['nullable', 'integer', 'in:'.$this->treePageIds()->implode(',')],
        ], attributes: ['title' => 'título', 'icon' => 'icono', 'parentId' => 'página padre']);

        $page = app(CreatePage::class)->handle(
            $this->client->workspace,
            null,
            auth()->user(),
            ['title' => trim($validated['title']), 'icon' => $validated['icon'] ?: null],
            $validated['parentId'] ? Page::query()->findOrFail($validated['parentId']) : null,
            client: $this->client,
        );

        $this->redirectRoute('pages.show', ['page' => $page, 'edit' => 1], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.clients.show')->title($this->client->name);
    }
}
