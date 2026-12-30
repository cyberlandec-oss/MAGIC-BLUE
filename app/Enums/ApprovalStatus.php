<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a post stands with the client who must approve it. `Outdated` is never
 * stored: it means the content changed after it was sent.
 */
enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
    case Outdated = 'outdated';
}
