<?php

namespace App\Mcp;

use App\Models\McpConnection;
use App\Models\User;
use App\Models\Workspace;

/**
 * Who calls the MCP server and on which workspace. Bound by
 * EnsureMcpConnection from the connection behind the access token; MCP
 * requests have no session, so CurrentWorkspace does not apply here.
 */
final readonly class McpContext
{
    public function __construct(
        public User $user,
        public Workspace $workspace,
        public ?McpConnection $connection = null,
    ) {}
}
