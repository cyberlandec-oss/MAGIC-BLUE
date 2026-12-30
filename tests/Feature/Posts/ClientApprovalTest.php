<?php

declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Jobs\PublishPostTarget;
use App\Mcp\Servers\ShoutrrrServer;
use App\Mcp\Tools\PublishPostTool;
use App\Mcp\Tools\RequestClientApprovalTool;
use App\Models\ConnectedAccount;
use App\Models\Post;
use App\Models\PostApproval;
use App\Models\PostApprovalDecision;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Notifications\ApprovalMissingNotification;
use App\Notifications\ClientDecisionNotification;
use App\Services\Posts\PostApprovalService;
use App\Services\Publishing\PublishDispatcher;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Queue::fake();
    Notification::fake();
    $this->workspace = Workspace::factory()->create(['name' => 'Agency']);
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->membership = WorkspaceMembership::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'role' => WorkspaceRole::Admin,
    ]);
    $account = ConnectedAccount::factory()->for($this->workspace)->create(['platform' => 'facebook', 'handle' => '@shop']);
    $this->post = Post::factory()->for($this->workspace)->create(['author_id' => $this->user->id, 'base_text' => 'Hello']);
    $this->target = PostTarget::factory()->for($this->post)->create([
        'connected_account_id' => $account->id, 'platform' => 'facebook', 'sections' => ['Hello'],
    ]);
});

/** Send the post to the client and return the link token. */
function sendToClient(?string $note = null): string
{
    test()->actingAs(test()->user)
        ->postJson(route('posts.approval.store', test()->post), ['note' => $note])
        ->assertOk()->assertJsonPath('status', 'pending');
    auth()->logout();
    Context::forget('workspace_id');

    return PostApproval::query()->sole()->token;
}

/** Open the link as the client and answer. */
function answerAsClient(string $token, string $decision, ?string $comment = null): TestResponse
{
    $version = test()->get(route('approvals.show', $token))->assertOk()->inertiaProps('approval.version');

    return test()->post(route('approvals.store', $token), [
        'decision' => $decision, 'name' => 'Clara', 'comment' => $comment, 'version' => $version,
    ]);
}

function currentApprovalStatus(): ?ApprovalStatus
{
    return app(PostApprovalService::class)->status(Post::withoutGlobalScopes()->findOrFail(test()->post->id));
}

test('a client without an account sees the post and approves it, and the team is told', function (): void {
    $token = sendToClient('Is it fine?');

    $this->get(route('approvals.show', $token))
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('share/approval')
            ->where('approval.workspace', 'Agency')
            ->where('approval.note', 'Is it fine?')
            ->where('approval.can_answer', true)
            ->where('approval.targets.0.handle', '@shop')
            ->where('approval.targets.0.items.0.text', 'Hello'));

    answerAsClient($token, 'approved')->assertRedirect(route('approvals.show', $token));

    expect(currentApprovalStatus())->toBe(ApprovalStatus::Approved)
        ->and(PostApprovalDecision::sole())->name->toBe('Clara')->content->{0}->text->toBe('Hello');
    Notification::assertSentTo($this->user, ClientDecisionNotification::class,
        fn (ClientDecisionNotification $sent): bool => str_contains($sent->toArray($this->user)['title'], 'Clara'));
});

test('the post cannot be published until it is approved', function (): void {
    $token = sendToClient();

    $this->actingAs($this->user)->postJson(route('posts.publish', $this->post))
        ->assertStatus(422)->assertJsonPath('code', 'approval_required')
        // The web client only shows what comes in `errors`.
        ->assertJsonValidationErrors('post');
    expect($this->post->fresh()->status)->toBe(PostStatus::Draft);
    Queue::assertNotPushed(PublishPostTarget::class);
    auth()->logout();

    answerAsClient($token, 'approved');

    $this->actingAs($this->user)->postJson(route('posts.publish', $this->post))->assertOk();
    Queue::assertPushed(PublishPostTarget::class, 1);
});

test('a post without an approval request is published as always', function (): void {
    $this->actingAs($this->user)->postJson(route('posts.publish', $this->post))->assertOk();
    Queue::assertPushed(PublishPostTarget::class, 1);
});

test('asking for changes needs a comment and blocks an approved post again', function (): void {
    $token = sendToClient();
    answerAsClient($token, 'approved');

    answerAsClient($token, 'changes_requested')->assertSessionHasErrors('comment');
    answerAsClient($token, 'changes_requested', 'Use the new logo')->assertSessionHasNoErrors();

    expect(currentApprovalStatus())->toBe(ApprovalStatus::ChangesRequested);
    $this->actingAs($this->user)->getJson(route('posts.approval.show', $this->post))
        ->assertJsonPath('decisions.0.comment', 'Use the new logo')
        ->assertJsonCount(2, 'decisions');
    $this->postJson(route('posts.publish', $this->post))->assertStatus(422);
});

test('editing after the approval needs a new one through the same link', function (): void {
    $token = sendToClient();
    answerAsClient($token, 'approved');

    $this->target->update(['sections' => ['Hello, edited']]);
    expect(currentApprovalStatus())->toBe(ApprovalStatus::Outdated);

    // Half-finished work is not shown to the client.
    $this->get(route('approvals.show', $token))->assertInertia(fn (Assert $page) => $page
        ->where('approval.status', 'outdated')->where('approval.can_answer', false)
        ->where('approval.targets', [])->where('approval.version', null));
    $this->actingAs($this->user)->postJson(route('posts.publish', $this->post))->assertStatus(422);

    expect(sendToClient())->toBe($token);
    answerAsClient($token, 'approved');
    expect(currentApprovalStatus())->toBe(ApprovalStatus::Approved);
});

