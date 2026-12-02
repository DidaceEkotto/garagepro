<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            if (! Schema::hasColumn('marketplace_products', 'listing_type')) {
                $table->string('listing_type', 20)->default('part')->index()->after('sub_category_id');
            }
            if (! Schema::hasColumn('marketplace_products', 'vehicle_specs')) {
                $table->json('vehicle_specs')->nullable()->after('vehicle_year_to');
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('marketplace_products', 'listing_type')) {
                $table->dropIndex(['listing_type']);
                $cols[] = 'listing_type';
            }
            if (Schema::hasColumn('marketplace_products', 'vehicle_specs')) {
                $cols[] = 'vehicle_specs';
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
