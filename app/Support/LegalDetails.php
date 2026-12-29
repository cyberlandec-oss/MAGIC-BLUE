<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The operator's identity as printed on the legal pages.
 */
final class LegalDetails
{
    private const array Labels = [
        'company' => 'razón social',
        'tax_id' => 'número de identificación',
        'address' => 'dirección',
        'country' => 'país',
        'email' => 'correo de contacto',
        'providers' => 'nombre y país de cada proveedor',
        'effective_date' => 'fecha',
    ];

    public static function get(string $key): string
    {
        $value = config("legal.{$key}");

        return is_string($value) && $value !== '' ? $value : '[pendiente: '.self::Labels[$key].']';
    }

    /**
     * Whether the pages still miss data or the operator's legal review.
     */
    public static function isDraft(): bool
    {
        return ! config('legal.reviewed')
            || array_any(array_keys(self::Labels), fn (string $key): bool => blank(config("legal.{$key}")));
    }
}
