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
        Schema::create('vehicle_fuel_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 20); // ignition_on | ignition_off
            $table->decimal('fuel_litres', 8, 2)->nullable();
            $table->unsignedTinyInteger('fuel_percent')->nullable();
            $table->decimal('odometer_km', 10, 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('source', 20)->default('telemetry'); // telemetry | backfill
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(
                ['vehicle_id', 'event_type', 'recorded_at'],
                'fuel_snapshots_vehicle_event_time_unique'
            );
            $table->index(
                ['vehicle_id', 'recorded_at'],
                'fuel_snapshots_vehicle_time_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicle_fuel_snapshots');
    }
};
