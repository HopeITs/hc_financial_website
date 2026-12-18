<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One purchasing flow for the centres and the micro projects (finance decision of 2026-12-11).
 *
 * - `gl_purchases.request_id` may be empty: a centre's purchase file is its own request, like a micro-project file. The
 *   approved request is made when its purchase order is approved; files opened before keep theirs.
 * - `gl_purchases.invoice_difference_reason`: the invoice may differ from the order by up to 10 %, with this reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_purchases', function (Blueprint $table) {
            $table->unsignedBigInteger('request_id')->nullable()->change();
            $table->string('invoice_difference_reason')->nullable()->after('invoice_amount');
        });
    }

    public function down(): void
    {
        Schema::table('gl_purchases', function (Blueprint $table) {
            $table->dropColumn('invoice_difference_reason');
        });
    }
};
