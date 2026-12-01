<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
       Schema::table('geofences', function (Blueprint $table) {
            $table->string('rule_type', 20)->default('authorized')->after('color'); // authorized | restricted | monitor
            $table->boolean('alert_on_enter')->default(true)->after('rule_type');
            $table->boolean('alert_on_exit')->default(true)->after('alert_on_enter');
            $table->boolean('alarm_on_breach')->default(true)->after('alert_on_exit');
            $table->boolean('is_active')->default(true)->after('alarm_on_breach');
        });

        Schema::table('vehicle_geofences', function (Blueprint $table) {
            $table->string('rule_type', 20)->nullable()->after('geofence_id'); // null = inherit geofence default
            $table->boolean('alert_on_enter')->nullable()->after('rule_type');
            $table->boolean('alert_on_exit')->nullable()->after('alert_on_enter');
            $table->boolean('alarm_on_breach')->nullable()->after('alert_on_exit');
        });

        Schema::table('vehicle_alarms', function (Blueprint $table) {
            $table->foreignId('geofence_id')
                ->nullable()
                ->after('vehicle_id')
                ->constrained('geofences')
                ->nullOnDelete();

            $table->index(['vehicle_id', 'alarm_type', 'gps_time'], 'vehicle_alarms_veh_type_time_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vehicle_alarms', function (Blueprint $table) {
            $table->dropIndex('vehicle_alarms_veh_type_time_idx');
            $table->dropConstrainedForeignId('geofence_id');
        });

        Schema::table('vehicle_geofences', function (Blueprint $table) {
            $table->dropColumn(['rule_type', 'alert_on_enter', 'alert_on_exit', 'alarm_on_breach']);
        });

        Schema::table('geofences', function (Blueprint $table) {
            $table->dropColumn(['rule_type', 'alert_on_enter', 'alert_on_exit', 'alarm_on_breach', 'is_active']);
        });
    }
};
