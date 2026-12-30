<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Enums\ApprovalStatus;
use App\Enums\Platform;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Exceptions\ApprovalRequiredException;
use App\Models\Post;
use App\Models\PostApproval;
use App\Models\PostApprovalDecision;
use App\Models\PostMedia;
use App\Models\PostMediaPlacement;
use App\Models\PostTarget;
use App\Models\User;
use App\Notifications\ApprovalMissingNotification;
use App\Notifications\ClientDecisionNotification;
use App\Services\Publishing\SegmentMediaResolver;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Client approval of posts. A post with an active approval may only be published
 * while its content is exactly what the client approved.
 */
class PostApprovalService
{
    /** Posts that have not gone out, so an approval still means something. */
    private const array UNPUBLISHED = [
        PostStatus::Draft,
        PostStatus::Scheduled,
        PostStatus::Missed,
        PostStatus::Failed,
    ];

    public function __construct(private readonly SegmentMediaResolver $segmentMedia) {}

    /**
     * What each account will publish: its texts in order, each with its media.
     *
     * @return list<array{account_id: string, platform: string, handle: string|null, display_name: string|null, avatar_url: string|null, format: string, items: list<array{text: string, media: list<PostMedia>}>}>
     */
    public function content(Post $post): array
    {
        $post->loadMissing(['targets.account', 'targets.placements', 'media']);

        return array_values($post->targets
            ->sortBy('connected_account_id')
            ->map(function (PostTarget $target) use ($post): array {
                $media = $this->segmentMedia->resolve(
                    sections: $target->sections,
                    sectionSources: $target->section_sources ?? [],
                    segmentBreaks: $target->segment_breaks ?? [],
                    placements: array_values($target->placements->map(fn (PostMediaPlacement $placement): array => [
                        'post_media_id' => $placement->post_media_id,
                        'segment_ref' => $placement->segment_ref,
                        'position' => $placement->position,
                    ])->all()),
                    allMedia: array_values($post->media->all()),
                );

                $items = [];
                foreach ($target->sections === [] ? [''] : $target->sections as $index => $text) {
                    $items[] = ['text' => $text, 'media' => $media[$index] ?? []];
                }

                return [
                    'account_id' => (string) $target->connected_account_id,
                    'platform' => $target->platform->value,
                    'handle' => $target->account?->handle,
                    'display_name' => $target->account?->display_name,
                    'avatar_url' => $target->account?->avatar_url,
                    'format' => $target->format->value,
                    'items' => $items,
                ];
            })
            ->all());
    }

    /**
     * Identifies the content that would be published. The date is left out on
     * purpose: moving a post on the calendar does not need a new approval.
     */
    public function fingerprint(Post $post): string
    {
        $content = array_map(fn (array $target): array => [
            $target['account_id'],
            $target['format'],
            array_map(fn (array $item): array => [
                $item['text'],
                array_map(fn (PostMedia $media): array => [$media->id, $media->path, $media->alt_text], $item['media']),
            ], $target['items']),
        ], $this->content($post));

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
    }

    /**
     * Null when the post does not need an approval.
     */
    public function status(Post $post): ?ApprovalStatus
    {
        $approval = $post->approval;

        if ($approval === null) {
            return null;
        }

        return ! $this->isUnpublished($post) || hash_equals($approval->content_hash, $this->fingerprint($post))
            ? $approval->status
            : ApprovalStatus::Outdated;
    }

    public function isUnpublished(Post $post): bool
    {
        return in_array($post->status, self::UNPUBLISHED, true);
    }

    /**
     * Whether publishing must wait. Reads the database, not the given instance, so
     * an edit or answer from a moment ago counts.
     */
    public function blocks(Post $post): bool
    {
        $approval = PostApproval::query()->where('post_id', $post->id)->whereNull('cancelled_at')->first();

        if ($approval === null) {
            return false;
        }

        $current = Post::query()->withoutGlobalScopes()->whereKey($post->id)->firstOrFail();

        // Part of it is already public, so the rest is what was approved then.
        if ($current->targets->contains(fn (PostTarget $target): bool => $target->status === PostTargetStatus::Published)) {
            return false;
        }

        return $approval->status !== ApprovalStatus::Approved
            || ! hash_equals($approval->content_hash, $this->fingerprint($current));
    }

    /**
     * @throws ApprovalRequiredException
     */
    public function ensureApproved(Post $post): void
    {
        if ($this->blocks($post)) {
            throw new ApprovalRequiredException(self::blockedMessage());
        }
    }

