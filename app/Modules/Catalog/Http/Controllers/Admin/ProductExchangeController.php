<?php

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Jobs\ImportProducts;
use App\Modules\Catalog\Services\ProductSheet;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProductExchangeController extends Controller
{
    public function import(Request $request, ProductSheet $sheet): JsonResponse
    {
        $file = $request->file('file');
        if ($file === null) {
            throw new BusinessException('validation_error', [
                'ar' => 'الملف مطلوب',
                'en' => 'A file is required',
            ], 422, 'file');
        }
        $parsed = $sheet->classify($file);
        if ($parsed['rows'] !== []) {
            ImportProducts::dispatch($parsed['rows']);
        }

        return ApiResponse::ok([
            'accepted' => count($parsed['rows']),
            'rejected' => $parsed['rejected'],
        ]);
    }

    public function export(ProductSheet $sheet): Response
    {
        return response($sheet->exportBinary(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="products.xlsx"',
        ]);
    }
}
