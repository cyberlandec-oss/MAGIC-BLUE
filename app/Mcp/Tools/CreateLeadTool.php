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
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Record a lead with a name or an email. It starts in the "new" stage. Only owners and admins of the workspace may.')]
class CreateLeadTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Draft;

    public function handle(Request $request): Response
    {
        $workspaceId = $this->bindWorkspace($request);
        if ($workspaceId === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'create', CrmLead::class)) {
            return $denied;
        }

        $lead = CrmLead::query()->create([
            ...array_diff_key($request->validate(SalesRules::lead('nullable', $workspaceId)), ['status' => 0]),
            'status' => LeadStatus::New->value,
            'workspace_id' => $workspaceId,
        ]);

        return $this->json(['lead' => SalesView::lead($lead)]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Name. A lead needs a name or an email.'),
            'email' => $schema->string(),
            'sales_campaign_id' => $schema->string()->description('Campaign the lead came from (id from list_campaigns).'),
        ];
    }
}
