{{--
    Quick view of an organization over the organizations list (Clients\Index).

    Variables:
    - $client: the previewed organization loaded with Client::withSummary(), or null.
--}}
<x-modal wire="showPreview" id="client-preview" :title="$client?->name ?? 'Vista rápida'" size="4xl" center scrollable>
    @if ($client)
        <div class="space-y-6" wire:key="client-preview-{{ $client->uuid }}">
            <div class="flex items-start gap-3">
                <x-app.client-logo :client="$client" size="lg" />
                <p class="min-w-0 flex-1 text-sm whitespace-pre-line text-ink-muted">{{ $client->description ?? 'Sin descripción' }}</p>
                <x-app.copy-id :value="$client->uuid" of="de la organización" text="Copiar ID" class="shrink-0 text-sm" />
            </div>

            @include('livewire.clients.partials.summary', ['client' => $client, 'pages' => $this->previewPages])
        </div>
    @endif

    <x-slot:footer>
        <div class="flex w-full flex-wrap justify-end gap-2">
            <x-button flat color="secondary" text="Cerrar" sm wire:click="$set('showPreview', false)" />
            @if ($client)
                <x-button outline icon="pencil-square" text="Editar" sm wire:click="edit('{{ $client->uuid }}')" />
                <x-button outline icon="book-open" text="Wiki" sm :href="route('clients.wiki', $client)" wire:navigate />
                <x-button icon="arrow-top-right-on-square" text="Abrir organización" sm :href="route('clients.show', $client)" wire:navigate />
            @endif
        </div>
    </x-slot:footer>
</x-modal>
