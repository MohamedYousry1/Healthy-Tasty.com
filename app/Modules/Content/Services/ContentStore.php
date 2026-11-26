<?php

namespace App\Modules\Content\Services;

use App\Modules\Content\Models\Faq;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\StoreSetting;
use App\Shared\Locale\BilingualData;
use Illuminate\Support\Facades\Cache;

final class ContentStore
{
    public function page(string $key): ?array
    {
        $cached = Cache::get('content:page:'.$key);
        if (is_array($cached)) {
            return $cached;
        }
        $page = Page::query()->where('key', $key)->first();
        if ($page === null) {
            return null;
        }
        $card = $page->card();
        Cache::put('content:page:'.$key, $card, 86400);

        return $card;
    }

    public function savePage(string $key, array $title, array $body): array
    {
        $title = BilingualData::requireBoth($title, 'title');
        $body = BilingualData::requireBoth($body, 'body');
        $page = Page::query()->where('key', $key)->first();
        if ($page === null) {
            return [];
        }
        $page->update([
            'title_ar' => $title['ar'],
            'title_en' => $title['en'],
            'body_ar' => $body['ar'],
            'body_en' => $body['en'],
        ]);
        Cache::forget('content:page:'.$key);

        return $page->fresh()->card();
    }

    public function faqs(bool $activeOnly): array
    {
        $load = function () use ($activeOnly) {
            $query = Faq::query()->orderBy('sort_order')->orderBy('id');
            if ($activeOnly) {
                $query->where('is_active', true);
            }

            return $query->get()->map(fn (Faq $faq) => $faq->card(! $activeOnly))->all();
        };
        if ($activeOnly) {
            return Cache::remember('content:faqs', 86400, $load);
        }

        return $load();
    }

    public function forgetFaqs(): void
    {
        Cache::forget('content:faqs');
    }

    public function contact(): array
    {
        return Cache::remember('content:contact', 86400, function () {
            $settings = StoreSetting::current();
            $digits = preg_replace('/\D+/', '', (string) $settings->whatsapp) ?: '';

            return [
                'phone' => $settings->phone,
                'email' => $settings->email,
                'whatsapp' => $settings->whatsapp,
                'whatsapp_url' => $digits === '' ? null : 'https://wa.me/'.$digits,
            ];
        });
    }
}
