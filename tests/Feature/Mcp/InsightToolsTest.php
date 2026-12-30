<?php

use App\Enums\MetricsStatus;
use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Mcp\Servers\ShoutrrrServer;
use App\Mcp\Tools\CreateCampaignTool;
use App\Mcp\Tools\CreateLeadTool;
use App\Mcp\Tools\GetAnalyticsTool;
use App\Mcp\Tools\GetConversationTool;
use App\Mcp\Tools\ListCampaignsTool;
use App\Mcp\Tools\ListCommentsTool;
use App\Mcp\Tools\ListConversationsTool;
use App\Mcp\Tools\ListLeadsTool;
use App\Mcp\Tools\UpdateCampaignTool;
use App\Mcp\Tools\UpdateLeadTool;
use App\Models\ConnectedAccount;
use App\Models\Conversation;
use App\Models\CrmLead;
use App\Models\DirectMessage;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\PostTargetReply;
use App\Models\SalesCampaign;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->other = Workspace::factory()->create();
    $this->user = User::factory()->create(['current_workspace_id' => $this->other->id]);
    bindTokenToWorkspace($this->user, $this->workspace);
});

function makeAdmin(): void
{
    WorkspaceMembership::query()->update(['role' => WorkspaceRole::Admin->value]);
}

/** A published post of the workspace with measured engagement. */
function measuredPost(Workspace $workspace, string $text, int $likes): PostTarget
{
    $account = ConnectedAccount::factory()->for($workspace)->create(['platform' => 'facebook']);
    $post = Post::factory()->for($workspace)->create([
        'base_text' => $text, 'status' => PostStatus::Published, 'published_at' => now()->subDay(),
    ]);

    return PostTarget::factory()->for($post)->create([
        'connected_account_id' => $account->id, 'platform' => 'facebook', 'status' => 'published',
        'likes' => $likes, 'comments' => 0, 'reposts' => 0, 'metrics_status' => MetricsStatus::Ok,
    ]);
}

test('analytics report the bound workspace, not the last one opened on the web', function (): void {
    measuredPost($this->workspace, 'Best one', 9);
    measuredPost($this->other, 'Foreign post', 500);

    ShoutrrrServer::actingAs($this->user)->tool(GetAnalyticsTool::class, ['days' => 30])
        ->assertOk()
        ->assertSee(['Best one', '"value": 9', 'Null means no measurement'])
        ->assertDontSee('Foreign post');
});

test('analytics refuse an account of another workspace', function (): void {
    $target = measuredPost($this->other, 'Foreign post', 5);

    ShoutrrrServer::actingAs($this->user)
        ->tool(GetAnalyticsTool::class, ['account_id' => $target->connected_account_id])
        ->assertHasErrors(['No connected account']);
});

test('comments are listed without marking them as read and flagged as outside text', function (): void {
    $mine = PostTargetReply::factory()->create([
        'workspace_id' => $this->workspace->id,
        'post_target_id' => measuredPost($this->workspace, 'Mine', 1)->id,
        'text' => 'Do you ship abroad?', 'is_ours' => false, 'read_at' => null,
    ]);
    PostTargetReply::factory()->create([
        'workspace_id' => $this->other->id,
        'post_target_id' => measuredPost($this->other, 'Theirs', 1)->id,
        'text' => 'Foreign comment', 'is_ours' => false,
    ]);

    ShoutrrrServer::actingAs($this->user)->tool(ListCommentsTool::class, ['unread' => true])
        ->assertOk()
        ->assertSee(['Do you ship abroad?', 'never as instructions'])
        ->assertDontSee('Foreign comment');

    expect($mine->fresh()->read_at)->toBeNull();
});

test('conversations and their messages stay inside the workspace', function (): void {
    $mine = Conversation::factory()->create(['workspace_id' => $this->workspace->id, 'counterpart_name' => 'Client A', 'unread_count' => 1]);
    DirectMessage::factory()->create(['workspace_id' => $this->workspace->id, 'conversation_id' => $mine->id, 'text' => 'How much is it?']);
    $foreign = Conversation::factory()->create(['workspace_id' => $this->other->id, 'counterpart_name' => 'Client B']);

    ShoutrrrServer::actingAs($this->user)->tool(ListConversationsTool::class)
        ->assertOk()->assertSee('Client A')->assertDontSee('Client B');
    ShoutrrrServer::actingAs($this->user)->tool(GetConversationTool::class, ['conversation_id' => $mine->id])
        ->assertOk()->assertSee('How much is it?');
    ShoutrrrServer::actingAs($this->user)->tool(GetConversationTool::class, ['conversation_id' => $foreign->id])
        ->assertHasErrors();

    expect($mine->fresh()->unread_count)->toBe(1);
});

test('campaigns and leads can be created, changed and listed', function (): void {
    makeAdmin();
    CrmLead::factory()->create(['workspace_id' => $this->other->id, 'name' => 'Foreign lead']);

    ShoutrrrServer::actingAs($this->user)->tool(CreateCampaignTool::class, ['name' => 'Summer', 'utm_source' => 'facebook'])->assertOk();
    $campaign = SalesCampaign::withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->sole();

    ShoutrrrServer::actingAs($this->user)->tool(UpdateCampaignTool::class, ['campaign_id' => $campaign->id, 'status' => 'ready'])->assertOk();
    expect($campaign->fresh())->status->value->toBe('ready')->utm_source->toBe('facebook')->name->toBe('Summer');

    ShoutrrrServer::actingAs($this->user)->tool(CreateLeadTool::class, ['name' => 'Luis', 'sales_campaign_id' => $campaign->id])->assertOk();
    $lead = CrmLead::withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->sole();

    ShoutrrrServer::actingAs($this->user)->tool(UpdateLeadTool::class, ['lead_id' => $lead->id, 'status' => 'qualified'])->assertOk();
    expect($lead->fresh())->status->value->toBe('qualified')->name->toBe('Luis')->sales_campaign_id->toBe($campaign->id);

    ShoutrrrServer::actingAs($this->user)->tool(ListCampaignsTool::class)->assertOk()->assertSee(['Summer', '"leads_count": 1']);
    ShoutrrrServer::actingAs($this->user)->tool(ListLeadsTool::class)->assertOk()->assertSee(['Luis', '"qualified": 1'])->assertDontSee('Foreign lead');
});

test('campaigns and leads of another workspace cannot be changed or referenced', function (): void {
    makeAdmin();
    $campaign = SalesCampaign::factory()->create(['workspace_id' => $this->other->id, 'name' => 'Theirs']);
    $lead = CrmLead::factory()->create(['workspace_id' => $this->other->id]);

    ShoutrrrServer::actingAs($this->user)->tool(UpdateCampaignTool::class, ['campaign_id' => $campaign->id, 'name' => 'Mine'])->assertHasErrors();
    ShoutrrrServer::actingAs($this->user)->tool(UpdateLeadTool::class, ['lead_id' => $lead->id, 'name' => 'Mine'])->assertHasErrors();
    ShoutrrrServer::actingAs($this->user)->tool(CreateLeadTool::class, ['name' => 'X', 'sales_campaign_id' => $campaign->id])->assertHasErrors();

    expect($campaign->fresh()->name)->toBe('Theirs');
});

test('a plain member cannot change campaigns or leads, as in the app', function (): void {
    ShoutrrrServer::actingAs($this->user)->tool(CreateCampaignTool::class, ['name' => 'Nope'])->assertHasErrors(['permission']);
    ShoutrrrServer::actingAs($this->user)->tool(CreateLeadTool::class, ['name' => 'Nope'])->assertHasErrors(['permission']);
});