    public static function blockedMessage(): string
    {
        return __('This post needs client approval before it can be published.');
    }

    /**
     * Why the post cannot be sent to the client yet, or null. Sending something
     * the networks would refuse would waste the client's approval.
     */
    public function problem(Post $post, PublishPrecheck $precheck): ?string
    {
        if (! $this->isUnpublished($post)) {
            return __('This post has already been published.');
        }

        $post->loadMissing(['targets.account', 'targets.placements', 'media']);

        if ($post->targets->isEmpty()) {
            return __('Select at least one account to publish.');
        }

        $blocked = $precheck->blockingTargets($post)[0] ?? null;

        return $blocked === null
            ? null
            : $precheck->describe($blocked['issues'], Platform::from($blocked['platform']));
    }

    /**
     * Send the current content to the client. The link stays the same for the
     * life of the post, unless the approval was removed in between.
     */
    public function request(Post $post, User $user, ?string $note): PostApproval
    {
        return DB::transaction(function () use ($post, $user, $note): PostApproval {
            $post = Post::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($post->id);
            $approval = PostApproval::query()->where('post_id', $post->id)->first() ?? new PostApproval(['post_id' => $post->id]);

            if (! $approval->exists || $approval->cancelled_at !== null) {
                $token = Str::random(43);
                $approval->fill(['token' => $token, 'token_hash' => hash('sha256', $token)]);
            }

            $hash = $this->fingerprint($post);

            // Already approved as it is: asking again would only undo the answer.
            if ($approval->exists
                && $approval->cancelled_at === null
                && $approval->status === ApprovalStatus::Approved
                && hash_equals($approval->content_hash, $hash)) {
                return $approval;
            }

            $approval->fill([
                'requested_by' => $user->id,
                'status' => ApprovalStatus::Pending,
                'content_hash' => $hash,
                'note' => $note,
                'requested_at' => now(),
                'cancelled_at' => null,
            ])->save();

            return $approval;
        });
    }

    /**
     * Let the post be published without the client, and close the link.
     */
    public function cancel(PostApproval $approval): void
    {
        $approval->update(['cancelled_at' => now()]);
    }

    public function find(string $token): ?PostApproval
    {
        return PostApproval::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('cancelled_at')
            ->first();
    }

    public function url(PostApproval $approval): string
    {
        return route('approvals.show', $approval->token);
    }

    /**
     * Record the client's answer. Returns null when the post is no longer the one
     * they were looking at, or has already gone out.
     */
    public function decide(PostApproval $approval, ApprovalStatus $status, string $name, ?string $comment, string $seenHash): ?PostApprovalDecision
    {
        $decision = DB::transaction(function () use ($approval, $status, $name, $comment, $seenHash): ?PostApprovalDecision {
            $post = Post::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($approval->post_id);
            $approval->refresh();
            $hash = $this->fingerprint($post);

            if ($approval->cancelled_at !== null
                || ! $this->isUnpublished($post)
                || ! hash_equals($approval->content_hash, $hash)
                || ! hash_equals($seenHash, $hash)) {
                return null;
            }

            $approval->update(['status' => $status]);

            return $approval->decisions()->create([
                'status' => $status,
                'name' => $name,
                'comment' => $comment,
                'content_hash' => $hash,
                'content' => array_map(fn (array $target): array => [
                    'platform' => $target['platform'],
                    'account' => $target['handle'],
                    'text' => implode("\n\n", array_column($target['items'], 'text')),
                    'media_count' => count(array_merge(...array_column($target['items'], 'media'))),
                ], $this->content($post)),
            ]);
        });

        if ($decision !== null) {
            $this->notifyTeam($approval, new ClientDecisionNotification($decision));
        }

        return $decision;
    }

    /**
     * Tell the team a scheduled post reached its time without an approval.
     */
    public function notifyMissing(Post $post): void
    {
        $approval = $post->approval()->first();

        if ($approval !== null) {
            $this->notifyTeam($approval, new ApprovalMissingNotification($post));
        }
    }

    private function notifyTeam(PostApproval $approval, Notification $notification): void
    {
        $post = Post::query()->withoutGlobalScopes()->findOrFail($approval->post_id);

        User::query()
            ->whereKey(array_unique(array_filter([$approval->requested_by, $post->author_id])))
            ->get()
            ->filter(fn (User $user): bool => $user->isMemberOfWorkspace($post->workspace_id))
            ->each(fn (User $user) => $user->notify($notification));
    }
}
