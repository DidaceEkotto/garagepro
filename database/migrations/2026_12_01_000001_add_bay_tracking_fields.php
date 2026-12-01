<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('workshop_status', 30)->default('planifie')->after('status');
            $table->timestamp('mechanic_notified_at')->nullable()->after('workshop_status');
            $table->timestamp('mechanic_acknowledged_at')->nullable()->after('mechanic_notified_at');
            $table->timestamp('work_started_at')->nullable()->after('mechanic_acknowledged_at');
            $table->timestamp('work_finished_at')->nullable()->after('work_started_at');
            $table->string('mechanic_note', 255)->nullable()->after('work_finished_at');
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            $table->string('bay_name', 60)->nullable()->after('assigned_mechanic_id');
            $table->timestamp('mechanic_notified_at')->nullable()->after('bay_name');
            $table->timestamp('mechanic_acknowledged_at')->nullable()->after('mechanic_notified_at');
            $table->string('mechanic_note', 255)->nullable()->after('diagnostic_notes');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn([
                'workshop_status',
                'mechanic_notified_at',
                'mechanic_acknowledged_at',
                'work_started_at',
                'work_finished_at',
                'mechanic_note',
            ]);
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            $table->dropColumn([
                'bay_name',
                'mechanic_notified_at',
                'mechanic_acknowledged_at',
                'mechanic_note',
            ]);
        });
    }
};
