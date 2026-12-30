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
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Change a marketing campaign. Send only the fields to change. Only owners and admins of the workspace may.')]
class UpdateCampaignTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        $id = $request->validate(['campaign_id' => ['required', 'uuid']])['campaign_id'];
        $campaign = SalesCampaign::query()->whereKey($id)->first();

        if ($campaign === null) {
            return Response::error('No campaign with that id exists in this workspace.');
        }

        if ($denied = $this->authorize($request, 'update', $campaign)) {
            return $denied;
        }

        $rules = SalesRules::campaign('required');
        $campaign->update(Validator::validate(
            [...array_intersect_key(SalesView::campaign($campaign), $rules), ...array_intersect_key($request->all(), $rules)],
            $rules,
        ));

        return $this->json(['campaign' => SalesView::campaign($campaign->loadCount('leads'))]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'campaign_id' => $schema->string()->description('Id from list_campaigns.')->required(),
            'name' => $schema->string()->description('Campaign name.'),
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
