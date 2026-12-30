<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PostApprovalDecisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One answer from the client, with the content they saw. Never edited.
 *
 * @property string $id
 * @property string $post_approval_id
 * @property ApprovalStatus $status
 * @property string $name
 * @property string|null $comment
 * @property string $content_hash
 * @property list<array{platform: string, account: string|null, text: string, media_count: int}> $content
 * @property CarbonImmutable $created_at
 */
#[Fillable(['post_approval_id', 'status', 'name', 'comment', 'content_hash', 'content'])]
class PostApprovalDecision extends Model
{
    /** @use HasFactory<PostApprovalDecisionFactory> */
    use HasFactory, HasUuids;

    #[Override]
    protected function casts(): array
    {
        return ['status' => ApprovalStatus::class, 'content' => 'array'];
    }

    /** @return BelongsTo<PostApproval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(PostApproval::class, 'post_approval_id');
    }
}
