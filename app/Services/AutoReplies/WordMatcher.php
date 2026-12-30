<?php

declare(strict_types=1);

namespace App\Services\AutoReplies;

use Illuminate\Support\Str;

/**
 * Finds words and phrases in what people write, whatever their accents, capital
 * letters or plural.
 */
final class WordMatcher
{
    /**
     * The first of $words found in $text.
     *
     * @param  list<string>  $words
     */
    public static function find(string $text, array $words): ?string
    {
        $haystack = ' '.self::normalize($text).' ';

        return array_find($words, function (string $word) use ($haystack): bool {
            $needle = self::normalize($word);

            return $needle !== '' && preg_match('/ '.preg_quote($needle, '/').'(?:s|es)? /', $haystack) === 1;
        });
    }

    /**
     * Whether something is said besides mentions, links and emojis.
     */
    public static function saysSomething(string $text): bool
    {
        return self::normalize((string) preg_replace('~(?:https?://|www\.|@)\S+~iu', ' ', $text)) !== '';
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($text))));
    }
}
