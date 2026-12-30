<?php

declare(strict_types=1);

namespace App\Enums;

enum AutoReplyStatus: string
{
    /** Waiting for its turn. */
    case Queued = 'queued';
    /** Handed to the network; never sent twice from here on. */
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Left to a person on purpose. */
    case Held = 'held';
    /** No longer needed when its turn came. */
    case Skipped = 'skipped';
}
