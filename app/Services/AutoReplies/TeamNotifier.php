<?php

declare(strict_types=1);

namespace App\Services\AutoReplies;

use App\Enums\AutoReplyReason;
use App\Models\AutoReplyLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Notifications\AutoReplyNeedsPersonNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the people who run the workspace that somebody is waiting for them.
 */
class TeamNotifier
{
    public function tell(AutoReplyLog $log): void
    {
        // One warning a day is enough for a problem that affects every reply.
        if ($log->reason !== AutoReplyReason::Delicate
            && ! Cache::add("auto-reply-warning:{$log->connected_account_id}:{$log->reason?->value}", true, now()->addDay())) {
            return;
        }

        $people = Workspace::query()->findOrFail($log->workspace_id)->members()->with('user')->get()
            ->map(fn (WorkspaceMembership $membership): ?User => $membership->user)
            ->filter(fn (?User $user): bool => $user?->hasAllPermissions(['workspace.update'], $log->workspace_id) === true);

        Notification::send($people, new AutoReplyNeedsPersonNotification($log));
    }
}
