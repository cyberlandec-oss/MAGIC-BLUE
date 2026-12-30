<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PostApprovalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * The client approval a post needs before it may be published.
 *
 * @property string $id
 * @property string $post_id
 * @property string|null $requested_by
 * @property string $token
 * @property string $token_hash
 * @property ApprovalStatus $status
 * @property string $content_hash
 * @property string|null $note
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $cancelled_at
 */
#[Fillable(['post_id', 'requested_by', 'token', 'token_hash', 'status', 'content_hash', 'note', 'requested_at', 'cancelled_at'])]
class PostApproval extends Model
{
    /** @use HasFactory<PostApprovalFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $hidden = ['token', 'token_hash'];

    #[Override]
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'status' => ApprovalStatus::class,
            'requested_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return HasMany<PostApprovalDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(PostApprovalDecision::class)->latest()->latest('id');
    }
}
