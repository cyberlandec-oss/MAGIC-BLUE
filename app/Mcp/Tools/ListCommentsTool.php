<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Enums\Platform;
use App\Enums\ReplyStatus;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Post;
use App\Models\PostTargetReply;
use App\Support\ReplyListItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Comments and replies people left on the published posts, newest first. Does not mark them as read.')]
class ListCommentsTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Read;

    public function handle(Request $request): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'viewAny', Post::class)) {
            return $denied;
        }

        $validated = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'post_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $comments = PostTargetReply::query()
            ->where('is_ours', false)
            ->where('status', '!=', ReplyStatus::Archived->value)
            ->when($validated['unread'] ?? false, fn ($query) => $query->whereNull('read_at'))
            ->when($validated['platform'] ?? null, fn ($query, $platform) => $query->where('platform', $platform))
            ->when($validated['post_id'] ?? null, fn ($query, $postId) => $query->whereHas('target', fn ($target) => $target->where('post_id', $postId)))
            ->with(['target.post', 'target.account'])
            ->orderByDesc('remote_created_at')
            ->limit($validated['limit'] ?? 25)
            ->get()
            ->map(fn (PostTargetReply $reply): array => array_intersect_key(ReplyListItem::make($reply), array_flip([
                'id', 'platform', 'author_handle', 'author_name', 'text', 'remote_created_at',
                'is_read', 'status', 'post_id', 'post_excerpt', 'account_handle',
            ])));

        return $this->json(['notice' => self::UNTRUSTED_NOTICE, 'comments' => $comments]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'unread' => $schema->boolean()->description('Only the ones nobody has read yet.'),
            'platform' => $schema->string()->description('Limit to one network: x, linkedin, facebook, instagram, threads, bluesky.'),
            'post_id' => $schema->string()->description('Only comments on this post.'),
            'limit' => $schema->integer()->description('How many to return (1-100, default 25).'),
        ];
    }
}
