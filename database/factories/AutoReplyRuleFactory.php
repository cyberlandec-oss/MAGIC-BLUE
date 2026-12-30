<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AutoReplyRule;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AutoReplyRule>
 */
class AutoReplyRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'Precio',
            'channel' => null,
            'keywords' => ['precio'],
            'texts' => ['Hola {name}, mira los precios en {website}'],
            'enabled' => true,
            'position' => 0,
        ];
    }
}
