<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Models\Post;
use App\Models\PostApproval;
use App\Models\User;
use App\Services\Posts\PostApprovalService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PostApproval> */
class PostApprovalFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $token = Str::random(48);

        return [
            'post_id' => Post::factory(),
            'requested_by' => User::factory(),
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'status' => ApprovalStatus::Pending,
            // Of the post as it is now, so the approval is not born outdated.
            'content_hash' => fn (array $attributes): string => app(PostApprovalService::class)
                ->fingerprint(Post::withoutGlobalScopes()->whereKey($attributes['post_id'])->firstOrFail()),
            'note' => null,
            'requested_at' => now(),
            'cancelled_at' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => ApprovalStatus::Approved]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['cancelled_at' => now()]);
    }
}
