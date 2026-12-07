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
        Schema::create('trackers', function (Blueprint $table) {
            $table->id();
            $table->string('imei', 32)->unique();
            $table->string('serial_number', 64)->nullable()->index();
            $table->string('model', 64);
            $table->string('protocol', 32)->nullable()->default('teltonika');
            $table->string('sim_number', 32)->nullable()->index();
            $table->string('sim_iccid', 32)->nullable();
            $table->string('sim_provider', 32)->nullable()->default('MTN');
            $table->string('firmware_version', 64)->nullable();
            $table->string('status', 24)->default('in_stock')->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('agent_id')->nullable()->index();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('traccar_device_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trackers');
    }
};
