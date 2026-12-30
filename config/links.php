<?php

declare(strict_types=1);

return [
    // Address of the short links that count clicks, e.g. https://go.example.com.
    // Empty uses APP_URL, but only when visitors can reach it: a short link to a
    // private address would be a dead link in a published post.
    'short_url' => env('SHORT_LINK_URL'),

    // Reloads by the same visitor within this many minutes count as one click.
    'repeat_minutes' => (int) env('SHORT_LINK_REPEAT_MINUTES', 30),
];
