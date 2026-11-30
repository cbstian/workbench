<?php

namespace Database\Factories;

use App\Models\McpConnection;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Laravel\Passport\Client;

/**
 * @extends Factory<McpConnection>
 */
class McpConnectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'oauth_client_id' => fn (): string => Client::query()->forceCreate([
                'name' => 'Claude',
                'secret' => null,
                'provider' => null,
                'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
                'grant_types' => ['authorization_code', 'refresh_token'],
                'revoked' => false,
            ])->getKey(),
            'workspace_id' => Workspace::factory(),
            'last_used_at' => null,
        ];
    }
}
