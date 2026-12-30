<?php

declare(strict_types=1);

namespace App\Enums;

enum AutoReplyReason: string
{
    case Delicate = 'delicate';
    case HourlyLimit = 'hourly_limit';
    case AlreadyAnswered = 'already_answered';
    case SwitchedOff = 'switched_off';
    case WindowClosed = 'window_closed';
    case Reconnect = 'reconnect';
    case Permission = 'permission';
    case Network = 'network';
    case Unconfirmed = 'unconfirmed';
}
