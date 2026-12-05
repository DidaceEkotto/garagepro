<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'billing_code')) {
                $table->string('billing_code', 40)->nullable()->after('name');
                $table->index(['tenant_id', 'billing_code']);
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'billing_code')) {
                $table->string('billing_code', 40)->nullable()->after('customer_id');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'labor_lines')) {
                $table->json('labor_lines')->nullable()->after('customer_complaint');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (Schema::hasColumn('repair_orders', 'labor_lines')) {
                $table->dropColumn('labor_lines');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'billing_code')) {
                $table->dropColumn('billing_code');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'billing_code')) {
                $table->dropColumn('billing_code');
            }
        });
    }
};
