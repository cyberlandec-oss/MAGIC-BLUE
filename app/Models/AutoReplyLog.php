<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasWorkspaceScope;
use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyReason;
use App\Enums\AutoReplyStatus;
use App\Enums\Platform;
use Carbon\CarbonImmutable;
use Database\Factories\AutoReplyLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Each automatic reply, and each time one was left to a person on purpose.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $connected_account_id
 * @property string|null $auto_reply_rule_id
 * @property string|null $post_target_reply_id
 * @property string|null $conversation_id
 * @property Platform $platform
 * @property AutoReplyChannel $channel
 * @property string $claim_key
 * @property string|null $person_name
 * @property string $incoming_text
 * @property string|null $text
 * @property AutoReplyStatus $status
 * @property AutoReplyReason|null $reason
 * @property string|null $detail
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'workspace_id', 'connected_account_id', 'auto_reply_rule_id', 'post_target_reply_id', 'conversation_id', 'platform',
    'channel', 'claim_key', 'person_name', 'incoming_text', 'text', 'status', 'reason', 'detail', 'sent_at',
])]
class AutoReplyLog extends Model
{
    /** @use HasFactory<AutoReplyLogFactory> */
    use HasFactory, HasUuids, HasWorkspaceScope;

    #[Override]
    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
            'channel' => AutoReplyChannel::class,
            'status' => AutoReplyStatus::class,
            'reason' => AutoReplyReason::class,
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectedAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }

    /** @return BelongsTo<AutoReplyRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AutoReplyRule::class, 'auto_reply_rule_id');
    }

    /** @return BelongsTo<PostTargetReply, $this> */
    public function reply(): BelongsTo
    {
        return $this->belongsTo(PostTargetReply::class, 'post_target_reply_id');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
