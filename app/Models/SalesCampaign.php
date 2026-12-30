<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasWorkspaceScope;
use App\Enums\SalesCampaignStatus;
use Database\Factories\SalesCampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

#[Fillable([
    'workspace_id',
    'name',
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_term',
    'utm_content',
    'starts_on',
    'ends_on',
    'status',
    'track_clicks',
])]
class SalesCampaign extends Model
{
    /** @use HasFactory<SalesCampaignFactory> */
    use HasFactory, HasUuids, HasWorkspaceScope;

    /** @var array<string, mixed> */
    protected $attributes = ['track_clicks' => true];

    #[Override]
    protected function casts(): array
    {
        return [
            'status' => SalesCampaignStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'track_clicks' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /** @return HasMany<TrackedLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(TrackedLink::class);
    }

    /**
     * @return HasMany<CrmLead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(CrmLead::class);
    }
}
