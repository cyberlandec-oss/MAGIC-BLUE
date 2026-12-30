<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\Posts\PostApprovalService;
use App\Services\Publishing\PublishDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

class DispatchDuePosts extends Command
{
    protected $signature = 'posts:dispatch-due';

    protected $description = 'Claim due scheduled posts and dispatch their per-target publish jobs.';

    public function handle(PublishDispatcher $dispatcher, PostApprovalService $approvals): int
    {
        $now = Date::now();
        $cutoff = $now->copy()->subMinutes((int) config('posts.missed_after_minutes'));

        // Posts overdue beyond the staleness window are never published late; mark
        // them missed in one idempotent bulk update (no dispatch, no claim race).
        Post::query()
            ->withoutGlobalScopes()
            ->where('status', PostStatus::Scheduled->value)
            ->where('scheduled_at', '<', $cutoff)
            ->update(['status' => PostStatus::Missed->value]);

        // Catch-up: claim posts due now and overdue by no more than the window.
        $candidateIds = Post::query()
            ->withoutGlobalScopes()
            ->where('status', PostStatus::Scheduled->value)
            ->whereBetween('scheduled_at', [$cutoff, $now])
            ->pluck('id')
            ->all();

        if ($candidateIds === []) {
            return self::SUCCESS;
        }

        foreach ($candidateIds as $id) {
            $due = Post::query()->withoutGlobalScopes()->whereKey($id)->first();

            // Never publish without the client's approval, nor hours later whenever
            // it arrives: the team picks a new time.
            if ($due !== null && $approvals->blocks($due)) {
                $missed = Post::query()
                    ->withoutGlobalScopes()
                    ->whereKey($id)
                    ->where('status', PostStatus::Scheduled->value)
                    ->update(['status' => PostStatus::Missed->value]);

                if ($missed === 1) {
                    $approvals->notifyMissing($due);
                }

                continue;
            }

            // Per-row atomic claim: the conditional update flips exactly the rows still
            // `scheduled`, so it returns 1 only for the run that actually won the claim.
            // We fan out ONLY for those, never picking up another run's already-claimed rows.
            $claimed = Post::query()
                ->withoutGlobalScopes()
                ->where('id', $id)
                ->where('status', PostStatus::Scheduled->value)
                ->update(['status' => PostStatus::Publishing->value]);

            if ($claimed !== 1) {
                continue;
            }

            $post = Post::query()->withoutGlobalScopes()->where('id', $id)->firstOrFail();
            $dispatcher->dispatchForPost($post);
        }

        return self::SUCCESS;
    }
}
