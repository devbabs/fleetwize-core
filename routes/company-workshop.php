<?php

use App\Http\Controllers\Workshop\DashboardController;
use App\Http\Controllers\Workshop\DiagnosticReportController;
use App\Http\Controllers\Workshop\VehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('workshop')->middleware(['auth', 'company-workshop'])->name('company-workshop.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:workshop.view')
        ->name('dashboard');

    Route::get('/vehicles', [VehicleController::class, 'index'])
        ->middleware('permission:workshop.view')
        ->name('vehicles.index');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
        ->middleware('permission:workshop.view')
        ->name('vehicles.show');

    Route::get('/reports', [DiagnosticReportController::class, 'index'])
        ->middleware('permission:workshop.view')
        ->name('reports.index');
    Route::get('/reports/create', [DiagnosticReportController::class, 'create'])
        ->middleware('permission:workshop.log_diagnostics')
        ->name('reports.create');
    Route::post('/reports', [DiagnosticReportController::class, 'store'])
        ->middleware('permission:workshop.log_diagnostics')
        ->name('reports.store');
    Route::get('/reports/{report}', [DiagnosticReportController::class, 'show'])
        ->middleware('permission:workshop.view')
        ->name('reports.show');
    Route::get('/reports/{report}/pdf', [DiagnosticReportController::class, 'pdf'])
        ->middleware('permission:workshop.view')
        ->name('reports.pdf');
});