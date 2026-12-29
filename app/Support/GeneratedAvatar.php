<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Placeholder picture for users and workspaces without a photo. Generated here
 * rather than by an avatar service, so visits are not disclosed to a third party.
 */
final class GeneratedAvatar
{
    public static function dataUri(string $seed): string
    {
        $hash = crc32($seed);
        $hue = $hash % 360;
        $accent = ($hue + 40 + intdiv($hash, 360) % 80) % 360;

        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="hsl({$hue},75%,60%)"/><stop offset="1" stop-color="hsl({$accent},75%,45%)"/></linearGradient></defs><rect width="64" height="64" fill="url(#g)"/></svg>
            SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
