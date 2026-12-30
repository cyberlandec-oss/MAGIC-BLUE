<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\McpGrantWorkspace;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Passport;

/**
 * Ties each access token Passport issues to a workspace. On a token exchange that
 * is the binding the user recorded at consent (keyed by user + client). On a
 * refresh there is no new consent, so the binding moves over from the token being
 * replaced; otherwise the connection would lose its workspace every few hours.
 */
class BindWorkspaceToAccessToken
{
    public function handle(AccessTokenCreated $event): void
    {
        $isRefresh = request()->input('grant_type') === 'refresh_token';

        // SQLite does not support UPDATE … LIMIT, so we locate the row by primary
        // key first and then update by id.
        $binding = McpGrantWorkspace::query()
            ->where('mcp_grant_workspaces.user_id', $event->userId)
            ->where('mcp_grant_workspaces.client_id', $event->clientId)
            ->when(
                $isRefresh,
                // Passport revokes the replaced token right before issuing this one.
                fn ($query) => $query
                    ->join('oauth_access_tokens', 'oauth_access_tokens.id', '=', 'mcp_grant_workspaces.access_token_id')
                    ->where('oauth_access_tokens.revoked', true)
                    ->orderByDesc('oauth_access_tokens.updated_at'),
                fn ($query) => $query->whereNull('access_token_id')->latest(),
            )
            ->value('mcp_grant_workspaces.id');

        if ($binding === null) {
            return;
        }

        McpGrantWorkspace::where('id', $binding)
            ->update(['access_token_id' => $event->tokenId]);
    }
}
