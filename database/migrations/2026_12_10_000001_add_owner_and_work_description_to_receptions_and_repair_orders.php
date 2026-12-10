<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_receptions', function (Blueprint $table) {
            if (! Schema::hasColumn('vehicle_receptions', 'owner_customer_id')) {
                $table->foreignId('owner_customer_id')->nullable()->after('customer_id')->constrained('customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('vehicle_receptions', 'owner_name')) {
                $table->string('owner_name', 150)->nullable()->after('owner_customer_id');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'owner_customer_id')) {
                $table->foreignId('owner_customer_id')->nullable()->after('customer_id')->constrained('customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('repair_orders', 'owner_name')) {
                $table->string('owner_name', 150)->nullable()->after('owner_customer_id');
            }
            if (! Schema::hasColumn('repair_orders', 'work_description')) {
                $table->text('work_description')->nullable()->after('customer_complaint');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (Schema::hasColumn('repair_orders', 'work_description')) {
                $table->dropColumn('work_description');
            }
            if (Schema::hasColumn('repair_orders', 'owner_name')) {
                $table->dropColumn('owner_name');
            }
            if (Schema::hasColumn('repair_orders', 'owner_customer_id')) {
                $table->dropConstrainedForeignId('owner_customer_id');
            }
        });

        Schema::table('vehicle_receptions', function (Blueprint $table) {
            if (Schema::hasColumn('vehicle_receptions', 'owner_name')) {
                $table->dropColumn('owner_name');
            }
            if (Schema::hasColumn('vehicle_receptions', 'owner_customer_id')) {
                $table->dropConstrainedForeignId('owner_customer_id');
            }
        });
    }
};
