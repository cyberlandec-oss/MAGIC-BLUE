<?php

declare(strict_types=1);

use App\Dto\Engagement\FetchedReply;
use App\Dto\Engagement\ReplyFetchResult;
use App\Dto\Messaging\FetchedConversation;
use App\Dto\Messaging\FetchedMessage;
use App\Enums\AutoReplyReason;
use App\Enums\AutoReplyStatus;
use App\Enums\MessageDirection;
use App\Enums\Platform;
use App\Enums\ReplyStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\SendAutoReply;
use App\Models\AutoReplyLog;
use App\Models\AutoReplyRule;
use App\Models\AutoReplySetting;
use App\Models\ConnectedAccount;
use App\Models\ConnectedAccountSecret;
use App\Models\DirectMessage;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\PostTargetReply;
use App\Models\SalesCampaign;
use App\Models\TrackedLink;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Notifications\AutoReplyNeedsPersonNotification;
use App\Services\AutoReplies\WordMatcher;
use App\Services\Engagement\ReplyFetchCadence;
use App\Services\Engagement\ReplyPersister;
use App\Services\Messaging\MessageFetchCadence;
use App\Services\Messaging\MessagePersister;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Notification::fake();
    config()->set('links.short_url', 'https://go.example.com');
    $this->travelTo('2027-01-05 15:00:00');

    $this->workspace = Workspace::factory()->create();
    $this->setting = AutoReplySetting::factory()->for($this->workspace)->create();
    $this->account = autoReplyAccount('facebook');
    $this->postTarget = autoReplyTarget($this->account);
    $this->price = AutoReplyRule::factory()->for($this->workspace)->create();
    $this->general = AutoReplyRule::factory()->for($this->workspace)->create([
        'name' => 'General', 'keywords' => [], 'texts' => ['Gracias {name}, escríbenos: {whatsapp}'], 'position' => 9,
    ]);
    Http::fake(fn ($request) => Http::response(['id' => 'sent_'.fake()->unique()->numberBetween(), 'message_id' => 'dm_'.fake()->unique()->numberBetween()]));
});

function autoReplyAccount(string $platform): ConnectedAccount
{
    $account = ConnectedAccount::factory()->for(test()->workspace)->create([
        'platform' => $platform, 'handle' => 'mitienda', 'display_name' => 'Mi Tienda', 'remote_account_id' => 'page1',
        'capabilities' => ['dm_enabled' => true, 'linkedin_engagement' => true],
    ]);
    $account->forceFill(['auto_reply_comments_since' => now()->subDay(), 'auto_reply_messages_since' => now()->subDay()])->save();
    ConnectedAccountSecret::factory()->for($account, 'account')->create();

    return $account;
}

function autoReplyTarget(ConnectedAccount $account): PostTarget
{
    return PostTarget::factory()->for(Post::factory()->for(test()->workspace))->create([
        'connected_account_id' => $account->id, 'platform' => $account->platform, 'remote_id' => 'post1',
        'status' => 'published', 'posted_at' => now()->subHours(5),
    ]);
}

function receiveComments(FetchedReply ...$comments): void
{
    app(ReplyPersister::class)->persist(test()->postTarget, ReplyFetchResult::ok(array_values($comments)));
}

function comment(string $text, string $author = 'Juan Pérez', ?CarbonImmutable $at = null, string $parent = 'post1', ?string $id = null): FetchedReply
{
    return new FetchedReply($id ?? fake()->unique()->uuid(), null, $parent, $author, $author, null, $text, $at ?? CarbonImmutable::now()->subMinute());
}

/** @param array<string, MessageDirection> $messages */
function receiveMessages(array $messages, ?CarbonImmutable $at = null): void
{
    $at ??= CarbonImmutable::now()->subMinute();
    app(MessagePersister::class)->persist(test()->account, [new FetchedConversation(
        't_1', null, 'Rosa Mora', null, 'person1', $at->addDay(),
        array_map(fn (string $text, MessageDirection $direction): FetchedMessage => new FetchedMessage(
            fake()->unique()->uuid(), $direction, 'person1', $text, [], $at,
        ), array_keys($messages), $messages),
    )]);
}

function sentTexts(): array
{
    return AutoReplyLog::query()->where('status', AutoReplyStatus::Sent)->orderBy('id')->pluck('text')->all();
}

test('a comment gets the reply of its word, with a link that counts clicks', function (): void {
    receiveComments(comment('Buenas, ¿qué PRECIOS tienen?', id: 'c1'));

    $code = TrackedLink::sole()->code;
    $text = "Hola Juan, mira los precios en https://go.example.com/l/{$code}";
    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/c1/comments') && $request['message'] === $text);

    expect(TrackedLink::sole())->auto_reply->toBe('website')
        ->url->toContain('utm_source=facebook')->toContain('utm_campaign=auto-replies')
        ->and(AutoReplyLog::sole())->status->toBe(AutoReplyStatus::Sent)->person_name->toBe('Juan Pérez')
        ->and(PostTargetReply::query()->where('remote_reply_id', 'c1')->sole())->status->toBe(ReplyStatus::Responded)->read_at->toBeNull()
        ->and(PostTargetReply::query()->where('is_ours', true)->sole())->is_automatic->toBeTrue()->text->toBe($text);
});

