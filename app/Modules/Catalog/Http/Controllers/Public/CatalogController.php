<?php

namespace App\Modules\Catalog\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\CatalogReader;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->categories());
    }

    public function brands(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->brands());
    }

    public function products(Request $request, CatalogReader $catalog): JsonResponse
    {
        $page = $catalog->list($request->query());

        return ApiResponse::ok($page['data'], $page['meta']);
    }

    public function show(int $id, CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->show($id));
    }

    public function suggestions(Request $request, CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::ok($catalog->suggestions((string) $request->query('q', '')));
    }
}
