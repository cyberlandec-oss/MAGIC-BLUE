<?php

declare(strict_types=1);

use App\Enums\Platform;
use App\Enums\WorkspaceRole;
use App\Jobs\PublishPostTarget;
use App\Mcp\Servers\ShoutrrrServer;
use App\Mcp\Tools\GetCampaignResultsTool;
use App\Mcp\Tools\SetPostCampaignTool;
use App\Models\ConnectedAccount;
use App\Models\ConnectedAccountSecret;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\SalesCampaign;
use App\Models\TrackedLink;
use App\Models\TrackedLinkDay;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Services\Links\TrackedLinks;
use App\Services\Posts\PostDuplicator;
use App\Services\Posts\PublishPrecheck;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config()->set('links.short_url', 'https://go.example.com');
    $this->workspace = Workspace::factory()->create();
    Context::add('workspace_id', $this->workspace->id);
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->membership = WorkspaceMembership::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'role' => WorkspaceRole::Admin,
    ]);
    $this->campaign = SalesCampaign::factory()->create([
        'workspace_id' => $this->workspace->id, 'name' => 'Oferta de Enero',
        'utm_source' => null, 'utm_medium' => null, 'utm_campaign' => null,
    ]);
    $this->account = ConnectedAccount::factory()->for($this->workspace)->create(['platform' => 'facebook']);
    $this->post = Post::factory()->for($this->workspace)->create(['author_id' => $this->user->id, 'sales_campaign_id' => $this->campaign->id]);
});

function campaignTarget(string $text, string $platform = 'facebook'): PostTarget
{
    return PostTarget::factory()->for(test()->post)->create([
        'connected_account_id' => $platform === 'facebook'
            ? test()->account->id
            : ConnectedAccount::factory()->for(test()->workspace)->create(['platform' => $platform])->id,
        'platform' => $platform, 'sections' => [$text],
    ]);
}

function visitLink(string $code, string $agent = 'Mozilla/5.0 (iPhone)'): TestResponse
{
    return test()->withHeader('User-Agent', $agent)->get("/l/{$code}");
}

test('links of a campaign become short links that lead to the marked page', function (): void {
    $target = campaignTarget('Mira https://shop.example/oferta?color=rojo#precio.');
    $links = app(TrackedLinks::class);

    $text = $links->publishable($target)[0];
    $link = TrackedLink::sole();

    expect($text)->toBe("Mira https://go.example.com/l/{$link->code}.")
        ->and($link->sales_campaign_id)->toBe($this->campaign->id)
        ->and($link->url)->toBe('https://shop.example/oferta?color=rojo&utm_source=facebook&utm_medium=social&utm_campaign=oferta-de-enero&utm_content=post-'.substr($this->post->id, -8).'#precio')
        // A retry publishes the same link.
        ->and($links->publishable($target)[0])->toBe($text)
        ->and($target->fresh()->sections[0])->toContain('shop.example');
});

test('it recognizes the links people write and leaves the rest alone', function (string $text, string $expected): void {
    $seen = [];
    app(TrackedLinks::class)->replace($text, function (string $url) use (&$seen): string {
        $seen[] = $url;

        return $url;
    });

    expect(implode(' ', $seen))->toBe($expected);
})->with([
    ['Ver https://a.example/x, gracias', 'https://a.example/x'],
    ['(https://a.example/x_(y))', 'https://a.example/x_(y)'],
    ['www.tienda.com y wa.me/593999', 'www.tienda.com wa.me/593999'],
    ['¡Entra ya: “https://a.example/ñ”!', 'https://a.example/ñ'],
    ['correo hola@www.tienda.com', ''],
    ['https://x.com/a/status/1 https://www.facebook.com/page', ''],
    ['https://go.example.com/l/abc', ''],
    ['sin enlaces. Fin', ''],
]);

test('what the author wrote in the link wins, and WhatsApp links are only counted', function (): void {
    $links = app(TrackedLinks::class);

    expect($links->tagged('https://a.example/?utm_source=folleto', $this->campaign, Platform::Facebook))
        ->toContain('utm_source=folleto')->not->toContain('utm_source=facebook')
        ->and($links->tagged('wa.me/593999?text=Hola', $this->campaign, Platform::Facebook))
        ->toBe('https://wa.me/593999?text=Hola');
});

