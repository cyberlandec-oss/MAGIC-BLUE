<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Enums\SalesCampaignStatus;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\SalesCampaign;
use App\Support\SalesRules;
use App\Support\SalesView;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create a marketing campaign with its UTM values. Only owners and admins of the workspace may.')]
class CreateCampaignTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request): Response
    {
        $workspaceId = $this->bindWorkspace($request);
        if ($workspaceId === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'create', SalesCampaign::class)) {
            return $denied;
        }

        $campaign = SalesCampaign::query()->create([
            'status' => SalesCampaignStatus::Draft->value,
            ...array_filter($request->validate(SalesRules::campaign('nullable')), fn (mixed $value): bool => $value !== null),
            'workspace_id' => $workspaceId,
        ]);

        return $this->json(['campaign' => SalesView::campaign($campaign->loadCount('leads'))]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Campaign name.')->required(),
            'utm_source' => $schema->string()->description('For example facebook.'),
            'utm_medium' => $schema->string()->description('For example social.'),
            'utm_campaign' => $schema->string()->description('Campaign key used in links.'),
            'utm_term' => $schema->string(),
            'utm_content' => $schema->string(),
            'starts_on' => $schema->string()->description('YYYY-MM-DD.'),
            'ends_on' => $schema->string()->description('YYYY-MM-DD, not before starts_on.'),
            'track_clicks' => $schema->boolean()->description('Count clicks by publishing the links of its posts as short links. Default true.'),
            'status' => $schema->string()->enum(array_column(SalesCampaignStatus::cases(), 'value')),
        ];
    }
}
