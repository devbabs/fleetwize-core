<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\CompanyImpersonationController;
use App\Http\Controllers\Admin\GlobalAlarmController;
use App\Http\Controllers\Admin\GlobalMapController;
use App\Http\Controllers\Admin\GlobalVehicleController;
use App\Http\Controllers\Admin\PlatformAuditLogController;

use App\Http\Controllers\Admin\TrackerInventoryController;

Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/live-map', [GlobalMapController::class, 'index'])->name('live-map');

    // Companies + 360° Drill-Down + Portal Impersonation
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
    Route::patch('/companies/{company}/status', [CompanyController::class, 'toggleStatus'])->name('companies.status');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');

    Route::post('/companies/{company}/impersonate', [CompanyImpersonationController::class, 'store'])->name('companies.impersonate');
    Route::delete('/impersonate', [CompanyImpersonationController::class, 'destroy'])->name('impersonate.exit');

    // Cross-Company Fleet & Alarms
    Route::get('/vehicles', [GlobalVehicleController::class, 'index'])->name('vehicles.index');
    Route::get('/vehicles/{vehicle}', [GlobalVehicleController::class, 'show'])->name('vehicles.show');
    Route::get('/alarms', [GlobalAlarmController::class, 'index'])->name('alarms.index');
    Route::patch('/alarms/{alarm}/acknowledge', [GlobalAlarmController::class, 'acknowledge'])->name('alarms.acknowledge');

    // Field Agents
    Route::get('/agents', [AgentController::class, 'index'])->name('agents.index');
    Route::post('/agents', [AgentController::class, 'store'])->name('agents.store');
    Route::patch('/agents/{agent}', [AgentController::class, 'update'])->name('agents.update');
    Route::delete('/agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');

    // Platform Audit Trail
    Route::get('/audit-logs', [PlatformAuditLogController::class, 'index'])->name('audit-logs.index');

    Route::get('/trackers', [TrackerInventoryController::class, 'index'])->name('trackers.index');
    Route::post('/trackers', [TrackerInventoryController::class, 'store'])->name('trackers.store');
    Route::post('/trackers/import', [TrackerInventoryController::class, 'import'])->name('trackers.import');
    Route::patch('/trackers/{tracker}/assign', [TrackerInventoryController::class, 'assign'])->name('trackers.assign');
    Route::patch('/trackers/{tracker}/status', [TrackerInventoryController::class, 'updateStatus'])->name('trackers.status');
    Route::delete('/trackers/{tracker}', [TrackerInventoryController::class, 'destroy'])->name('trackers.destroy');
});
