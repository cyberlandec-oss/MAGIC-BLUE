<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AutoReplyChannel;
use App\Enums\AutoReplyStatus;
use App\Enums\Platform;
use App\Models\AutoReplyLog;
use App\Models\ConnectedAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AutoReplyLog>
 */
class AutoReplyLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'connected_account_id' => ConnectedAccount::factory(),
            'platform' => Platform::Facebook,
            'channel' => AutoReplyChannel::Comment,
            'claim_key' => hash('sha256', fake()->uuid()),
            'person_name' => fake()->name(),
            'incoming_text' => '¿Precio?',
            'text' => 'Hola',
            'status' => AutoReplyStatus::Sent,
            'sent_at' => now(),
        ];
    }
}
