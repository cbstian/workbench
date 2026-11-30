<?php

namespace App\Models;

use Database\Factories\McpConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

/**
 * An MCP client a user authorized, pinned to one workspace.
 *
 * Every MCP client registers its own OAuth client, so the pair user + client
 * identifies the connection. The workspace is chosen on the consent screen;
 * working on another workspace takes another connection.
 *
 * @property int $id
 * @property int $user_id
 * @property string $oauth_client_id
 * @property int $workspace_id
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['user_id', 'oauth_client_id', 'workspace_id', 'last_used_at'])]
class McpConnection extends Model
{
    /** @use HasFactory<McpConnectionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'oauth_client_id');
    }

    /**
     * Revokes the user's tokens for this client and forgets the connection.
     * The next connection attempt asks for consent again.
     */
    public function revoke(): void
    {
        Token::query()
            ->where('user_id', $this->user_id)
            ->where('client_id', $this->oauth_client_id)
            ->update(['revoked' => true]);

        $this->delete();
    }
}
