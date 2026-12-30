<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasWorkspaceScope;
use App\Enums\AutoReplyChannel;
use Database\Factories\AutoReplyRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * What to answer when a comment or message has one of its words. Without words
 * it is the general reply, used when no other rule fits.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property AutoReplyChannel|null $channel
 * @property list<string> $keywords
 * @property list<string> $texts
 * @property bool $enabled
 * @property int $position
 */
#[Fillable(['workspace_id', 'name', 'channel', 'keywords', 'texts', 'enabled', 'position'])]
class AutoReplyRule extends Model
{
    /** @use HasFactory<AutoReplyRuleFactory> */
    use HasFactory, HasUuids, HasWorkspaceScope;

    #[Override]
    protected function casts(): array
    {
        return [
            'channel' => AutoReplyChannel::class,
            'keywords' => 'array',
            'texts' => 'array',
            'enabled' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
