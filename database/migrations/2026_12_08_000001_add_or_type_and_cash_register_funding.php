<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'order_type')) {
                $table->string('order_type', 20)->default('atelier')->after('order_number');
            }
        });

        Schema::table('cash_register_closures', function (Blueprint $table) {
            if (! Schema::hasColumn('cash_register_closures', 'added_funds')) {
                $table->unsignedBigInteger('added_funds')->default(0)->after('opening_float');
            }
            if (! Schema::hasColumn('cash_register_closures', 'added_funds_origin')) {
                $table->string('added_funds_origin', 255)->nullable()->after('added_funds');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (Schema::hasColumn('repair_orders', 'order_type')) {
                $table->dropColumn('order_type');
            }
        });

        Schema::table('cash_register_closures', function (Blueprint $table) {
            foreach (['added_funds', 'added_funds_origin'] as $col) {
                if (Schema::hasColumn('cash_register_closures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
