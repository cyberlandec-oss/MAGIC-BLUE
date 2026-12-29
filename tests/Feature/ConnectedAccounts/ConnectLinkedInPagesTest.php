<?php

use App\Models\ConnectedAccount;
use App\Support\InstanceSettings;
use Illuminate\Support\Facades\Http;

// Reuses ownerActingIn() + fakeOAuthUser() from tests/Pest.php (shared across
// the connected-accounts Feature suite).

beforeEach(function () {
    // The generic OAuth connect/callback routes abort 404 unless the platform
    // is configured (Platform::isConfigured()). CI copies .env from
    // .env.example, which ships LinkedIn creds commented out, so set them here
    // to keep these callback tests independent of the host environment.
    config()->set('services.linkedin-openid.client_id', 'cid');
    config()->set('services.linkedin-openid.client_secret', 'secret');
});

test('linkedin callback renders the page picker when organizations are administered', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);

    fakeOAuthUser('linkedin-openid', [
        'id' => 'PERSON1',
        'name' => 'Jane Member',
        'nickname' => 'jane',
        'approvedScopes' => ['r_member_social_feed', 'w_organization_social', 'rw_organization_admin'],
    ]);

    Http::fake([
        'https://api.linkedin.com/rest/organizationAcls*' => Http::response([
            'elements' => [['organizationTarget' => 'urn:li:organization:2414183']],
        ]),
        'https://api.linkedin.com/rest/organizations*' => Http::response([
            'results' => ['2414183' => ['id' => 2414183, 'localizedName' => 'Acme Inc', 'vanityName' => 'acme']],
            'statuses' => ['2414183' => 200],
        ]),
    ]);

    test()->followingRedirects()->get('/accounts/callback/linkedin?code=abc&state=xyz')
        ->assertInertia(fn ($page) => $page
            ->component('accounts/connect-linkedin')
            ->where('person.remoteAccountId', 'PERSON1')
            ->has('organizations', 1)
            ->where('organizations.0.name', 'Acme Inc')
            ->where('organizationDiscoveryStatus', 'succeeded'));

    expect(ConnectedAccount::count())->toBe(0); // nothing persisted until the user picks
});

test('linkedin scopes granted as one comma-separated string are recognised', function () {
    ownerActingIn();
    fakeOAuthUser('linkedin-openid', [
        'id' => 'PERSON1',
        'name' => 'Jane',
        'nickname' => 'jane',
        'approvedScopes' => ['openid,profile,w_member_social,r_member_social_feed'],
    ]);

    test()->get('/accounts/callback/linkedin?code=abc&state=xyz')->assertRedirect(route('accounts.index'));

    expect(ConnectedAccount::sole()->capabilities['linkedin_engagement'])->toBeTrue();
});

test('the linkedin page picker survives being requested again', function () {
    ownerActingIn();

    $this->withSession(['accounts.linkedin.connect' => [
        'person' => ['remoteAccountId' => 'p1', 'handle' => 'Ada', 'displayName' => 'Ada', 'avatarUrl' => null],
        'organizations' => [],
        'organizationDiscoveryStatus' => 'succeeded',
    ]]);

    // The sidebar's deferred props re-request whatever page is open.
    foreach (range(1, 2) as $ignored) {
        $this->get(route('accounts.linkedin.pages'))
            ->assertInertia(fn ($page) => $page->component('accounts/connect-linkedin'));
    }
});

test('the linkedin page picker without a pending connection returns to accounts', function () {
    ownerActingIn();

    $this->get(route('accounts.linkedin.pages'))->assertRedirect(route('accounts.index'));
});

test('linkedin callback keeps the personal profile available when discovery succeeds with no pages', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);
    fakeOAuthUser('linkedin-openid', [
        'id' => 'PERSON1',
        'name' => 'Jane Member',
        'nickname' => 'jane',
        'approvedScopes' => ['w_member_social', 'rw_organization_admin'],
    ]);
    Http::fake(['https://api.linkedin.com/rest/organizationAcls*' => Http::response(['elements' => []])]);

    test()->followingRedirects()->get('/accounts/callback/linkedin?code=abc&state=xyz')
        ->assertInertia(fn ($page) => $page
            ->component('accounts/connect-linkedin', false)
            ->where('person.remoteAccountId', 'PERSON1')
            ->where('organizationDiscoveryStatus', 'succeeded')
            ->where('organizationDiscoveryMessage', null)
            ->has('organizations', 0));

    expect(ConnectedAccount::count())->toBe(0);
});

test('linkedin callback keeps the personal profile available and reports failed page discovery safely', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);
    fakeOAuthUser('linkedin-openid', [
        'id' => 'PERSON1',
        'name' => 'Jane Member',
        'nickname' => 'jane',
        'approvedScopes' => ['w_member_social', 'rw_organization_admin'],
    ]);
    Http::fake(['https://api.linkedin.com/rest/organizationAcls*' => Http::response(['message' => 'sensitive provider detail'], 403)]);

    test()->followingRedirects()->get('/accounts/callback/linkedin?code=abc&state=xyz')
        ->assertInertia(fn ($page) => $page
            ->component('accounts/connect-linkedin', false)
            ->where('person.remoteAccountId', 'PERSON1')
            ->where('organizationDiscoveryStatus', 'permission_denied')
            ->where(
                'organizationDiscoveryMessage',
                'LinkedIn denied access to organization Pages. You can still connect your personal profile; approved Community Management permissions are needed to discover Pages.',
            )
            ->has('organizations', 0));

    expect(ConnectedAccount::count())->toBe(0);
});

