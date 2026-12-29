<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\GeneratedAvatar;

test('placeholder avatars are stable, distinct and need no third party', function (): void {
    expect(GeneratedAvatar::dataUri('a'))
        ->toStartWith('data:image/svg+xml;base64,')
        ->toBe(GeneratedAvatar::dataUri('a'))
        ->not->toBe(GeneratedAvatar::dataUri('b'))
        ->and(User::factory()->make(['id' => 'x'])->avatar)->toStartWith('data:');
});
