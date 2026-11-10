<?php

namespace App\Shared\Locale;

final class ArabicNormalizer
{
    public static function normalize(?string $value): string
    {
        $value = (string) $value;
        $value = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $value) ?? $value;
        $value = str_replace(['ـ', 'أ', 'إ', 'آ', 'ٱ', 'ى', 'ة'], ['', 'ا', 'ا', 'ا', 'ا', 'ي', 'ه'], $value);

        return mb_strtolower($value);
    }
}
