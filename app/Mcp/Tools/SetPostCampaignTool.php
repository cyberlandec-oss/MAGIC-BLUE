<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Post;
use App\Models\SalesCampaign;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Put a post in a campaign, or take it out by leaving out campaign_id. When the post is published, its links are marked and counted for that campaign; write normal links in the text.')]
class SetPostCampaignTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        $validated = $request->validate(['post_id' => ['required', 'uuid'], 'campaign_id' => ['nullable', 'uuid']]);
        $post = Post::query()->whereKey($validated['post_id'])->first();

        if ($post === null) {
            return Response::error('No post with that id exists in this workspace.');
        }

        if ($denied = $this->authorize($request, 'assignCampaign', $post)) {
            return $denied;
        }

        $id = $validated['campaign_id'] ?? null;

        if ($id !== null && ! SalesCampaign::query()->whereKey($id)->exists()) {
            return Response::error('No campaign with that id exists in this workspace.');
        }

        $post->assignCampaign($id);

        return $this->json(['post_id' => $post->id, 'campaign_id' => $id]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->string()->description('Id from list_posts.')->required(),
            'campaign_id' => $schema->string()->description('Id from list_campaigns. Leave out to remove the post from its campaign.'),
        ];
    }
}
