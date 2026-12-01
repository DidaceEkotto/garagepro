<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('tenants', 'phone_verification_deadline')) {
                $table->timestamp('phone_verification_deadline')->nullable()->after('phone_verified_at');
            }
        });

        // Ne pas bloquer rétroactivement les comptes déjà créés avant cette mise à jour
        DB::table('tenants')
            ->whereNull('phone_verified_at')
            ->whereNull('phone_verification_deadline')
            ->update(['phone_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('tenants', 'phone_verified_at')) {
                $cols[] = 'phone_verified_at';
            }
            if (Schema::hasColumn('tenants', 'phone_verification_deadline')) {
                $cols[] = 'phone_verification_deadline';
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
