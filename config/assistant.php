<?php

declare(strict_types=1);

return [
    // Off until a real provider replaces the simulated one.
    'enabled' => (bool) env('CONTENT_ASSISTANT_ENABLED', false),
    'monthly_generation_limit' => (int) env('ASSISTANT_MONTHLY_GENERATION_LIMIT', 100),
    'reservation_ttl_minutes' => (int) env('ASSISTANT_RESERVATION_TTL_MINUTES', 30),
    'provider' => 'simulated',
];
