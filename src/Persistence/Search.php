<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Normalizer;

final class Search
{
    private const int MAX_LENGTH = 255;

    /** The letters that Unicode does not take apart. */
    private const array LETTERS = [
        'œ' => 'oe', 'æ' => 'ae', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ı' => 'i', 'ß' => 'ss',
    ];

    /** A text without a letter or a digit finds nothing: no line holds this sign. */
    private const string NOTHING = '!';

    /** For the column that `searchable:` fills: `'[AND name_search LIKE ?]', Search::contains($input->name)`. */
    public static function contains(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $plain = self::plain($text);

        return $plain === '' ? self::NOTHING : "%{$plain}%";
    }

    /**
     * Only small letters, digits and single spaces remain: nothing in it has a meaning for LIKE.
     *
     * @internal
     */
    public static function plain(string $text): string
    {
        $apart = (string) normalizer_normalize(mb_strtolower($text), Normalizer::FORM_KD);
        $bare = strtr(mb_strtolower((string) preg_replace('/\p{Mn}+/u', '', $apart)), self::LETTERS);
        $words = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $bare));

        return rtrim(mb_substr($words, 0, self::MAX_LENGTH));
    }
}
