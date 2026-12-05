<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->change();
        });

        Schema::table('parts', function (Blueprint $table) {
            if (! Schema::hasColumn('parts', 'margin_coefficient')) {
                $table->decimal('margin_coefficient', 8, 3)->nullable()->after('purchase_price');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'customer_complaint')) {
                $table->text('customer_complaint')->nullable()->after('priority');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (Schema::hasColumn('repair_orders', 'customer_complaint')) {
                $table->dropColumn('customer_complaint');
            }
        });

        Schema::table('parts', function (Blueprint $table) {
            if (Schema::hasColumn('parts', 'margin_coefficient')) {
                $table->dropColumn('margin_coefficient');
            }
        });
    }
};
