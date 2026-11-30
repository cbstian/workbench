{{-- Consent screen of the OAuth flow used by MCP clients (Passport::authorizationView). --}}
<x-layouts::guest title="Conectar cliente MCP">
    <x-auth.heading title="Conectar {{ $client->name }}"
                    description="Este cliente MCP podrá gestionar tareas y páginas de wiki con tu cuenta, en el espacio de trabajo que elijas." />

    @if ($workspaces->isEmpty())
        <x-alert color="amber" text="Tu perfil no tiene acceso al MCP. Solo los administradores pueden conectar clientes MCP." />
    @else
        <form method="POST" action="{{ route('mcp.authorize.approve') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">

            <x-select.native label="Espacio de trabajo *"
                             name="workspace"
                             :options="$workspaces->map(fn ($workspace) => ['label' => $workspace->name, 'value' => $workspace->uuid])->all()"
                             select="label:label|value:value"
                             hint="Para trabajar en otro espacio, crea otra conexión desde tu cliente MCP."
                             required />

            <x-errors />

            <x-button submit text="Autorizar" class="w-full" />
        </form>
    @endif

    <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="mt-3">
        @csrf
        @method('DELETE')
        <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
        <input type="hidden" name="auth_token" value="{{ $authToken }}">

        <x-button submit text="Rechazar" color="secondary" flat class="w-full" />
    </form>

    <p class="mt-8 text-xs text-ink-muted">Conectado como {{ $user->email }}.</p>
</x-layouts::guest>
