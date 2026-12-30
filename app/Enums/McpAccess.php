<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a connected AI assistant may do. Each level includes the ones before it.
 */
enum McpAccess: string
{
    case Read = 'read';
    case Draft = 'draft';
    case Full = 'full';

    public function allows(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    public function label(): string
    {
        return match ($this) {
            self::Read => __('View only'),
            self::Draft => __('View and prepare drafts'),
            self::Full => __('Full access'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Read => __('Sees posts, analytics, comments, messages, campaigns and leads. Changes nothing.'),
            self::Draft => __('Also writes drafts, campaigns and leads. You publish and schedule yourself.'),
            self::Full => __('Also publishes, schedules, shares and deletes in your name.'),
        };
    }

    private function rank(): int
    {
        return match ($this) {
            self::Read => 1,
            self::Draft => 2,
            self::Full => 3,
        };
    }
}