test('without a public address the link itself is marked, except on Instagram', function (string $platform, bool $marked): void {
    config()->set('links.short_url', null);
    config()->set('app.url', 'http://localhost:8000');

    $text = app(TrackedLinks::class)->publishable(campaignTarget('https://shop.example/', $platform))[0];

    expect(str_contains($text, 'utm_campaign=oferta-de-enero'))->toBe($marked)
        ->and(TrackedLink::count())->toBe(0);
})->with([['facebook', true], ['linkedin', true], ['instagram', false]]);

test('it knows whether visitors can reach the short links', function (string $url, bool $expected): void {
    config()->set('links.short_url', null);
    config()->set('app.url', $url);

    expect(app(TrackedLinks::class)->canShorten())->toBe($expected);
})->with([
    ['https://app.example.com', true], ['http://localhost', false], ['http://127.0.0.1:8000', false],
    ['http://192.168.1.10', false], ['http://magic.test', false], ['http://[::1]:8000', false], ['http://8.8.8.8', true],
]);

test('posts without a campaign keep their links', function (): void {
    $this->post->update(['sales_campaign_id' => null]);

    expect(app(TrackedLinks::class)->publishable(campaignTarget('https://shop.example/'))[0])->toBe('https://shop.example/');
});

test('publishing sends the short link to the network', function (): void {
    ConnectedAccountSecret::factory()->for($this->account, 'account')->create();
    $target = campaignTarget('Compra en https://shop.example/');
    Http::fake(['*' => Http::response(['id' => 'page_1'])]);

    PublishPostTarget::dispatchSync($target);

    $short = 'https://go.example.com/l/'.TrackedLink::sole()->code;
    Http::assertSent(fn ($request): bool => str_contains(urldecode($request->body()), 'Compra en '.$short));
});

test('a click is counted once per visitor and sent to the page', function (): void {
    $link = TrackedLink::factory()->create(['workspace_id' => $this->workspace->id]);
    Context::forget('workspace_id');

    visitLink($link->code)->assertRedirect($link->url)->assertHeader('X-Robots-Tag', 'noindex')->assertCookieMissing(config('session.cookie'));
    visitLink($link->code);
    visitLink($link->code, 'Mozilla/5.0 (Windows)');
    visitLink($link->code, 'facebookexternalhit/1.1')->assertRedirect($link->url);
    visitLink('nope')->assertNotFound();

    expect($link->fresh()->clicks)->toBe(2)
        ->and(TrackedLinkDay::sole()->clicks)->toBe(2);
});

test('the day of a click follows the calendar of the workspace', function (): void {
    $this->workspace->update(['timezone' => 'America/Guayaquil']);
    $link = TrackedLink::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->travelTo('2027-01-02 03:00:00');

    visitLink($link->code);

    expect((string) TrackedLinkDay::sole()->day)->toStartWith('2027-01-01');
});

test('a published link keeps working after its campaign and post are gone', function (): void {
    app(TrackedLinks::class)->publishable(campaignTarget('https://shop.example/'));
    $link = TrackedLink::sole();

    $this->campaign->delete();
    $this->post->delete();

    visitLink($link->code)->assertRedirect($link->url);
    expect($link->fresh())->clicks->toBe(1)->sales_campaign_id->toBeNull();
});

test('the length check counts the link that will be published', function (): void {
    $text = str_repeat('a', 470).' https://shop.example/'.str_repeat('b', 60);
    $target = campaignTarget($text, 'threads');

    expect(app(PublishPrecheck::class)->blockingTargets($this->post->fresh()))->not->toBe([]);

    $target->update(['sections' => [str_repeat('a', 460).' https://shop.example/'.str_repeat('b', 60)]]);
    expect(app(PublishPrecheck::class)->blockingTargets($this->post->fresh()))->toBe([]);
    expect(TrackedLink::count())->toBe(0);
});

