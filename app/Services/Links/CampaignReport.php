<?php

declare(strict_types=1);

namespace App\Services\Links;

use App\Enums\MetricsStatus;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SalesCampaign;
use App\Models\TrackedLink;
use App\Support\SalesView;
use Illuminate\Support\Collection;

/**
 * What a campaign published and what came of it. Follows CONTRATO_BI.md: null
 * means not measured, zero means measured as zero.
 */
class CampaignReport
{
    /**
     * @return array<string, mixed>
     */
    public function build(SalesCampaign $campaign): array
    {
        $posts = Post::query()
            ->where('workspace_id', $campaign->workspace_id)
            ->where('sales_campaign_id', $campaign->id)
            ->where('status', '!=', PostStatus::Deleted)
            ->with('targets:id,post_id,platform,likes,comments,reposts,metrics_status')
            ->latest('updated_at')
            ->get();

        $links = TrackedLink::query()
            ->where('workspace_id', $campaign->workspace_id)
            ->where('sales_campaign_id', $campaign->id)
            ->orderByDesc('clicks')
            ->get();

        $published = $posts->whereIn('status', [PostStatus::Published, PostStatus::Partial]);
        $targets = $published->flatMap(fn (Post $post): Collection => $post->targets);
        $clicksByPost = $links->groupBy('post_id')->map(fn (Collection $group): int => (int) $group->sum('clicks'));

        return [
            'campaign' => SalesView::campaign($campaign->loadCount('leads')),
            'totals' => [
                'posts' => $posts->count(),
                'published' => $published->count(),
                'clicks' => $links->isEmpty() ? null : (int) $links->sum('clicks'),
                'interactions' => $this->interactions($targets),
                'coverage' => ['measured' => $this->measured($targets)->count(), 'total' => $targets->count()],
            ],
            'networks' => $targets
                ->groupBy(fn (PostTarget $target): string => $target->platform->value)
                ->map(function (Collection $group, string $platform) use ($links): array {
                    $own = $links->filter(fn (TrackedLink $link): bool => $link->platform->value === $platform);

                    return [
                        'platform' => $platform,
                        'posts' => $group->count(),
                        'clicks' => $own->isEmpty() ? null : (int) $own->sum('clicks'),
                        'interactions' => $this->interactions($group),
                    ];
                })
                ->sortByDesc('clicks')
                ->values()
                ->all(),
            'links' => $links
                ->groupBy('original_url')
                ->map(fn (Collection $group, string $url): array => ['url' => $url, 'clicks' => (int) $group->sum('clicks')])
                ->sortByDesc('clicks')
                ->values()
                ->take(50)
                ->all(),
            'posts' => $posts->take(100)->map(fn (Post $post): array => [
                'id' => $post->id,
                'excerpt' => $post->excerpt(),
                'status' => $post->status->value,
                'published_at' => $post->published_at?->toIso8601String(),
                'scheduled_at' => $post->scheduled_at?->toIso8601String(),
                'platforms' => $post->targets->map(fn (PostTarget $target): string => $target->platform->value)->unique()->values()->all(),
                'clicks' => $clicksByPost->get($post->id),
                'interactions' => $this->interactions($post->targets),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, PostTarget>  $targets
     */
    private function interactions(Collection $targets): ?int
    {
        $measured = $this->measured($targets);

        return $measured->isEmpty()
            ? null
            : (int) $measured->sum(fn (PostTarget $target): int => $target->likes + $target->comments + $target->reposts);
    }

    /**
     * @param  Collection<int, PostTarget>  $targets
     * @return Collection<int, PostTarget>
     */
    private function measured(Collection $targets): Collection
    {
        return $targets->filter(fn (PostTarget $target): bool => $target->metrics_status === MetricsStatus::Ok);
    }
}
