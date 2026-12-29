<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

test('using up one route\'s limit does not block another route', function (): void {
    Notification::fake();
    Route::get('limited-elsewhere', fn (): string => 'ok')->middleware(['web', 'throttle:10,1'])->name('limited-elsewhere');
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    foreach (range(1, 10) as $ignored) {
        $this->get('limited-elsewhere')->assertOk();
    }

    $this->get('limited-elsewhere')->assertTooManyRequests();
    $this->post(route('verification.send'))->assertRedirect();
});
