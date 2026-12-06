<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_orders', 'supplier_name')) {
                $table->string('supplier_name', 160)->nullable()->after('supplier_id');
            }
            if (! Schema::hasColumn('purchase_orders', 'supplier_contact')) {
                $table->string('supplier_contact', 120)->nullable()->after('supplier_name');
            }
            $table->foreignId('supplier_id')->nullable()->change();
        });

        Schema::table('vehicle_inspections', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            foreach (['supplier_name', 'supplier_contact'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
