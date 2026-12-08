<?php

namespace App\Livewire\Forms;

use App\Models\Client;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\ItemIconValue;
use Closure;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

/**
 * Name, description, logo, icon and color of a client (F-03, RN-12).
 *
 * The logo is stored on the public disk under the workspace's folder. The
 * icon (emoji or `set:name` from the icon library) shows when there is no logo.
 */
class ClientForm extends Form
{
    public const string LOGO_DISK = 'public';

    public ?Client $client = null;

    public ?Workspace $workspace = null;

    public string $name = '';

    public ?string $description = null;

    public ?string $color = null;

    public ?string $icon = null;

    /**
     * New logo picked in the upload field.
     */
    public ?TemporaryUploadedFile $logo = null;

    public bool $removeLogo = false;

    public function setWorkspace(Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    public function setClient(Client $client): void
    {
        $this->client = $client;
        $this->workspace = $client->workspace;
        $this->name = $client->name;
        $this->description = $client->description;
        $this->color = $client->color;
        $this->icon = $client->icon;
        $this->logo = null;
        $this->removeLogo = false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $taken = Client::query()
                        ->where('workspace_id', $this->workspace?->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])
                        ->when($this->client !== null, fn ($query) => $query->whereKeyNot($this->client->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('validation.unique', ['attribute' => 'nombre']));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'description' => 'descripción',
            'color' => 'color',
            'icon' => 'icono',
            'logo' => 'logo',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'color.regex' => 'El color debe tener el formato #RRGGBB.',
        ];
    }

    public function store(User $creator): Client
    {
        $validated = $this->validate();

        $client = $this->workspace->clients()->create([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'color' => $validated['color'] !== null ? strtolower($validated['color']) : null,
            'icon' => $validated['icon'] ?: null,
            'created_by_id' => $creator->id,
        ]);

        $this->storeLogo($client);
        $this->reset('client', 'name', 'description', 'color', 'icon', 'logo', 'removeLogo');

        return $client;
    }

    public function update(): void
    {
        $validated = $this->validate();

        $this->client->update([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'color' => $validated['color'] !== null ? strtolower($validated['color']) : null,
            'icon' => $validated['icon'] ?: null,
        ]);

        if ($this->removeLogo && $this->logo === null && $this->client->logo_path !== null) {
            Storage::disk(self::LOGO_DISK)->delete($this->client->logo_path);
            $this->client->update(['logo_path' => null]);
        }

        $this->storeLogo($this->client);
        $this->reset('client', 'name', 'description', 'color', 'icon', 'logo', 'removeLogo');
    }

    private function storeLogo(Client $client): void
    {
        if ($this->logo === null) {
            return;
        }

        $previous = $client->logo_path;
        $path = $this->logo->storeAs(
            "workspaces/{$client->workspace->uuid}/clients/{$client->uuid}",
            'logo-'.now()->timestamp.'.'.$this->logo->extension(),
            self::LOGO_DISK,
        );

        $client->update(['logo_path' => $path]);

        if ($previous !== null) {
            Storage::disk(self::LOGO_DISK)->delete($previous);
        }
    }
}
