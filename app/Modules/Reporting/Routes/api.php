<?php

use App\Modules\Reporting\Http\Controllers\Admin\ReportAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'ability:admin', 'permission:reports.view,admin'])->group(function () {
    Route::get('/admin/reports/overview', [ReportAdminController::class, 'overview']);
    Route::get('/admin/reports/sales', [ReportAdminController::class, 'sales']);
    Route::get('/admin/reports/expiry', [ReportAdminController::class, 'expiry']);
    Route::get('/admin/reports/shipping-returns', [ReportAdminController::class, 'shippingReturns']);
    Route::get('/admin/reports/sales/export', [ReportAdminController::class, 'exportSales']);
});
