<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ApprovalStatus;
use App\Models\Post;
use App\Models\PostApproval;
use App\Models\PostApprovalDecision;
use App\Models\PostMedia;
use App\Services\Posts\PostApprovalService;

final class ApprovalView
{
    /**
     * @return array{status: string|null, url: string|null, note: string|null, requested_at: string|null, decisions: list<array<string, mixed>>}
     */
    public static function forTeam(Post $post): array
    {
        $service = app(PostApprovalService::class);
        $approval = $post->approval;

        return [
            'status' => $service->status($post)?->value,
            'url' => $approval !== null ? $service->url($approval) : null,
            'note' => $approval?->note,
            'requested_at' => $approval?->requested_at->toIso8601String(),
            'decisions' => $approval === null ? [] : array_map(
                fn (PostApprovalDecision $decision): array => [...self::decision($decision), 'content' => $decision->content],
                self::decisions($approval),
            ),
        ];
    }

    /**
     * What the client may see. While the team is changing the post it is left out,
     * so nobody reviews half-finished work.
     *
     * @return array<string, mixed>|null
     */
    public static function forClient(Post $post): ?array
    {
        $service = app(PostApprovalService::class);
        $approval = $post->approval;

        if ($approval === null) {
            return null;
        }

        $status = $service->status($post);
        $ready = $status !== ApprovalStatus::Outdated;
        $workspace = $post->workspace()->with('postingSchedule')->firstOrFail();

        return [
            'workspace' => $workspace->name,
            'status' => $status?->value,
            'can_answer' => $ready && $service->isUnpublished($post),
            'published' => ! $service->isUnpublished($post),
            'note' => $ready ? $approval->note : null,
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'timezone' => $workspace->postingSchedule->timezone ?? 'UTC',
            'version' => $ready ? $approval->content_hash : null,
            'targets' => ! $ready ? [] : array_map(fn (array $target): array => [
                'platform' => $target['platform'],
                'handle' => $target['handle'],
                'display_name' => $target['display_name'],
                'avatar_url' => $target['avatar_url'],
                'format' => $target['format'],
                'items' => array_map(fn (array $item): array => [
                    'text' => $item['text'],
                    'media' => array_map(fn (PostMedia $media): array => [
                        'id' => $media->id,
                        'url' => $media->url(),
                        'mime' => $media->mime,
                        'kind' => $media->kind,
                        'alt_text' => $media->alt_text,
                    ], $item['media']),
                ], $target['items']),
            ], $service->content($post)),
            'decisions' => array_map(self::decision(...), self::decisions($approval)),
        ];
    }

    /**
     * @return list<PostApprovalDecision>
     */
    private static function decisions(PostApproval $approval): array
    {
        return array_values($approval->decisions()->limit(20)->get()->all());
    }

    /**
     * @return array{id: string, status: string, name: string, comment: string|null, created_at: string}
     */
    private static function decision(PostApprovalDecision $decision): array
    {
        return [
            'id' => $decision->id,
            'status' => $decision->status->value,
            'name' => $decision->name,
            'comment' => $decision->comment,
            'created_at' => $decision->created_at->toIso8601String(),
        ];
    }
}
