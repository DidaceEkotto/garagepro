<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roadside_sos_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('roadside_sos_requests', 'responder_latitude')) {
                $table->decimal('responder_latitude', 10, 7)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'responder_longitude')) {
                $table->decimal('responder_longitude', 10, 7)->nullable()->after('responder_latitude');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'responder_location_updated_at')) {
                $table->timestamp('responder_location_updated_at')->nullable()->after('responder_longitude');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'driver_rating')) {
                $table->unsignedTinyInteger('driver_rating')->nullable()->after('resolved_at');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'driver_review_comment')) {
                $table->text('driver_review_comment')->nullable()->after('driver_rating');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('driver_review_comment');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('roadside_sos_requests', 'repair_order_id')) {
                $table->unsignedBigInteger('repair_order_id')->nullable()->after('cancelled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('roadside_sos_requests', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('roadside_sos_requests', 'responder_latitude') ? 'responder_latitude' : null,
                Schema::hasColumn('roadside_sos_requests', 'responder_longitude') ? 'responder_longitude' : null,
                Schema::hasColumn('roadside_sos_requests', 'responder_location_updated_at') ? 'responder_location_updated_at' : null,
                Schema::hasColumn('roadside_sos_requests', 'driver_rating') ? 'driver_rating' : null,
                Schema::hasColumn('roadside_sos_requests', 'driver_review_comment') ? 'driver_review_comment' : null,
                Schema::hasColumn('roadside_sos_requests', 'reviewed_at') ? 'reviewed_at' : null,
                Schema::hasColumn('roadside_sos_requests', 'cancelled_at') ? 'cancelled_at' : null,
                Schema::hasColumn('roadside_sos_requests', 'repair_order_id') ? 'repair_order_id' : null,
            ]));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
