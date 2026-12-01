<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'is_ambassador')) {
                $table->boolean('is_ambassador')->default(false)->after('status');
            }
            if (! Schema::hasColumn('tenants', 'ambassador_note')) {
                $table->string('ambassador_note', 255)->nullable()->after('is_ambassador');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('tenants', 'is_ambassador')) {
                $cols[] = 'is_ambassador';
            }
            if (Schema::hasColumn('tenants', 'ambassador_note')) {
                $cols[] = 'ambassador_note';
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
