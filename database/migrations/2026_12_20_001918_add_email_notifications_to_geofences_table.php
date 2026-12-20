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
            //
            if (! Schema::hasColumn('geofences', 'notify_email')) {
                $table->boolean('notify_email')->default(false)->after('alarm_on_breach');
            }

            if (! Schema::hasColumn('geofences', 'notification_emails')) {
                $table->json('notification_emails')->nullable()->after('notify_email');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('geofences', function (Blueprint $table) {
            //
            $columns = array_values(array_filter(
                ['notify_email', 'notification_emails'],
                fn (string $col) => Schema::hasColumn('geofences', $col),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
