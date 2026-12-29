<?php

declare(strict_types=1);

namespace App\Enums;

enum PostStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case Partial = 'partial';
    case Failed = 'failed';
    case Missed = 'missed';
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Scheduled => __('Scheduled'),
            self::Publishing => __('Publishing'),
            self::Published => __('Published'),
            self::Partial => __('Partially published'),
            self::Failed => __('Failed'),
            self::Missed => __('Missed'),
            self::Deleted => __('Deleted'),
        };
    }

    /**
     * Only drafts (and scheduled posts, in M3) may be edited in the composer.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Scheduled;
    }
}