test('linkedin callback stays single-step when the toggle is off', function () {
    ownerActingIn();

    fakeOAuthUser('linkedin-openid', ['id' => 'PERSON1', 'name' => 'Jane', 'nickname' => 'jane', 'approvedScopes' => []]);

    test()->get('/accounts/callback/linkedin?code=abc&state=xyz')->assertRedirect(route('accounts.index'));

    expect(ConnectedAccount::where('platform', 'linkedin')->count())->toBe(1);
});

test('store persists the personal profile and selected pages', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);

    session(['accounts.linkedin.connect' => [
        'person' => ['remoteAccountId' => 'PERSON1', 'handle' => 'jane', 'displayName' => 'Jane', 'avatarUrl' => null],
        'organizations' => ['2414183' => ['id' => '2414183', 'urn' => 'urn:li:organization:2414183', 'name' => 'Acme Inc', 'vanityName' => 'acme']],
        'accessToken' => 'tok',
        'refreshToken' => 'ref',
        'tokenExpiresAt' => null,
        'approvedScopes' => ['r_member_social_feed', 'r_organization_social'],
    ]]);

    test()->post(route('accounts.linkedin.store'), [
        'selected' => [['type' => 'person'], ['type' => 'organization', 'id' => '2414183']],
    ])->assertRedirect(route('accounts.index'));

    $person = ConnectedAccount::where('remote_account_id', 'PERSON1')->firstOrFail();
    $page = ConnectedAccount::where('remote_account_id', '2414183')->firstOrFail();

    expect($person->isLinkedInOrganization())->toBeFalse()
        ->and($page->isLinkedInOrganization())->toBeTrue()
        ->and($page->display_name)->toBe('Acme Inc')
        ->and($person->capabilities['linkedin_engagement'])->toBeTrue()
        ->and($page->capabilities['linkedin_engagement'])->toBeTrue();
});

test('store gates page engagement capability off when the org scope was not granted', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);

    session(['accounts.linkedin.connect' => [
        'person' => ['remoteAccountId' => 'PERSON1', 'handle' => 'jane', 'displayName' => 'Jane', 'avatarUrl' => null],
        'organizations' => ['2414183' => ['id' => '2414183', 'urn' => 'urn:li:organization:2414183', 'name' => 'Acme Inc', 'vanityName' => 'acme']],
        'accessToken' => 'tok',
        'refreshToken' => 'ref',
        'tokenExpiresAt' => null,
        'approvedScopes' => ['r_member_social_feed'],
    ]]);

    test()->post(route('accounts.linkedin.store'), [
        'selected' => [['type' => 'person'], ['type' => 'organization', 'id' => '2414183']],
    ])->assertRedirect(route('accounts.index'));

    $person = ConnectedAccount::where('remote_account_id', 'PERSON1')->firstOrFail();
    $page = ConnectedAccount::where('remote_account_id', '2414183')->firstOrFail();

    expect($person->capabilities['linkedin_engagement'])->toBeTrue()
        ->and($page->capabilities['linkedin_engagement'])->toBeFalse();
});

test('store rejects an organization selection missing an id and persists nothing', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);

    session(['accounts.linkedin.connect' => [
        'person' => ['remoteAccountId' => 'PERSON1', 'handle' => 'jane', 'displayName' => 'Jane', 'avatarUrl' => null],
        'organizations' => ['2414183' => ['id' => '2414183', 'urn' => 'urn:li:organization:2414183', 'name' => 'Acme Inc', 'vanityName' => 'acme']],
        'accessToken' => 'tok',
        'refreshToken' => 'ref',
        'tokenExpiresAt' => null,
        'approvedScopes' => ['r_member_social_feed', 'r_organization_social'],
    ]]);

    test()->post(route('accounts.linkedin.store'), [
        'selected' => [['type' => 'organization']],
    ])->assertSessionHasErrors('selected.0.id');

    expect(ConnectedAccount::where('platform', 'linkedin')->count())->toBe(0);
});

test('store rejects an organization selection with an id outside the stashed whitelist and persists nothing', function () {
    ownerActingIn();
    app(InstanceSettings::class)->update(['linkedin_community_management_enabled' => true]);

    session(['accounts.linkedin.connect' => [
        'person' => ['remoteAccountId' => 'PERSON1', 'handle' => 'jane', 'displayName' => 'Jane', 'avatarUrl' => null],
        'organizations' => ['2414183' => ['id' => '2414183', 'urn' => 'urn:li:organization:2414183', 'name' => 'Acme Inc', 'vanityName' => 'acme']],
        'accessToken' => 'tok',
        'refreshToken' => 'ref',
        'tokenExpiresAt' => null,
        'approvedScopes' => ['r_member_social_feed', 'r_organization_social'],
    ]]);

    test()->post(route('accounts.linkedin.store'), [
        'selected' => [['type' => 'organization', 'id' => '9999999']],
    ])->assertSessionHasErrors('selected.0.id');

    expect(ConnectedAccount::where('platform', 'linkedin')->count())->toBe(0);
});
