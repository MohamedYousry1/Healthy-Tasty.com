<?php

namespace App\Modules\Reporting\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Exports\SalesExport;
use App\Modules\Reporting\Services\ReportQuery;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportAdminController extends Controller
{
    public function overview(Request $request, ReportQuery $reports): JsonResponse
    {
        return ApiResponse::ok($reports->overview((string) $request->query('period', '')));
    }

    public function sales(Request $request, ReportQuery $reports): JsonResponse
    {
        return ApiResponse::ok($reports->sales($request->query('date_from'), $request->query('date_to')));
    }

    public function expiry(ReportQuery $reports): JsonResponse
    {
        return ApiResponse::ok($reports->expiry());
    }

    public function shippingReturns(Request $request, ReportQuery $reports): JsonResponse
    {
        return ApiResponse::ok($reports->shippingReturns($request->query('date_from'), $request->query('date_to')));
    }

    public function exportSales(Request $request, ReportQuery $reports): Response
    {
        $format = (string) $request->query('format', '');
        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            throw new BusinessException('validation_error', [
                'ar' => 'صيغة التصدير غير معروفة',
                'en' => 'Unknown export format',
            ], 422, 'format');
        }
        $summary = $reports->sales($request->query('date_from'), $request->query('date_to'));
        if ($format === 'pdf') {
            $html = '<h1>Sales</h1><p>Sales '.$summary['sales_piasters'].'</p><p>Profit '.$summary['profit_piasters'].'</p><p>Shipping '.$summary['shipping_fee_piasters'].'</p>';

            return response(Pdf::loadHTML($html)->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="sales.pdf"',
            ]);
        }

        return response(Excel::raw(new SalesExport($summary), ExcelFormat::XLSX), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="sales.xlsx"',
        ]);
    }
}
