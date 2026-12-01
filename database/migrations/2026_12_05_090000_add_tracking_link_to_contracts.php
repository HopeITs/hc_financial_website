<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The link of an agreement to its funding agreement in HC Tracking (finance request of 2026-12-01):
 * `gl_contracts.tracking_agreement_id` is the id of the row in Tracking's `donor_proposal` table. Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gl_contracts') && ! Schema::hasColumn('gl_contracts', 'tracking_agreement_id')) {
            Schema::table('gl_contracts', fn (Blueprint $table) => $table->unsignedBigInteger('tracking_agreement_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gl_contracts', 'tracking_agreement_id')) {
            Schema::table('gl_contracts', function (Blueprint $table) {
                $table->dropIndex(['tracking_agreement_id']);
                $table->dropColumn('tracking_agreement_id');
            });
        }
    }
};
