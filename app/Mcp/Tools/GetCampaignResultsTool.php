<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\SalesCampaign;
use App\Services\Links\CampaignReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Results of one campaign: its posts, link clicks and interactions, by network and by post. Clicks are visits to its short links, not unique people or sales. null means not measured, 0 means measured as zero.')]
class GetCampaignResultsTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Read;

    public function handle(Request $request, CampaignReport $report): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'viewAny', SalesCampaign::class)) {
            return $denied;
        }

        $id = $request->validate(['campaign_id' => ['required', 'uuid']])['campaign_id'];
        $campaign = SalesCampaign::query()->whereKey($id)->first();

        return $campaign === null
            ? Response::error('No campaign with that id exists in this workspace.')
            : $this->json($report->build($campaign));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['campaign_id' => $schema->string()->description('Id from list_campaigns.')->required()];
    }
}