test('anything else gets the general reply and nothing goes out without one', function (): void {
    receiveComments(comment('Qué lindo todo'));
    expect(sentTexts()[0])->toStartWith('Gracias Juan, escríbenos: https://go.example.com/l/')
        ->and(TrackedLink::sole()->url)->toBe('https://wa.me/593999123456?text=Hola%2C%20quiero%20informaci%C3%B3n');

    $this->general->delete();
    receiveComments(comment('Me encanta', 'Ana'));
    expect(AutoReplyLog::count())->toBe(1);
});

test('each person is answered once per post', function (): void {
    receiveComments(comment('precio?'), comment('hola'), comment('precio?', 'Ana Ruiz'));
    receiveComments(comment('y el precio?'));

    expect(sentTexts())->toHaveCount(2);

    $this->postTarget = autoReplyTarget($this->account);
    receiveComments(comment('precio?'));
    expect(sentTexts())->toHaveCount(3);
});

test('some comments are never answered', function (Closure $comment, ?string $setup = null): void {
    match ($setup) {
        'off' => $this->setting->update(['enabled_at' => null]),
        'account off' => $this->account->forceFill(['auto_reply_comments_since' => null])->save(),
        'just on' => $this->setting->update(['enabled_at' => now()]),
        default => null,
    };

    receiveComments($comment());

    expect(AutoReplyLog::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'the switch is off' => [fn (): FetchedReply => comment('precio'), 'off'],
    'the account is off' => [fn (): FetchedReply => comment('precio'), 'account off'],
    'it arrived before switching on' => [fn (): FetchedReply => comment('precio'), 'just on'],
    'it is older than the switch of the account' => [fn (): FetchedReply => comment('precio', at: CarbonImmutable::now()->subDays(3))],
    'the page wrote it' => [fn (): FetchedReply => comment('precio', 'Mi Tienda')],
    'only emojis' => [fn (): FetchedReply => comment('😍🔥')],
    'only mentions' => [fn (): FetchedReply => comment('@pedro @maria')],
]);

test('people talking to each other are left alone', function (): void {
    receiveComments(comment('Qué lindo', id: 'c1'));
    receiveComments(comment('sí, y a buen precio', 'Ana', parent: 'c1'));

    expect(sentTexts())->toHaveCount(1);
});

test('a complaint waits for a person and the team is told', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    WorkspaceMembership::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $admin->id, 'role' => WorkspaceRole::Admin]);
    WorkspaceMembership::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'role' => WorkspaceRole::Member]);

    receiveComments(comment('precio?', 'Luis'), comment('Son unos ESTAFADORES', 'Luis'), comment('Quiero mi reembolso del precio'));

    Http::assertNothingSent();
    expect(AutoReplyLog::query()->pluck('status', 'reason')->all())->toBe(['delicate' => AutoReplyStatus::Held])
        ->and(AutoReplyLog::count())->toBe(2);
    Notification::assertSentToTimes($admin, AutoReplyNeedsPersonNotification::class, 2);
    Notification::assertNotSentTo($member, AutoReplyNeedsPersonNotification::class);
    expect((new AutoReplyNeedsPersonNotification(AutoReplyLog::query()->oldest('id')->firstOrFail()))->toArray($admin))
        ->title->toBe('A comment on Facebook needs a person')->href->toBe('/engagement');
});

test('it does not answer when the team was faster or it was switched off meanwhile', function (string $case, AutoReplyReason $reason): void {
    Queue::fake();
    receiveComments(comment('precio?', id: 'c1'));
    $log = AutoReplyLog::sole();
    match ($case) {
        'team' => PostTargetReply::factory()->for($this->postTarget, 'target')->create(['workspace_id' => $this->workspace->id, 'conversation_remote_id' => 'c1', 'is_ours' => true]),
        'archived' => PostTargetReply::query()->where('remote_reply_id', 'c1')->update(['status' => ReplyStatus::Archived]),
        'off' => $this->setting->update(['enabled_at' => null]),
    };

    app()->call([new SendAutoReply($log->id, Platform::Facebook), 'handle']);

    Http::assertNothingSent();
    expect($log->fresh())->status->toBe(AutoReplyStatus::Skipped)->reason->toBe($reason);
})->with([
    ['team', AutoReplyReason::AlreadyAnswered], ['archived', AutoReplyReason::AlreadyAnswered], ['off', AutoReplyReason::SwitchedOff],
]);

test('an interrupted reply is not sent twice', function (): void {
    Queue::fake();
    receiveComments(comment('precio?'));
    $log = AutoReplyLog::sole();
    $log->update(['status' => AutoReplyStatus::Sending]);

    app()->call([new SendAutoReply($log->id, Platform::Facebook), 'handle']);

    Http::assertNothingSent();
    expect($log->fresh())->status->toBe(AutoReplyStatus::Failed)->reason->toBe(AutoReplyReason::Unconfirmed);
});

