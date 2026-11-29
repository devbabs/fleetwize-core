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
        Schema::table('system_logs', function (Blueprint $table) {
            //
            $table->string('actor_name')->nullable()->after('user_id');
            $table->string('actor_email')->nullable()->after('actor_name');
            $table->string('actor_role', 64)->nullable()->after('actor_email');

            $table->string('category', 50)->default('general')->after('actor_role');
            $table->string('severity', 20)->default('info')->after('event');

            $table->string('subject_label')->nullable()->after('subject_id');
            $table->json('old_values')->nullable()->after('subject_label');
            $table->json('new_values')->nullable()->after('old_values');

            $table->index(['company_id', 'created_at'], 'sys_logs_company_created_idx');
            $table->index(['company_id', 'category', 'created_at'], 'sys_logs_company_cat_created_idx');
            $table->index(['company_id', 'severity', 'created_at'], 'sys_logs_company_sev_created_idx');
            $table->index(['company_id', 'user_id', 'created_at'], 'sys_logs_company_user_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            //
            $table->dropIndex('sys_logs_company_created_idx');
            $table->dropIndex('sys_logs_company_cat_created_idx');
            $table->dropIndex('sys_logs_company_sev_created_idx');
            $table->dropIndex('sys_logs_company_user_created_idx');

            $table->dropColumn([
                'actor_name',
                'actor_email',
                'actor_role',
                'category',
                'severity',
                'subject_label',
                'old_values',
                'new_values',
            ]);
        });
    }
};