test('saving without changes or moving the date keeps the approval', function (): void {
    answerAsClient(sendToClient(), 'approved');

    $this->actingAs($this->user)
        ->putJson(route('posts.schedule', $this->post), ['scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertOk()->assertJsonPath('post.approval_status', 'approved');
    // Asking again for something already approved does not undo the answer.
    $this->postJson(route('posts.approval.store', $this->post))->assertJsonPath('status', 'approved');
});

test('an answer to a version that changed meanwhile is refused', function (): void {
    $token = sendToClient();
    $version = PostApproval::sole()->content_hash;

    $this->target->update(['sections' => ['Something else']]);
    sendToClient();

    $this->post(route('approvals.store', $token), ['decision' => 'approved', 'name' => 'Clara', 'version' => $version])
        ->assertSessionHasErrors('version');
    expect(PostApprovalDecision::count())->toBe(0);
});

test('a scheduled post that reaches its time unapproved does not go out and the team is told', function (): void {
    sendToClient();
    $this->post->forceFill(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->subMinute()])->save();

    $this->artisan('posts:dispatch-due')->assertSuccessful();
    $this->artisan('posts:dispatch-due')->assertSuccessful();

    expect($this->post->fresh()->status)->toBe(PostStatus::Missed);
    Queue::assertNotPushed(PublishPostTarget::class);
    Notification::assertSentToTimes($this->user, ApprovalMissingNotification::class, 1);
});

test('a scheduled post that was approved goes out at its time', function (): void {
    answerAsClient(sendToClient(), 'approved');
    $this->post->forceFill(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->subMinute()])->save();

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Queue::assertPushed(PublishPostTarget::class, 1);
});

test('the last gate before the networks also refuses an unapproved post', function (): void {
    sendToClient();

    app(PublishDispatcher::class)->dispatchForPost($this->post->fresh());

    Queue::assertNotPushed(PublishPostTarget::class);
    expect($this->target->fresh()->status->value)->toBe('failed');
    $this->actingAs($this->user)
        ->postJson(route('posts.targets.retry', ['post' => $this->post, 'target' => $this->target]))
        ->assertStatus(422);
});

test('a partly published post can still retry the rest', function (): void {
    answerAsClient(sendToClient(), 'approved');
    $this->target->forceFill(['status' => 'published'])->save();
    $failed = PostTarget::factory()->for($this->post)->create([
        'connected_account_id' => ConnectedAccount::factory()->for($this->workspace)->create()->id, 'status' => 'failed',
    ]);

    $this->actingAs($this->user)
        ->postJson(route('posts.targets.retry', ['post' => $this->post, 'target' => $failed]))->assertOk();
});

test('only owners and admins can publish without the client', function (): void {
    $token = sendToClient();

    $this->membership->update(['role' => WorkspaceRole::Member]);
    $this->actingAs($this->user)->deleteJson(route('posts.approval.destroy', $this->post))->assertForbidden();

    $this->membership->update(['role' => WorkspaceRole::Admin]);
    $this->actingAs($this->user->fresh())->deleteJson(route('posts.approval.destroy', $this->post))
        ->assertOk()->assertJsonPath('status', null);

    $this->get(route('approvals.show', $token))->assertInertia(fn (Assert $page) => $page->where('approval', null));
    $this->post(route('approvals.store', $token), ['decision' => 'approved', 'name' => 'x', 'version' => 'x'])->assertNotFound();
    $this->postJson(route('posts.publish', $this->post))->assertOk();
});

test('an incomplete post cannot be sent to the client', function (): void {
    $this->target->update(['sections' => ['']]);

    $this->actingAs($this->user)->postJson(route('posts.approval.store', $this->post))->assertJsonValidationErrors('post');
    expect(PostApproval::count())->toBe(0);
});

test('nobody from another workspace can manage the approval', function (): void {
    sendToClient();
    $stranger = User::factory()->create(['current_workspace_id' => Workspace::factory()->create()->id]);

    $this->actingAs($stranger)->getJson(route('posts.approval.show', $this->post))->assertNotFound();
    $this->deleteJson(route('posts.approval.destroy', $this->post))->assertNotFound();
});

test('a client signed in to another workspace still sees and answers the post', function (): void {
    $token = sendToClient();
    $stranger = User::factory()->create(['current_workspace_id' => Workspace::factory()->create()->id]);
    $this->actingAs($stranger);

    $this->get(route('approvals.show', $token))
        ->assertInertia(fn (Assert $page) => $page->where('approval.targets.0.handle', '@shop'));
    answerAsClient($token, 'approved')->assertSessionHasNoErrors();
    expect(currentApprovalStatus())->toBe(ApprovalStatus::Approved);
});

test('the approval survives when the person who asked for it deletes their account', function (): void {
    sendToClient();
    $other = User::factory()->create();
    PostApproval::query()->update(['requested_by' => $other->id]);
    $other->delete();

    expect(PostApproval::sole()->requested_by)->toBeNull();
});

test('an assistant can ask for approval but not publish without it', function (): void {
    bindTokenToWorkspace($this->user, $this->workspace);

    ShoutrrrServer::actingAs($this->user)->tool(RequestClientApprovalTool::class, ['post_id' => $this->post->id])
        ->assertOk()->assertSee('/approve/');
    ShoutrrrServer::actingAs($this->user)->tool(PublishPostTool::class, ['post_id' => $this->post->id, 'confirm' => true])
        ->assertHasErrors(['client approval']);
});

test('the posts list says where each post stands', function (): void {
    sendToClient();

    $this->actingAs($this->user)->get(route('posts.index'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('posts.data.0.approval_status', 'pending')));
});
