<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Models\PostApproval;
use App\Models\PostApprovalDecision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PostApprovalDecision> */
class PostApprovalDecisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'post_approval_id' => PostApproval::factory(),
            'status' => ApprovalStatus::Approved,
            'name' => fake()->name(),
            'comment' => null,
            'content_hash' => hash('sha256', fake()->uuid()),
            'content' => [],
        ];
    }
}
