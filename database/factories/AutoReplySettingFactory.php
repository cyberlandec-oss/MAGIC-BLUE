<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AutoReplySetting;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AutoReplySetting>
 */
class AutoReplySettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'enabled_at' => now()->subDay(),
            'website_url' => 'https://shop.example/',
            'whatsapp_number' => '593999123456',
            'whatsapp_message' => 'Hola, quiero información',
        ];
    }
}
