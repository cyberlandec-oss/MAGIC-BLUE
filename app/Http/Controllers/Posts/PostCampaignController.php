<?php

declare(strict_types=1);

namespace App\Http\Controllers\Posts;

use App\Enums\SalesCampaignStatus;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\SalesCampaign;
use App\Services\Links\TrackedLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The campaign a post belongs to.
 */
class PostCampaignController extends Controller
{
    public function index(Request $request, TrackedLinks $links): JsonResponse
    {
        abort_unless($request->user()->can('viewAny', SalesCampaign::class), 403);

        return response()->json([
            'campaigns' => SalesCampaign::query()
                ->where('workspace_id', $request->user()->current_workspace_id)
                ->where('status', '!=', SalesCampaignStatus::Archived)
                ->latest()
                ->get(['id', 'name']),
            'can_create' => $request->user()->can('create', SalesCampaign::class),
            'counts_clicks' => $links->canShorten(),
        ]);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        abort_unless($request->user()->can('assignCampaign', $post), 403);

        $validated = $request->validate([
            'campaign_id' => [
                'present', 'nullable', 'uuid',
                Rule::exists('sales_campaigns', 'id')->where('workspace_id', $post->workspace_id),
            ],
        ]);

        $post->assignCampaign($validated['campaign_id']);

        return response()->json(['campaign' => $post->campaign()->first(['id', 'name'])]);
    }
}
