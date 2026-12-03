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

Route::domain('{company_slug}.'.config('fleetwize.tenant_domain'))->group(function () {
    Route::middleware(['auth', 'company'])->name('company.')->group(function () {
        Route::redirect('/dashboard', '/overview');

        Route::get('/overview', [DashboardController::class, 'index'])
            ->middleware('permission:overview.view')
            ->name('overview');

        // Vehicles & Remote Commands
        Route::get('/vehicles', [VehicleController::class, 'index'])
            ->middleware('permission:vehicles.view')
            ->name('vehicles.index');
        Route::post('/vehicles', [VehicleController::class, 'store'])
            ->middleware('permission:vehicles.create')
            ->name('vehicles.store');
        Route::get('/vehicles/template', [VehicleController::class, 'template'])
            ->middleware('permission:vehicles.import')
            ->name('vehicles.template');
        Route::post('/vehicles/import', [VehicleController::class, 'import'])
            ->middleware('permission:vehicles.import')
            ->name('vehicles.import');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
            ->middleware('permission:vehicles.view')
            ->name('vehicles.show');
        Route::patch('/vehicles/{vehicle}', [VehicleController::class, 'update'])
            ->middleware('permission:vehicles.update')
            ->name('vehicles.update');
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])
            ->middleware('permission:vehicles.delete')
            ->name('vehicles.destroy');
        Route::post('/vehicles/{vehicle}/command', [VehicleController::class, 'sendCommand'])
            ->middleware('permission:vehicles.send_command')
            ->name('vehicles.command');
        Route::get('/vehicles/{vehicle}/trips/{trip}/playback', [PlaybackController::class, 'show'])
            ->middleware('permission:playback.view')
            ->name('vehicles.trips.playback');

        // Vehicle Documents
        Route::post('/vehicles/{vehicle}/documents', [VehicleDocumentController::class, 'store'])
            ->middleware('permission:documents.create')
            ->name('vehicles.documents.store');

        // Live Tracking & Geofences
        Route::get('/live-tracking', [LiveTrackingController::class, 'index'])
            ->middleware('permission:live_tracking.view')
            ->name('live-tracking.index');
        Route::get('/live-tracking/positions', [LiveTrackingController::class, 'positions'])
            ->middleware('permission:live_tracking.view')
            ->name('live-tracking.positions');

        Route::get('/geofences', [GeofenceController::class, 'index'])
            ->middleware('permission:geofences.view')
            ->name('geofences.index');
        Route::post('/geofences', [GeofenceController::class, 'store'])
            ->middleware('permission:geofences.create')
            ->name('geofences.store');
        Route::patch('/geofences/{geofence}', [GeofenceController::class, 'update'])
            ->middleware('permission:geofences.update')
            ->name('geofences.update');
        Route::delete('/geofences/{geofence}', [GeofenceController::class, 'destroy'])
            ->middleware('permission:geofences.delete')
            ->name('geofences.destroy');

        // Company Staff & Driver Scorecards
        Route::get('/drivers', [DriverController::class, 'index'])
            ->middleware('permission:staff.view')
            ->name('drivers.index');
        Route::post('/drivers', [DriverController::class, 'store'])
            ->middleware('permission:staff.create')
            ->name('drivers.store');
        Route::patch('/drivers/{driver}', [DriverController::class, 'update'])
            ->middleware('permission:staff.update')
            ->name('drivers.update');
        Route::delete('/drivers/{driver}', [DriverController::class, 'destroy'])
            ->middleware('permission:staff.delete')
            ->name('drivers.destroy');

        Route::get('/drivers-scorecard', [DriverScorecardController::class, 'index'])
            ->middleware('permission:scorecards.view')
            ->name('drivers.scorecards.index');
        Route::get('/drivers/{driver}/scorecards', [DriverScorecardController::class, 'show'])
            ->middleware('permission:scorecards.view')
            ->name('drivers.scorecards.show');

        // Maintenance
        Route::get('/maintenance', [MaintenanceController::class, 'index'])
            ->middleware('permission:maintenance.view')
            ->name('maintenance.index');
        Route::post('/vehicles/{vehicle}/maintenance-schedules', [MaintenanceController::class, 'storeSchedule'])
            ->middleware('permission:maintenance.manage_schedules')
            ->name('company.vehicles.maintenance-schedules.store');
        Route::patch('/vehicles/{vehicle}/maintenance-schedules/{schedule}', [MaintenanceController::class, 'updateSchedule'])
            ->middleware('permission:maintenance.manage_schedules')
            ->name('company.vehicles.maintenance-schedules.update');
        Route::post('/vehicles/{vehicle}/maintenance-records', [MaintenanceController::class, 'storeRecord'])
            ->middleware('permission:maintenance.log_service')
            ->name('company.vehicles.maintenance-records.store');

        // Fuel & Expenses
        Route::get('/fuel', [FuelController::class, 'index'])
            ->middleware('permission:fuel.view')
            ->name('fuel.index');
        Route::post('/fuel', [FuelController::class, 'store'])
            ->middleware('permission:fuel.create')
            ->name('fuel.store');
        Route::delete('/fuel/{fuelEntry}', [FuelController::class, 'destroy'])
            ->middleware('permission:fuel.delete')
            ->name('fuel.destroy');

        Route::get('/expenses', [ExpenseController::class, 'index'])
            ->middleware('permission:expenses.view')
            ->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])
            ->middleware('permission:expenses.create')
            ->name('expenses.store');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])
            ->middleware('permission:expenses.delete')
            ->name('expenses.destroy');

        // Alarms & Issues
        Route::get('/alarms', [AlarmController::class, 'index'])
            ->middleware('permission:alarms.view')
            ->name('alarms.index');
        Route::patch('/alarms/{fault}/clear', [AlarmController::class, 'clear'])
            ->middleware('permission:alarms.acknowledge')
            ->name('alarms.clear');
        Route::get('/issues', [IssueController::class, 'index'])
            ->middleware('permission:alarms.view')
            ->name('issues.index');

        // Reports
        Route::get('/reports', [ReportController::class, 'index'])
            ->middleware('permission:reports.view')
            ->name('reports.index');
        Route::get('/reports/{type}.{format}', [ReportController::class, 'download'])
            ->whereIn('format', ['pdf', 'csv'])
            ->middleware('permission:reports.export')
            ->name('reports.download');

        // Settings, Roles & System Audit Logs
        Route::get('/settings', [SettingsController::class, 'edit'])
            ->middleware('permission:company_settings.manage')
            ->name('settings.edit');
        Route::patch('/settings', [SettingsController::class, 'update'])
            ->middleware('permission:company_settings.manage')
            ->name('settings.update');

        Route::get('/system-logs', [SystemLogController::class, 'index'])
            ->middleware('permission:system_logs.view')
            ->name('system-logs.index');
        Route::get('/system-logs/export', [SystemLogController::class, 'export'])
            ->middleware('permission:system_logs.view')
            ->name('system-logs.export');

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
    });

    require __DIR__.'/company-workshop.php';
});