<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\PostStatus;
use App\Enums\SalesCampaignStatus;
use App\Http\Requests\Commercial\StoreCrmLeadRequest;
use App\Http\Requests\Commercial\StoreSalesCampaignRequest;
use App\Http\Requests\Commercial\UpdateCrmLeadRequest;
use App\Http\Requests\Commercial\UpdateSalesCampaignRequest;
use App\Models\CrmLead;
use App\Models\SalesCampaign;
use App\Models\TrackedLink;
use App\Services\Links\CampaignReport;
use App\Services\Links\TrackedLinks;
use App\Support\SalesView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function index(Request $request, TrackedLinks $links): Response
    {
        $user = $request->user();
        $workspaceId = $user->current_workspace_id;

        abort_unless($user->can('viewAny', SalesCampaign::class), 403);
        abort_unless($user->can('viewAny', CrmLead::class), 403);

        $leadSummary = array_fill_keys(
            array_map(
                fn (LeadStatus $status): string => $status->value,
                LeadStatus::cases(),
            ),
            0,
        );

        foreach (
            CrmLead::query()
                ->where('workspace_id', $workspaceId)
                ->selectRaw('status, COUNT(*) AS record_count')
                ->groupBy('status')
                ->pluck('record_count', 'status') as $status => $recordCount
        ) {
            $leadSummary[$status] = (int) $recordCount;
        }

        $clicks = TrackedLink::query()
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('sales_campaign_id')
            ->selectRaw('sales_campaign_id, SUM(clicks) AS click_count')
            ->groupBy('sales_campaign_id')
            ->pluck('click_count', 'sales_campaign_id');

        return Inertia::render('sales/index', [
            'campaigns' => SalesCampaign::query()
                ->where('workspace_id', $workspaceId)
                ->withCount(['leads', 'posts' => fn (Builder $query) => $query->where('status', '!=', PostStatus::Deleted)])
                ->latest()
                ->get()
                ->map(fn (SalesCampaign $campaign): array => [
                    ...SalesView::campaign($campaign),
                    'posts_count' => $campaign->posts_count,
                    // Null when it has no counted links yet.
                    'clicks' => $clicks->has($campaign->id) ? (int) $clicks->get($campaign->id) : null,
                ])->all(),
            'countsClicks' => $links->canShorten(),
            'leads' => CrmLead::query()
                ->where('workspace_id', $workspaceId)
                ->with('campaign:id,name')
                ->latest()
                ->limit(100)
                ->get()
                ->map(SalesView::lead(...))->all(),
            'leadSummary' => $leadSummary,
            'canManage' => $user->can('create', SalesCampaign::class)
                && $user->can('create', CrmLead::class),
        ]);
    }

    public function storeCampaign(StoreSalesCampaignRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] ??= SalesCampaignStatus::Draft->value;
        $data['workspace_id'] = $request->user()->current_workspace_id;

        SalesCampaign::query()->create($data);

        return to_route('sales.index')->with('success', __('Campaign created.'));
    }

    public function showCampaign(Request $request, CampaignReport $report, TrackedLinks $links, string $campaign): Response
    {
        abort_unless($request->user()->can('viewAny', SalesCampaign::class), 403);

        $campaignModel = SalesCampaign::query()
            ->where('workspace_id', $request->user()->current_workspace_id)
            ->findOrFail($campaign);

        return Inertia::render('sales/show', [
            'report' => $report->build($campaignModel),
            'countsClicks' => $links->canShorten(),
        ]);
    }

    public function updateLead(UpdateCrmLeadRequest $request, string $lead): RedirectResponse
    {
        $leadModel = CrmLead::query()
            ->where('workspace_id', $request->user()->current_workspace_id)
            ->findOrFail($lead);
        $this->authorize('update', $leadModel);

        $leadModel->update($request->validated());

        return to_route('sales.index')->with('success', __('Lead updated.'));
    }

    public function updateCampaign(UpdateSalesCampaignRequest $request, string $campaign): RedirectResponse
    {
        $campaignModel = SalesCampaign::query()
            ->where('workspace_id', $request->user()->current_workspace_id)
            ->findOrFail($campaign);
        $this->authorize('update', $campaignModel);
        $campaignModel->update($request->validated());

        return to_route('sales.index')->with('success', __('Campaign updated.'));
    }

    public function storeLead(StoreCrmLeadRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['status']);
        $data['workspace_id'] = $request->user()->current_workspace_id;

        CrmLead::query()->create($data);

        return to_route('sales.index')->with('success', __('Lead created.'));
    }

    public function destroyCampaign(Request $request, string $campaign): RedirectResponse
    {
        $campaignModel = SalesCampaign::query()
            ->where('workspace_id', $request->user()->current_workspace_id)
            ->findOrFail($campaign);
        $this->authorize('delete', $campaignModel);
        $campaignModel->delete();

        return to_route('sales.index')->with('success', __('Campaign deleted.'));
    }

    public function destroyLead(Request $request, string $lead): RedirectResponse
    {
        $leadModel = CrmLead::query()
            ->where('workspace_id', $request->user()->current_workspace_id)
            ->findOrFail($lead);
        $this->authorize('delete', $leadModel);
        $leadModel->delete();

        return to_route('sales.index')->with('success', __('Lead deleted.'));
    }
}
