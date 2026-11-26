<?php

namespace App\Modules\Content\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Content\Services\ContentStore;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;

class ContentController extends Controller
{
    public function page(string $key, ContentStore $content): JsonResponse
    {
        $page = $content->page($key);
        if ($page === null) {
            throw new BusinessException('not_found', [
                'ar' => 'الصفحة غير موجودة',
                'en' => 'Page was not found',
            ], 404);
        }

        return ApiResponse::ok($page);
    }

    public function faqs(ContentStore $content): JsonResponse
    {
        return ApiResponse::ok($content->faqs(true));
    }

    public function contact(ContentStore $content): JsonResponse
    {
        return ApiResponse::ok($content->contact());
    }
}
