<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('repair_orders', 'closed_by')) {
                $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('repair_orders', 'tst_lines')) {
                $table->json('tst_lines')->nullable()->after('labor_lines');
            }
            if (! Schema::hasColumn('repair_orders', 'petite_fourniture_amount')) {
                $table->unsignedBigInteger('petite_fourniture_amount')->default(0)->after('subtotal_ht');
            }
        });

        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'label')) {
                $table->text('label')->nullable()->after('quote_number');
            }
        });

        Schema::table('quote_items', function (Blueprint $table) {
            if (! Schema::hasColumn('quote_items', 'availability_status')) {
                $table->string('availability_status', 10)->nullable()->after('urgency');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'label')) {
                $table->text('label')->nullable()->after('invoice_number');
            }
            if (! Schema::hasColumn('invoices', 'credit_note_reason')) {
                $table->text('credit_note_reason')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            foreach (['closed_by', 'closed_at', 'tst_lines', 'petite_fourniture_amount'] as $col) {
                if (Schema::hasColumn('repair_orders', $col)) {
                    if ($col === 'closed_by') {
                        $table->dropConstrainedForeignId('closed_by');
                    } else {
                        $table->dropColumn($col);
                    }
                }
            }
        });

        Schema::table('quotes', function (Blueprint $table) {
            if (Schema::hasColumn('quotes', 'label')) {
                $table->dropColumn('label');
            }
        });

        Schema::table('quote_items', function (Blueprint $table) {
            if (Schema::hasColumn('quote_items', 'availability_status')) {
                $table->dropColumn('availability_status');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            foreach (['label', 'credit_note_reason'] as $col) {
                if (Schema::hasColumn('invoices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
