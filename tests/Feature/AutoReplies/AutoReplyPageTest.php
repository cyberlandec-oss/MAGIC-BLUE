<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\AutoReplyLog;
use App\Models\AutoReplyRule;
use App\Models\AutoReplySetting;
use App\Models\ConnectedAccount;
use App\Models\TrackedLink;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->membership = WorkspaceMembership::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'role' => WorkspaceRole::Admin,
    ]);
    $this->actingAs($this->user);
});

test('the page shows accounts, results and what was answered', function (): void {
    $facebook = ConnectedAccount::factory()->for($this->workspace)->create(['platform' => 'facebook', 'capabilities' => ['dm_enabled' => true]]);
    ConnectedAccount::factory()->for($this->workspace)->create(['platform' => 'linkedin', 'capabilities' => []]);
    AutoReplyLog::factory()->for($this->workspace)->create(['connected_account_id' => $facebook->id]);
    AutoReplyLog::factory()->create();
    $link = TrackedLink::factory()->create(['workspace_id' => $this->workspace->id, 'auto_reply' => 'whatsapp']);
    $link->days()->create(['day' => now()->toDateString(), 'clicks' => 4]);

    $this->get(route('auto-replies.index'))->assertInertia(fn (Assert $page) => $page->component('auto-replies/index')
        ->where('setting.enabled', false)
        ->where('accounts.0.can_comments', true)->where('accounts.0.can_messages', true)
        ->where('accounts.1.can_comments', false)->where('accounts.1.can_messages', false)
        ->where('summary.sent', 1)->where('summary.whatsapp', 4)->where('summary.website', null)
        ->has('log', 1));
});

test('contact details are cleaned up and checked', function (): void {
    $this->put(route('auto-replies.update'), [
        'website_url' => 'mitienda.com', 'whatsapp_number' => '+593 99-123-4567', 'delicate_words' => "queja, robo\nqueja",
    ])->assertSessionHasNoErrors();

    expect(AutoReplySetting::sole())->website_url->toBe('https://mitienda.com')->whatsapp_number->toBe('593991234567')->delicate_words->toBe(['queja', 'robo']);

    AutoReplyRule::factory()->for($this->workspace)->create();
    $this->put(route('auto-replies.update'), ['website_url' => '', 'whatsapp_number' => '0991234567'])->assertSessionHasErrors(['website_url', 'whatsapp_number']);
});

test('rules are created, ordered, changed and deleted', function (): void {
    $this->post(route('auto-replies.rules.store'), ['name' => 'Precio', 'keywords' => 'precio, costo', 'texts' => ['Hola {name}', '']])->assertSessionHasNoErrors();
    $this->post(route('auto-replies.rules.store'), ['name' => 'General', 'channel' => 'comment', 'keywords' => '', 'texts' => ['Gracias']])->assertSessionHasNoErrors();
    [$price, $general] = AutoReplyRule::query()->orderBy('position')->get()->all();
    expect($price)->keywords->toBe(['precio', 'costo'])->texts->toBe(['Hola {name}'])->and($general->keywords)->toBe([]);

    $this->put(route('auto-replies.rules.up', $general));
    expect(AutoReplyRule::query()->orderBy('position')->pluck('name')->all())->toBe(['General', 'Precio']);

    $this->put(route('auto-replies.rules.update', $price), ['name' => 'Costos', 'texts' => ['Hola'], 'enabled' => '0'])->assertSessionHasNoErrors();
    expect($price->fresh())->name->toBe('Costos')->enabled->toBeFalse();
    $this->delete(route('auto-replies.rules.destroy', $price));
    expect(AutoReplyRule::count())->toBe(1);
});

test('a reply cannot use what does not exist', function (string $text): void {
    $this->post(route('auto-replies.rules.store'), ['name' => 'X', 'texts' => [$text]])->assertSessionHasErrors('texts');
})->with(['{website}', '{whatsapp}', 'Hola {nombre}']);

test('the examples are created once and follow the contact details', function (): void {
    AutoReplySetting::factory()->for($this->workspace)->create(['website_url' => null]);

    $this->post(route('auto-replies.starter'));
    $this->post(route('auto-replies.starter'));

    expect(AutoReplyRule::count())->toBe(4)
        ->and(AutoReplyRule::query()->orderBy('position')->first()->texts[0])->toContain('{whatsapp}')->not->toContain('{website}')
        ->and(AutoReplyRule::query()->orderByDesc('position')->first()->keywords)->toBe([]);
});

test('switching on an account or everything starts from now', function (): void {
    $account = ConnectedAccount::factory()->for($this->workspace)->create(['platform' => 'instagram', 'capabilities' => []]);

    $this->put(route('auto-replies.account', $account), ['channel' => 'comment', 'enabled' => true])->assertRedirect();
    $this->put(route('auto-replies.power'), ['enabled' => true])->assertRedirect();
    $this->put(route('auto-replies.account', $account), ['channel' => 'message', 'enabled' => true])->assertUnprocessable();

    expect($account->fresh()->auto_reply_comments_since)->not->toBeNull()
        ->and(AutoReplySetting::sole()->enabled_at)->not->toBeNull();
    $this->put(route('auto-replies.power'), ['enabled' => false]);
    expect(AutoReplySetting::sole()->enabled_at)->toBeNull();
});

test('trying a text sends and stores nothing', function (): void {
    AutoReplySetting::factory()->for($this->workspace)->create();
    AutoReplyRule::factory()->for($this->workspace)->create();
    $try = fn (string $text) => $this->postJson(route('auto-replies.preview'), ['text' => $text, 'platform' => 'facebook', 'channel' => 'comment'])->assertOk();

    $try('qué precio')->assertJson(['outcome' => 'reply', 'rule' => 'Precio']);
    $try('es una estafa')->assertJson(['outcome' => 'delicate', 'word' => 'estafa']);
    $try('hola')->assertJson(['outcome' => 'none']);
    expect(AutoReplyLog::count() + TrackedLink::count())->toBe(0);
});

test('members look but do not change, and other workspaces are out of reach', function (): void {
    $foreign = AutoReplyRule::factory()->create();
    $this->put(route('auto-replies.rules.update', $foreign), ['name' => 'X', 'texts' => ['Y']])->assertNotFound();
    $this->put(route('auto-replies.account', ConnectedAccount::factory()->create(['platform' => 'facebook'])), ['channel' => 'comment', 'enabled' => true])->assertNotFound();

    $this->membership->update(['role' => WorkspaceRole::Member]);
    $this->get(route('auto-replies.index'))->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->put(route('auto-replies.power'), ['enabled' => true])->assertForbidden();
    $this->put(route('auto-replies.update'), [])->assertForbidden();
    $this->post(route('auto-replies.rules.store'), ['name' => 'X', 'texts' => ['Y']])->assertForbidden();
});
