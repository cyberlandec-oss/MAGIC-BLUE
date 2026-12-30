<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostApprovalService;
use App\Services\Posts\PublishPrecheck;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Send a post to the client for approval, or send it again after changes. Returns the private link to give the client; nothing is sent to them automatically. The post cannot be published until they approve it.')]
class RequestClientApprovalTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request, PostApprovalService $approvals, PublishPrecheck $precheck): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        $validated = $request->validate([
            'post_id' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $post = Post::query()->whereKey($validated['post_id'])->first();
        if ($post === null) {
            return Response::error('No post with that id exists in this workspace.');
        }

        if ($denied = $this->authorize($request, 'update', $post)) {
            return $denied;
        }

        if ($notEditable = $this->requireEditable($post)) {
            return $notEditable;
        }

        if (($problem = $approvals->problem($post, $precheck)) !== null) {
            return Response::error($problem);
        }

        /** @var User $user authorize() refuses a request without one */
        $user = $request->user();
        $approval = $approvals->request($post, $user, $validated['note'] ?? null);

        return $this->json(['status' => $approval->status->value, 'client_link' => $approvals->url($approval)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->string()->description('Id of the post.')->required(),
            'note' => $schema->string()->description('Optional message the client reads above the post.'),
        ];
    }
}
