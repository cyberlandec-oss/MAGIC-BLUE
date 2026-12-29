<?php

declare(strict_types=1);

use App\Enums\PostStatus;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

beforeEach(fn () => app()->setLocale('es'));

test('validation, flash and label texts are in Spanish', function (): void {
    $this->post(route('login.store'), ['email' => '', 'password' => ''])
        ->assertSessionHasErrors(['email' => 'El campo correo electrónico es obligatorio.']);

    expect(PostStatus::Draft->label())->toBe('Borrador');
});

test('account emails are in Spanish', function (): void {
    $user = User::factory()->unverified()->create();

    $html = (string) (new VerifyEmail)->toMail($user)->render();

    expect($html)
        ->toContain('Verificar correo electrónico')
        ->toContain('Un saludo,')
        ->not->toContain('having trouble');
});

test('every translation keeps its placeholders', function (): void {
    /** @var array<string, string> $lines */
    $lines = json_decode((string) file_get_contents(lang_path('es.json')), true, flags: JSON_THROW_ON_ERROR);

    $placeholders = function (string $text): array {
        preg_match_all('/:[a-zA-Z]+/', $text, $matches);

        return collect($matches[0])->unique()->sort()->values()->all();
    };

    foreach ($lines as $english => $spanish) {
        expect($placeholders($spanish))->toBe($placeholders($english), $english);
    }
});
