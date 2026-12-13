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
        Schema::table('vehicles', function (Blueprint $table) {
            //
            if (! Schema::hasColumn('vehicles', 'engine_type')) {
                $table->string('engine_type', 20)->default('petrol')->after('category');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            //
            if (Schema::hasColumn('vehicles', 'engine_type')) {
                $table->dropColumn('engine_type');
            }
        });
    }
};
