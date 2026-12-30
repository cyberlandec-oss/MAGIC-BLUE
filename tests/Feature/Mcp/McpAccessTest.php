<?php

use App\Enums\McpAccess;
use App\Enums\PostStatus;
use App\Mcp\Servers\ShoutrrrServer;
use App\Mcp\Tools\CreatePostTool;
use App\Mcp\Tools\DeletePostTool;
use App\Mcp\Tools\ListPostsTool;
use App\Mcp\Tools\PublishPostTool;
use App\Mcp\Tools\QueuePostTool;
use App\Mcp\Tools\SchedulePostTool;
use App\Mcp\Tools\UpdatePostTool;
use App\Models\McpGrantWorkspace;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
});

function connectAssistant(McpAccess $access): void
{
    bindTokenToWorkspace(test()->user, test()->workspace);
    McpGrantWorkspace::query()->update(['access' => $access->value]);
    test()->actingAs(test()->user);
}

test('an assistant only sees the tools of its access level', function (): void {
    connectAssistant(McpAccess::Read);
    ShoutrrrServer::actingAs($this->user)->tools()
        ->assertRegistered([ListPostsTool::class])
        ->assertNotRegistered([CreatePostTool::class, PublishPostTool::class]);

    McpGrantWorkspace::query()->update(['access' => McpAccess::Draft->value]);
    ShoutrrrServer::actingAs($this->user)->tools()
        ->assertRegistered([ListPostsTool::class, CreatePostTool::class])
        ->assertNotRegistered([SchedulePostTool::class, PublishPostTool::class]);

    McpGrantWorkspace::query()->update(['access' => McpAccess::Full->value]);
    ShoutrrrServer::actingAs($this->user)->tools()
        ->assertRegistered([CreatePostTool::class, SchedulePostTool::class, PublishPostTool::class]);
});

test('read access cannot write, even when the tool is called directly', function (): void {
    connectAssistant(McpAccess::Read);

    ShoutrrrServer::actingAs($this->user)->tool(CreatePostTool::class, [
        'base_text' => 'hi', 'destination' => ['kind' => 'all'],
    ])->assertHasErrors(['This connection has "read" access']);

    expect(Post::withoutGlobalScopes()->count())->toBe(0);
});

test('draft access cannot schedule, publish or delete', function (string $tool, array $extra): void {
    connectAssistant(McpAccess::Draft);
    $post = Post::factory()->for($this->workspace)->create();

    ShoutrrrServer::actingAs($this->user)
        ->tool($tool, ['post_id' => $post->id, ...$extra])
        ->assertHasErrors(['This connection has "draft" access']);

    expect($post->fresh()->status)->toBe(PostStatus::Draft);
})->with([
    [SchedulePostTool::class, ['scheduled_at' => '2099-01-01T10:00:00Z']],
    [QueuePostTool::class, []],
    [PublishPostTool::class, ['confirm' => true]],
    [DeletePostTool::class, ['confirm' => true]],
]);

test('draft access may edit a draft but not a post that is already scheduled', function (): void {
    connectAssistant(McpAccess::Draft);
    $post = Post::factory()->for($this->workspace)->create(['base_text' => 'before']);
    $edit = ['post_id' => $post->id, 'base_text' => 'after', 'segments' => ['after'], 'destination' => ['kind' => 'all']];

    ShoutrrrServer::actingAs($this->user)->tool(UpdatePostTool::class, $edit)->assertOk();
    expect($post->fresh()->base_text)->toBe('after');

    $post->forceFill(['status' => PostStatus::Scheduled, 'base_text' => 'approved'])->save();
    ShoutrrrServer::actingAs($this->user)->tool(UpdatePostTool::class, $edit)
        ->assertHasErrors(['may only change drafts']);
    expect($post->fresh()->base_text)->toBe('approved');
});

test('tools tell the assistant app which calls are read-only or risky', function (): void {
    expect((new ListPostsTool)->toArray())
        ->name->toBe('list_posts')
        ->annotations->toMatchArray(['readOnlyHint' => true, 'destructiveHint' => false])
        ->and((new CreatePostTool)->annotations())->toMatchArray(['readOnlyHint' => false, 'destructiveHint' => false])
        ->and((new PublishPostTool)->annotations())->toMatchArray(['readOnlyHint' => false, 'destructiveHint' => true]);
});
