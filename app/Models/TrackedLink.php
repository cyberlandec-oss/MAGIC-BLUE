<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasWorkspaceScope;
use App\Enums\Platform;
use Database\Factories\TrackedLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A short link that counts its clicks. It keeps totals only: nothing about who
 * clicked is stored.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $sales_campaign_id
 * @property string|null $post_id
 * @property Platform $platform
 * @property string $code
 * @property string $original_url
 * @property string $url
 * @property int $clicks
 * @property string|null $auto_reply 'website' or 'whatsapp' when it went out in an automatic reply
 */
#[Fillable(['workspace_id', 'sales_campaign_id', 'post_id', 'platform', 'code', 'dedupe_key', 'original_url', 'url', 'clicks', 'auto_reply'])]
class TrackedLink extends Model
{
    /** @use HasFactory<TrackedLinkFactory> */
    use HasFactory, HasUuids, HasWorkspaceScope;

    #[Override]
    protected function casts(): array
    {
        return ['platform' => Platform::class, 'clicks' => 'integer'];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<TrackedLinkDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(TrackedLinkDay::class);
    }
}
