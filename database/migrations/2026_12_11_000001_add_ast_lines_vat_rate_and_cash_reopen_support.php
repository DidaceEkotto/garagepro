<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'ast_lines')) {
                $table->json('ast_lines')->nullable()->after('tst_lines');
            }
            if (! Schema::hasColumn('repair_orders', 'vat_rate')) {
                $table->decimal('vat_rate', 5, 2)->nullable()->after('subtotal_ht');
            }
        });

        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'owner_customer_id')) {
                $table->foreignId('owner_customer_id')->nullable()->after('customer_id')->constrained('customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('quotes', 'owner_name')) {
                $table->string('owner_name', 150)->nullable()->after('owner_customer_id');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'owner_name')) {
                $table->string('owner_name', 150)->nullable()->after('billing_code');
            }
        });

        Schema::table('cash_register_closures', function (Blueprint $table) {
            if (! Schema::hasColumn('cash_register_closures', 'reopen_count')) {
                $table->unsignedSmallInteger('reopen_count')->default(0)->after('status');
            }
            if (! Schema::hasColumn('cash_register_closures', 'vacation_history')) {
                $table->json('vacation_history')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_register_closures', function (Blueprint $table) {
            foreach (['vacation_history', 'reopen_count'] as $col) {
                if (Schema::hasColumn('cash_register_closures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'owner_name')) {
                $table->dropColumn('owner_name');
            }
        });

        Schema::table('quotes', function (Blueprint $table) {
            if (Schema::hasColumn('quotes', 'owner_name')) {
                $table->dropColumn('owner_name');
            }
            if (Schema::hasColumn('quotes', 'owner_customer_id')) {
                $table->dropConstrainedForeignId('owner_customer_id');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            foreach (['vat_rate', 'ast_lines'] as $col) {
                if (Schema::hasColumn('repair_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
