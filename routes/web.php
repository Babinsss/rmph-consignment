<?php

use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\StockRequestPrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/admin');
});

Route::get('/login', function () {
    return redirect('/admin/login');
})->name('login');

Route::middleware('auth')->group(function () {
    Route::get('/reports/export', [ReportExportController::class, 'export'])
        ->name('reports.export');
    Route::get('/stock-requests/{stockRequest}/print', StockRequestPrintController::class)
        ->name('stock-requests.print');
});
