<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\PostMedia;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Support\FileStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config(['filesystems.default' => 'local']);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['owner_id' => $this->user->id, 'logo' => 'workspace-photos/logo.png']);
    WorkspaceMembership::query()->firstOrCreate(
        ['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id],
        ['role' => WorkspaceRole::Owner],
    );

    PostMedia::factory()->create([
        'workspace_id' => $this->workspace->id,
        'post_id' => null,
        'disk' => 'local',
        'path' => 'media/photo.jpg',
    ]);

    Storage::disk('local')->put('media/photo.jpg', 'x');
    Storage::disk('local')->put('media/other-workspace.jpg', 'x');
    FileStorage::disk(FileStorage::publicImageDiskName())->put('workspace-photos/logo.png', 'x');
});

test('deleting a workspace removes its files and only its files', function (): void {
    $this->workspace->delete();

    Storage::disk('local')->assertMissing('media/photo.jpg');
    Storage::disk('local')->assertExists('media/other-workspace.jpg');
    expect(FileStorage::disk(FileStorage::publicImageDiskName())->exists('workspace-photos/logo.png'))->toBeFalse();
});

test('a rolled back deletion keeps the files', function (): void {
    DB::beginTransaction();
    $this->workspace->delete();
    DB::rollBack();

    Storage::disk('local')->assertExists('media/photo.jpg');
    expect(Workspace::query()->whereKey($this->workspace->id)->exists())->toBeTrue();
});

test('deleting an account removes the files of its workspaces and its photo', function (): void {
    $disk = FileStorage::disk(FileStorage::publicImageDiskName());
    $disk->put('avatars/me.png', 'x');
    $this->user->forceFill(['avatar_path' => 'avatars/me.png'])->save();

    $this->actingAs($this->user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    expect($this->user->fresh())->toBeNull()
        ->and($disk->exists('avatars/me.png'))->toBeFalse();
    Storage::disk('local')->assertMissing('media/photo.jpg');
});
