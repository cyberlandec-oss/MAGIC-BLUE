<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\LeadStatus;
use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\CrmLead;
use App\Support\SalesRules;
use App\Support\SalesView;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Change a lead or move it to another stage. Send only the fields to change. Only owners and admins of the workspace may.')]
class UpdateLeadTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request): Response
    {
        $workspaceId = $this->bindWorkspace($request);
        if ($workspaceId === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        $id = $request->validate(['lead_id' => ['required', 'uuid']])['lead_id'];
        $lead = CrmLead::query()->whereKey($id)->first();

        if ($lead === null) {
            return Response::error('No lead with that id exists in this workspace.');
        }

        if ($denied = $this->authorize($request, 'update', $lead)) {
            return $denied;
        }

        $rules = SalesRules::lead('required', $workspaceId);
        $lead->update(Validator::validate(
            [...$lead->only(['name', 'email', 'sales_campaign_id']), 'status' => $lead->status->value, ...array_intersect_key($request->all(), $rules)],
            $rules,
        ));

        return $this->json(['lead' => SalesView::lead($lead->refresh())]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'lead_id' => $schema->string()->description('Id from list_leads.')->required(),
            'name' => $schema->string()->description('Name. A lead needs a name or an email.'),
            'email' => $schema->string(),
            'sales_campaign_id' => $schema->string()->description('Campaign the lead came from (id from list_campaigns).'),
            'status' => $schema->string()->enum(array_column(LeadStatus::cases(), 'value')),
        ];
    }
}
