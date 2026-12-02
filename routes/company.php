<?php

use App\Http\Controllers\Company\AlarmController;
use App\Http\Controllers\Company\DashboardController;
use App\Http\Controllers\Company\DriverController;
use App\Http\Controllers\Company\DriverScorecardController;
use App\Http\Controllers\Company\ExpenseController;
use App\Http\Controllers\Company\FuelController;
use App\Http\Controllers\Company\GeofenceController;
use App\Http\Controllers\Company\IssueController;
use App\Http\Controllers\Company\LiveTrackingController;
use App\Http\Controllers\Company\MaintenanceController;
use App\Http\Controllers\Company\PlaybackController;
use App\Http\Controllers\Company\ReportController;
use App\Http\Controllers\Company\RoleController;
use App\Http\Controllers\Company\SettingsController;
use App\Http\Controllers\Company\VehicleController;
use App\Http\Controllers\Company\VehicleDocumentController;
use App\Http\Controllers\SystemLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Company Dashboard (multi-tenant)
|--------------------------------------------------------------------------
|
| Served from {company_slug}.{tenant_domain}. The `company` middleware
| alias (App\Http\Middleware\EnsureCompanyTenant) cross-checks the
| subdomain against the authenticated user's own company so one tenant
| can never reach another's subdomain. The workshop portal shares this
| same subdomain under a /workshop prefix — see routes/company-workshop.php.
|
*/

Route::domain('{company_slug}.'.config('fleetwize.tenant_domain'))->group(function () {
    Route::middleware(['auth', 'company'])->name('company.')->group(function () {
        Route::redirect('/dashboard', '/overview');

        Route::get('/overview', [DashboardController::class, 'index'])->name('overview');

        Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::get('/vehicles/template', [VehicleController::class, 'template'])->name('vehicles.template');
        Route::post('/vehicles/import', [VehicleController::class, 'import'])->name('vehicles.import');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
        Route::patch('/vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');

        Route::get('/live-tracking', [LiveTrackingController::class, 'index'])->name('live-tracking.index');
        Route::get('/live-tracking/positions', [LiveTrackingController::class, 'positions'])->name('live-tracking.positions');

        Route::get('/geofences', [GeofenceController::class, 'index'])->name('geofences.index');
        Route::post('/geofences', [GeofenceController::class, 'store'])->name('geofences.store');
        Route::patch('/geofences/{geofence}', [GeofenceController::class, 'update'])->name('geofences.update');
        Route::delete('/geofences/{geofence}', [GeofenceController::class, 'destroy'])->name('geofences.destroy');

        Route::get('/drivers', [DriverController::class, 'index'])->name('drivers.index');
        Route::post('/drivers', [DriverController::class, 'store'])->name('drivers.store');
        Route::patch('/drivers/{driver}', [DriverController::class, 'update'])->name('drivers.update');
        Route::delete('/drivers/{driver}', [DriverController::class, 'destroy'])->name('drivers.destroy');

        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');

        Route::post('/vehicles/{vehicle}/maintenance-schedules', [MaintenanceController::class, 'storeSchedule'])
            ->name('company.vehicles.maintenance-schedules.store');

        Route::patch('/vehicles/{vehicle}/maintenance-schedules/{schedule}', [MaintenanceController::class, 'updateSchedule'])
            ->name('company.vehicles.maintenance-schedules.update');

        Route::post('/vehicles/{vehicle}/maintenance-records', [MaintenanceController::class, 'storeRecord'])
            ->name('company.vehicles.maintenance-records.store');

        Route::get('/fuel', [FuelController::class, 'index'])->name('fuel.index');
        Route::post('/fuel', [FuelController::class, 'store'])->name('fuel.store');
        Route::delete('/fuel/{fuelEntry}', [FuelController::class, 'destroy'])->name('fuel.destroy');

        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

        Route::get('/alarms', [AlarmController::class, 'index'])->name('alarms.index');
        Route::patch('/alarms/{fault}/clear', [AlarmController::class, 'clear'])->name('alarms.clear');
        Route::get('/issues', [IssueController::class, 'index'])->name('issues.index');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{type}.{format}', [ReportController::class, 'download'])
                ->whereIn('format', ['pdf', 'csv'])
                ->name('reports.download');
        // Route::get('/reports/vehicles.pdf', [ReportController::class, 'vehiclesPdf'])->name('reports.vehicles-pdf');
        // Route::get('/reports/vehicles.csv', [ReportController::class, 'vehiclesCsv'])->name('reports.vehicles-csv');

        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('/system-logs', [SystemLogController::class, 'index'])->name('system-logs.index');

        Route::get('/vehicles/{vehicle}/trips/{trip}/playback', [PlaybackController::class, 'show'])->name('vehicles.trips.playback');

        Route::get('/drivers-scorecard', [DriverScorecardController::class, 'index'])->name('drivers.scorecards.index');

        Route::get('/drivers/{driver}/scorecards',[DriverScorecardController::class, 'show'])->name('drivers.scorecards.show');

        Route::post('/vehicles/{vehicle}/documents',[VehicleDocumentController::class, 'store'])->name('vehicles.documents.store');

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('permission:roles.view')
            ->name('roles.index');

        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:roles.create')
            ->name('roles.store');

        Route::patch('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.update')
            ->name('roles.update');

        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.delete')
            ->name('roles.delete');

        Route::post('/vehicles/{vehicle}/command', [VehicleController::class, 'sendCommand'])
            ->middleware('permission:vehicles.send_command')
            ->name('vehicles.command');
    });
    require __DIR__.'/company-workshop.php';
});
