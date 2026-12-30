<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Conversation;
use App\Models\Post;
use App\Support\ConversationListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Direct message conversations of the connected accounts, most recent first. Use get_conversation to read one. Does not mark them as read.')]
class ListConversationsTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Read;

    public function handle(Request $request): Response
    {
        $workspaceId = $this->bindWorkspace($request);
        if ($workspaceId === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'viewAny', Post::class)) {
            return $denied;
        }

        $validated = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $conversations = Conversation::query()
            ->where('workspace_id', $workspaceId)
            ->whereNull('archived_at')
            ->when($validated['unread'] ?? false, fn ($query) => $query->where('unread_count', '>', 0))
            ->with('account')
            ->orderByDesc('last_message_at')
            ->limit($validated['limit'] ?? 25)
            ->get()
            ->map(fn (Conversation $conversation): array => array_diff_key(
                ConversationListItem::make($conversation),
                ['counterpart_avatar_url' => 0],
            ));

        return $this->json(['notice' => self::UNTRUSTED_NOTICE, 'conversations' => $conversations]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'unread' => $schema->boolean()->description('Only conversations with unread messages.'),
            'limit' => $schema->integer()->description('How many to return (1-100, default 25).'),
        ];
    }
}
