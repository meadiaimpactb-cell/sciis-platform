<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Arabic and English text as the search compares it, so «امد الحرف» finds «أمد الحِرف»: no vowel marks or tatweel, one
 * form of each letter people write in different ways (أ إ آ ا, ة ه, ى ي, ؤ و, ئ ي), Latin digits, no links or punctuation.
 */
final class SearchText
{
    /** A longer search is cut here: more words only make it slower. */
    private const MAX_WORDS = 8;

    /** What fits in a `text` column. */
    private const MAX_BYTES = 60000;

    private const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** Several texts as one searchable line. */
    public static function of(?string ...$parts): string
    {
        return mb_strcut(self::plain(implode(' ', array_filter($parts))), 0, self::MAX_BYTES);
    }

    public static function plain(string $text): string
    {
        $text = (string) preg_replace(['~\[([^\]]*)\]\([^)]*\)~u', '~https?://\S+~iu'], ['$1', ' '], $text);
        $text = mb_strtolower(html_entity_decode(strip_tags($text)));
        $text = strtr((string) preg_replace('~[\p{Mn}\p{Cf}ـ]+~u', '', $text), self::LETTERS);

        return trim((string) preg_replace('~[^\p{L}\p{N}]+~u', ' ', $text));
    }

    /** The words of a search: all of them must be found. «ال» is dropped, so «الحرف» also finds «حرف». @return list<string> */
    public static function words(string $query): array
    {
        $words = array_map(fn (string $w): string => mb_strlen($w) >= 5 && str_starts_with($w, 'ال') ? mb_substr($w, 2) : $w, explode(' ', self::plain($query)));

        return array_slice(array_values(array_unique(array_filter($words, fn (string $w): bool => $w !== ''))), 0, self::MAX_WORDS);
    }

    /** @param list<string> $words */
    public static function hasAll(string $text, array $words): bool
    {
        $text = self::plain($text);
        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
