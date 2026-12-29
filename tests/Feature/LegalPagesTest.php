<?php

declare(strict_types=1);

test('legal pages are public and marked as drafts until completed', function (string $route): void {
    $this->get(route($route))
        ->assertSuccessful()
        ->assertSee('Borrador.')
        ->assertSee('[pendiente: razón social]')
        ->assertSee('noindex');
})->with(['legal.terms', 'legal.privacy', 'legal.data-deletion']);

test('completed and reviewed legal pages drop the draft notice', function (): void {
    config([
        'legal.company' => 'Empresa Ejemplo',
        'legal.tax_id' => '123',
        'legal.address' => 'Calle 1',
        'legal.country' => 'Ecuador',
        'legal.email' => 'legal@example.com',
        'legal.providers' => 'Alojamiento Ejemplo (Alemania)',
        'legal.effective_date' => '1 de enero de 2027',
        'legal.reviewed' => true,
    ]);

    $this->get(route('legal.terms'))
        ->assertSuccessful()
        ->assertSee('Empresa Ejemplo')
        ->assertSee('Apache 2.0')
        ->assertDontSee('Borrador.')
        ->assertDontSee('[pendiente');
});
