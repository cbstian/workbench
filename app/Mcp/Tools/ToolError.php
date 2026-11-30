<?php

namespace App\Mcp\Tools;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * A request the MCP client can fix (unknown record, missing permission).
 * Laravel MCP returns the message of an AuthorizationException to the client
 * as a tool error, also in production, so this extends it.
 */
class ToolError extends AuthorizationException {}