test('a member puts a post in a campaign without touching an open editor', function (): void {
    $this->membership->update(['role' => WorkspaceRole::Member]);
    $this->post->forceFill(['sales_campaign_id' => null, 'updated_at' => now()->subHour()])->save();
    $before = $this->post->fresh()->updated_at;

    $this->actingAs($this->user)->getJson(route('posts.campaigns'))->assertJsonPath('campaigns.0.name', 'Oferta de Enero')->assertJsonPath('can_create', false);
    $this->putJson(route('posts.campaign.update', $this->post), ['campaign_id' => $this->campaign->id])
        ->assertOk()->assertJsonPath('campaign.name', 'Oferta de Enero');

    expect($this->post->fresh())->sales_campaign_id->toBe($this->campaign->id)->updated_at->equalTo($before)->toBeTrue();

    $this->putJson(route('posts.campaign.update', $this->post), ['campaign_id' => null])->assertJsonPath('campaign', null);
});

test('campaigns of another workspace are out of reach', function (): void {
    $foreign = SalesCampaign::factory()->create();
    $this->actingAs($this->user);

    $this->putJson(route('posts.campaign.update', $this->post), ['campaign_id' => $foreign->id])->assertJsonValidationErrors('campaign_id');
    $this->get(route('sales.campaigns.show', $foreign->id))->assertNotFound();
});

test('the results add up clicks and measured interactions', function (): void {
    $this->post->forceFill(['status' => 'published', 'published_at' => now()])->save();
    campaignTarget('x')->forceFill(['metrics_status' => 'ok', 'likes' => 3, 'comments' => 2, 'reposts' => 1])->save();
    campaignTarget('x', 'linkedin')->forceFill(['metrics_status' => 'failed', 'likes' => 99])->save();
    foreach (['facebook' => 7, 'linkedin' => 4] as $platform => $clicks) {
        TrackedLink::factory()->create([
            'workspace_id' => $this->workspace->id, 'sales_campaign_id' => $this->campaign->id,
            'post_id' => $this->post->id, 'platform' => $platform, 'clicks' => $clicks,
        ]);
    }

    $this->actingAs($this->user)->get(route('sales.campaigns.show', $this->campaign->id))
        ->assertInertia(fn (Assert $page) => $page->component('sales/show')
            ->where('report.totals.clicks', 11)
            ->where('report.totals.interactions', 6)
            ->where('report.totals.coverage', ['measured' => 1, 'total' => 2])
            ->where('report.networks.0.platform', 'facebook')
            ->where('report.networks.1.interactions', null)
            ->where('report.links.0.clicks', 11)
            ->where('report.posts.0.clicks', 11));
    $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page
        ->where('campaigns.0.clicks', 11)->where('campaigns.0.posts_count', 1));
});

test('click counting can be turned off for a campaign', function (): void {
    $this->actingAs($this->user)->put(route('sales.campaigns.update', $this->campaign->id), [
        'name' => 'Oferta de Enero', 'status' => 'ready', 'track_clicks' => '0',
    ])->assertSessionHasNoErrors();

    expect(app(TrackedLinks::class)->publishable(campaignTarget('https://shop.example/'))[0])->toStartWith('https://shop.example/?utm_source=facebook');
});

test('a copy of the post stays in the campaign', function (): void {
    expect(app(PostDuplicator::class)->duplicate($this->post)->sales_campaign_id)->toBe($this->campaign->id);
});

test('an assistant can use campaigns', function (): void {
    bindTokenToWorkspace($this->user, $this->workspace);
    $this->post->update(['sales_campaign_id' => null]);

    ShoutrrrServer::actingAs($this->user)->tool(SetPostCampaignTool::class, ['post_id' => $this->post->id, 'campaign_id' => $this->campaign->id])->assertOk();
    ShoutrrrServer::actingAs($this->user)->tool(GetCampaignResultsTool::class, ['campaign_id' => $this->campaign->id])
        ->assertOk()->assertSee('Oferta de Enero')->assertSee('"posts": 1');
    ShoutrrrServer::actingAs($this->user)->tool(SetPostCampaignTool::class, ['post_id' => $this->post->id, 'campaign_id' => SalesCampaign::factory()->create()->id])->assertHasErrors();
});
