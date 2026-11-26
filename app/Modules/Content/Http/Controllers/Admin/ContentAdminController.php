<?php

namespace App\Modules\Content\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\Faq;
use App\Modules\Content\Services\ContentStore;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use App\Shared\Locale\BilingualData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentAdminController extends Controller
{
    public function showPage(string $key, ContentStore $content): JsonResponse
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

    public function updatePage(string $key, Request $request, ContentStore $content): JsonResponse
    {
        $saved = $content->savePage($key, $request->input('title', []), $request->input('body', []));
        if ($saved === []) {
            throw new BusinessException('not_found', [
                'ar' => 'الصفحة غير موجودة',
                'en' => 'Page was not found',
            ], 404);
        }

        return ApiResponse::ok($saved);
    }

    public function faqs(ContentStore $content): JsonResponse
    {
        return ApiResponse::ok($content->faqs(false));
    }

    public function storeFaq(Request $request, ContentStore $content): JsonResponse
    {
        $faq = $this->write(new Faq, $request);
        $content->forgetFaqs();

        return ApiResponse::ok($faq->card(true), [], 201);
    }

    public function updateFaq(int $id, Request $request, ContentStore $content): JsonResponse
    {
        $faq = $this->write(Faq::query()->findOrFail($id), $request);
        $content->forgetFaqs();

        return ApiResponse::ok($faq->card(true));
    }

    public function destroyFaq(int $id, ContentStore $content): JsonResponse
    {
        Faq::query()->findOrFail($id)->delete();
        $content->forgetFaqs();

        return ApiResponse::ok(null);
    }

    private function write(Faq $faq, Request $request): Faq
    {
        $question = BilingualData::requireBoth($request->input('question'), 'question');
        $answer = BilingualData::requireBoth($request->input('answer'), 'answer');
        $faq->fill([
            'question_ar' => $question['ar'],
            'question_en' => $question['en'],
            'answer_ar' => $answer['ar'],
            'answer_en' => $answer['en'],
            'sort_order' => (int) $request->input('sort_order', $faq->sort_order ?? 0),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : ($faq->exists ? $faq->is_active : true),
        ]);
        $faq->save();

        return $faq->fresh();
    }
}