test('a refusal of the network is recorded', function (): void {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['error' => ['message' => 'No permission']], 403)]);

    receiveComments(comment('precio?'));

    expect(AutoReplyLog::sole())->status->toBe(AutoReplyStatus::Failed)->reason->toBe(AutoReplyReason::Permission)->detail->toBe('No permission')
        ->and(PostTargetReply::query()->where('is_ours', true)->count())->toBe(0);
});

test('an account stops at its hourly limit', function (): void {
    config()->set('auto-replies.max_per_hour', 2);

    receiveComments(comment('precio', 'A'), comment('precio', 'B'), comment('precio', 'C'));

    expect(sentTexts())->toHaveCount(2)
        ->and(AutoReplyLog::query()->where('reason', AutoReplyReason::HourlyLimit)->count())->toBe(1);
});

test('the versions of a reply take turns', function (): void {
    $this->price->update(['texts' => ['Uno', 'Dos']]);

    receiveComments(comment('precio', 'A'), comment('precio', 'B'), comment('precio', 'C'));

    expect(sentTexts())->toBe(['Uno', 'Dos', 'Uno']);
});

test('on Instagram comments carry readable text instead of links', function (): void {
    $this->account = autoReplyAccount('instagram');
    $this->postTarget = autoReplyTarget($this->account);
    $this->price->update(['texts' => ['Hola {name}: {website} o WhatsApp {whatsapp}']]);

    receiveComments(comment('precio', 'juanp'));

    expect(sentTexts())->toBe(['Hola @juanp: shop.example o WhatsApp +593999123456'])
        ->and(TrackedLink::count())->toBe(0);
});

test('a reply without a name still reads well', function (): void {
    receiveComments(comment('precio', ''));

    expect(sentTexts()[0])->toStartWith('Hola, mira los precios en ');
});

test('clicks from the replies to a post count for its campaign', function (): void {
    $campaign = SalesCampaign::factory()->for($this->workspace)->create(['utm_campaign' => 'verano']);
    $this->postTarget->post->forceFill(['sales_campaign_id' => $campaign->id])->save();

    receiveComments(comment('precio'));

    expect(TrackedLink::sole())->sales_campaign_id->toBe($campaign->id)->url->toContain('utm_campaign=verano');
});

test('a private message is answered once, reading everything they wrote', function (): void {
    receiveMessages(['Hola' => MessageDirection::Inbound, 'me das el precio' => MessageDirection::Inbound]);
    receiveMessages(['gracias' => MessageDirection::Inbound]);

    expect(sentTexts())->toHaveCount(1)->and(sentTexts()[0])->toStartWith('Hola Rosa, mira los precios')
        ->and(DirectMessage::query()->where('is_ours', true)->sole())->is_automatic->toBeTrue();

    $this->travel(25)->hours();
    receiveMessages(['otra vez, precio?' => MessageDirection::Inbound]);
    expect(sentTexts())->toHaveCount(2);
});

test('a conversation the team is attending gets no automatic reply', function (): void {
    receiveMessages(['Hola Rosa, te atiende Marta' => MessageDirection::Outbound, 'precio?' => MessageDirection::Inbound]);

    expect(AutoReplyLog::count())->toBe(0);
});

test('a private message out of the 24 hours is left alone', function (): void {
    $this->account->forceFill(['auto_reply_messages_since' => now()->subWeek()])->save();
    $this->setting->update(['enabled_at' => now()->subWeek()]);
    receiveMessages(['precio?' => MessageDirection::Inbound], CarbonImmutable::now()->subHours(30));

    expect(AutoReplyLog::count())->toBe(0);
});

test('a rule can be only for messages', function (): void {
    $this->price->update(['channel' => 'message']);
    receiveComments(comment('precio'));

    expect(sentTexts()[0])->toStartWith('Gracias Juan');
});

test('words are found whatever their accents and plural, but not inside others', function (string $text, bool $found): void {
    expect(WordMatcher::find($text, ['envío', 'cuánto cuesta']) !== null)->toBe($found);
})->with([['ENVIOS a Quito?', true], ['Cuanto  cuesta??', true], ['hacen envío', true], ['enviolento', false], ['cuanto es', false], ['', false]]);

test('accounts that answer by themselves are checked more often', function (): void {
    $this->postTarget->forceFill(['reply_fetched_at' => now()->subMinutes(6), 'reply_fetch_empty_streak' => 5])->save();
    $isDue = fn (): bool => app(ReplyFetchCadence::class)->isDue($this->postTarget->fresh(), CarbonImmutable::now());

    expect($isDue())->toBeTrue();
    receiveMessages(['Hola' => MessageDirection::Inbound]);
    $this->travel(6)->minutes();
    expect(app(MessageFetchCadence::class)->isDue($this->account->fresh(), CarbonImmutable::now()))->toBeTrue();

    $this->setting->update(['enabled_at' => null]);
    expect($isDue())->toBeFalse()
        ->and(app(MessageFetchCadence::class)->isDue($this->account->fresh(), CarbonImmutable::now()))->toBeFalse();
});
