<?php

namespace App\Shared\Locale;

final class BilingualData
{
    /**
     * @param  array{ar?: string, en?: string}|null  $value
     * @return array{ar: string, en: string}
     */
    public static function requireBoth(?array $value, string $field): array
    {
        $ar = trim((string) ($value['ar'] ?? ''));
        $en = trim((string) ($value['en'] ?? ''));
        if ($ar === '' || $en === '') {
            throw new \App\Shared\Http\BusinessException('validation_error', [
                'ar' => 'الاسم العربي والإنجليزي مطلوبان',
                'en' => 'Arabic and English values are required',
            ], 422, $field);
        }

        return ['ar' => $ar, 'en' => $en];
    }

    /**
     * @param  array{ar?: string, en?: string}|null  $value
     * @return array{ar: string, en: string}|null
     */
    public static function optional(?array $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $ar = trim((string) ($value['ar'] ?? ''));
        $en = trim((string) ($value['en'] ?? ''));
        if ($ar === '' && $en === '') {
            return null;
        }
        if ($ar === '' || $en === '') {
            throw new \App\Shared\Http\BusinessException('validation_error', [
                'ar' => 'الحقل الثنائي يحتاج العربية والإنجليزية',
                'en' => 'A bilingual field needs both Arabic and English',
            ], 422);
        }

        return ['ar' => $ar, 'en' => $en];
    }

    /**
     * @return array{ar: string, en: string}
     */
    public static function pair(?string $ar, ?string $en): array
    {
        return ['ar' => (string) $ar, 'en' => (string) $en];
    }
}
