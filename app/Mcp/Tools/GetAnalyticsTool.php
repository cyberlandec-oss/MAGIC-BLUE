<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Enums\Platform;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\Post;
use App\Services\Metrics\AnalyticsReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Description('Followers, engagement and published posts of the workspace for the last N days, with the change against the previous period and the best and worst posts. Read the definitions before drawing conclusions: null means not measured, never zero.')]
class GetAnalyticsTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Read;

    public function handle(Request $request, AnalyticsReport $report): Response
    {
        $workspaceId = $this->bindWorkspace($request);
        if ($workspaceId === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'viewAny', Post::class)) {
            return $denied;
        }

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'platform' => ['nullable', Rule::enum(Platform::class)->except(Platform::Discord)],
            'account_id' => ['nullable', 'uuid'],
        ]);

        try {
            $payload = $report->build($report->filters($workspaceId, ['days' => $validated['days'] ?? 30, ...array_filter($validated)]));
        } catch (NotFoundHttpException) {
            return Response::error('No connected account with that id exists in this workspace for that network.');
        }

        return $this->json([
            'period' => $payload['filters'],
            'summary' => $payload['summary'],
            'accounts' => array_map(fn (array $account): array => array_diff_key($account, ['series' => 0, 'avatar_url' => 0]), $payload['accounts']),
            'best_posts' => array_slice($payload['ranking'], 0, 10),
            'worst_posts' => $payload['comparison']['bottom'],
            'definitions' => $payload['definitions'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->description('Length of the period in days (7-365, default 30).'),
            'platform' => $schema->string()->description('Limit to one network: x, linkedin, facebook, instagram, threads, bluesky.'),
            'account_id' => $schema->string()->description('Limit to one connected account (id from list_connected_accounts).'),
        ];
    }
}
