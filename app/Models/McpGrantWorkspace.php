<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\McpAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $user_id
 * @property string $client_id
 * @property string $workspace_id
 * @property McpAccess $access
 * @property string|null $access_token_id
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'user_id',
    'client_id',
    'workspace_id',
    'access',
    'access_token_id',
])]
class McpGrantWorkspace extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return ['access' => McpAccess::class];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
