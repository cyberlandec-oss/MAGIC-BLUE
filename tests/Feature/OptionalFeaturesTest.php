<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Community\GithubStatsFetcher;
use Inertia\Testing\AssertableInertia;

test('unfinished features are unreachable while switched off', function (string $key, string $method, string $route): void {
    $user = User::factory()->create();

    config([$key => false]);
    $this->actingAs($user)->{$method}(route($route))->assertNotFound();
})->with([
    'ads planner' => ['instance.ads_planner_enabled', 'get', 'ads.index'],
    'assistant quota' => ['assistant.enabled', 'get', 'content-assistant.quota'],
    'assistant generation' => ['assistant.enabled', 'post', 'content-assistant.generations.reserve'],
]);

test('the interface learns which optional features are on', function (bool $enabled): void {
    config(['instance.ads_planner_enabled' => $enabled, 'assistant.enabled' => $enabled]);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('features.ads', $enabled)
            ->where('features.assistant', $enabled));
})->with([true, false]);

test('no upstream repository is advertised unless one is configured', function (): void {
    config(['instance.community.repo' => '']);

    expect(app(GithubStatsFetcher::class)->fetch())
        ->toBe(['stars' => null, 'latest_stable' => null, 'latest_overall' => null]);
});
