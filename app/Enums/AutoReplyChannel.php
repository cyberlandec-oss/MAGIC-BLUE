<?php

declare(strict_types=1);

namespace App\Enums;

enum AutoReplyChannel: string
{
    case Comment = 'comment';
    case Message = 'message';

    /**
     * The column that says since when an account answers by itself.
     */
    public function sinceColumn(): string
    {
        return $this === self::Comment ? 'auto_reply_comments_since' : 'auto_reply_messages_since';
    }
}
