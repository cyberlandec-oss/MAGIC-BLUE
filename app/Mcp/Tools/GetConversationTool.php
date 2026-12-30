<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Conversation;
use App\Models\DirectMessage;
use App\Models\Post;
use App\Support\ConversationListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Read the latest messages of one direct message conversation, oldest first. Does not mark it as read.')]
class GetConversationTool extends WorkspaceTool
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
            'conversation_id' => ['required', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $conversation = Conversation::query()
            ->where('workspace_id', $workspaceId)
            ->with('account')
            ->whereKey($validated['conversation_id'])
            ->first();

        if ($conversation === null) {
            return Response::error('No conversation with that id exists in this workspace.');
        }

        $messages = $conversation->messages()
            ->reorder()
            ->orderByDesc('remote_created_at')
            ->limit($validated['limit'] ?? 25)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (DirectMessage $message): array => [
                'text' => $message->text,
                'is_ours' => $message->is_ours,
                'sent_at' => $message->remote_created_at?->toIso8601String(),
                'has_attachments' => ($message->attachments ?? []) !== [],
            ]);

        return $this->json([
            'notice' => self::UNTRUSTED_NOTICE,
            'conversation' => array_diff_key(ConversationListItem::make($conversation), ['counterpart_avatar_url' => 0]),
            'messages' => $messages,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'conversation_id' => $schema->string()->description('Id from list_conversations.')->required(),
            'limit' => $schema->integer()->description('How many to return (1-100, default 25).'),
        ];
    }
}
