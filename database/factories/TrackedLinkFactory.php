<?php

namespace Database\Factories;

use App\Enums\Platform;
use App\Models\TrackedLink;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TrackedLink> */
class TrackedLinkFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'platform' => Platform::Facebook,
            'code' => Str::random(8),
            'dedupe_key' => hash('sha256', fake()->uuid()),
            'original_url' => 'https://example.com/',
            'url' => 'https://example.com/?utm_source=facebook',
            'clicks' => 0,
        ];
    }
}
