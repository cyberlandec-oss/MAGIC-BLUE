<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\LeadStatus;
use App\Enums\McpAccess;
use App\Mcp\Tools\Concerns\WorkspaceTool;
use App\Models\CrmLead;
use App\Support\SalesView;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Leads recorded in the workspace, newest first, with the total per stage. A stage is what the team declared, not a confirmed sale.')]
class ListLeadsTool extends WorkspaceTool
{
    protected McpAccess $access = McpAccess::Read;

    public function handle(Request $request): Response
    {
        if ($this->bindWorkspace($request) === null) {
            return Response::error('This connection is not bound to a workspace. Reconnect and select a workspace.');
        }

        if ($denied = $this->authorize($request, 'viewAny', CrmLead::class)) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(LeadStatus::class)],
            'campaign_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $matching = CrmLead::query()
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($validated['campaign_id'] ?? null, fn ($query, $campaignId) => $query->where('sales_campaign_id', $campaignId));

        return $this->json([
            'totals_by_status' => (clone $matching)->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status'),
            'leads' => $matching
                ->with('campaign:id,name')
                ->latest()
                ->limit($validated['limit'] ?? 25)
                ->get()
                ->map(SalesView::lead(...)),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_column(LeadStatus::cases(), 'value'))->description('Only leads in this stage.'),
            'campaign_id' => $schema->string()->description('Only leads of this campaign.'),
            'limit' => $schema->integer()->description('How many to return (1-100, default 25).'),
        ];
    }
}
