<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('insurance_claims', 'public_token')) {
                $table->string('public_token', 40)->nullable()->unique()->after('claim_number');
            }
        });

        DB::table('insurance_claims')
            ->whereNull('public_token')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('insurance_claims')
                        ->where('id', $row->id)
                        ->update(['public_token' => Str::random(32)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('insurance_claims', function (Blueprint $table) {
            if (Schema::hasColumn('insurance_claims', 'public_token')) {
                $table->dropUnique(['public_token']);
                $table->dropColumn('public_token');
            }
        });
    }
};
