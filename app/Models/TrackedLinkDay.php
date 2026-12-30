<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Clicks of one link on one day of its workspace's calendar.
 *
 * @property string $tracked_link_id
 * @property string $day
 * @property int $clicks
 */
#[Fillable(['tracked_link_id', 'day', 'clicks'])]
class TrackedLinkDay extends Model
{
    public $timestamps = false;

    #[Override]
    protected function casts(): array
    {
        return ['clicks' => 'integer'];
    }
}
