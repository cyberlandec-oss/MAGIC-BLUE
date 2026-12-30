<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasWorkspaceScope;
use Carbon\CarbonImmutable;
use Database\Factories\AutoReplySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Where the automatic replies of a workspace lead, and whether they are on.
 *
 * @property string $id
 * @property string $workspace_id
 * @property CarbonImmutable|null $enabled_at
 * @property string|null $website_url
 * @property string|null $whatsapp_number
 * @property string|null $whatsapp_message
 * @property list<string>|null $delicate_words
 */
#[Fillable(['workspace_id', 'enabled_at', 'website_url', 'whatsapp_number', 'whatsapp_message', 'delicate_words'])]
class AutoReplySetting extends Model
{
    /** @use HasFactory<AutoReplySettingFactory> */
    use HasFactory, HasUuids, HasWorkspaceScope;

    #[Override]
    protected function casts(): array
    {
        return ['enabled_at' => 'immutable_datetime', 'delicate_words' => 'array'];
    }

    public static function forWorkspace(string $workspaceId): self
    {
        return self::withoutGlobalScopes()->firstOrNew(['workspace_id' => $workspaceId]);
    }

    /** @return list<string> */
    public function delicateWords(): array
    {
        return $this->delicate_words ?? array_values(config()->array('auto-replies.delicate_words'));
    }

    public function whatsappUrl(): ?string
    {
        if ($this->whatsapp_number === null) {
            return null;
        }

        return 'https://wa.me/'.$this->whatsapp_number
            .(filled($this->whatsapp_message) ? '?text='.rawurlencode((string) $this->whatsapp_message) : '');
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
