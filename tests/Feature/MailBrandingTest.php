<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

test('markdown notification emails use our brand', function () {
    config([
        'app.name' => 'Mi Marca',
        'app.url' => 'https://marca.test',
    ]);

    $user = User::factory()->unverified()->create();

    $html = (string) (new VerifyEmail)->toMail($user)->render();

    expect($html)->toContain('https://marca.test/logo.png');
    expect($html)->toContain('alt="Mi Marca"');
    expect($html)->toContain('#2563eb');
    expect($html)->not->toContain('laravel.com/img/notification-logo');
    expect($html)->not->toContain('Laravel Logo');
});
