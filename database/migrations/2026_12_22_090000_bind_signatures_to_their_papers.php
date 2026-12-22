<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A signature is bound to what it signed (finance request of 2026-12-22).
 *
 * - `web_signatures.content`: the fingerprint of the paper as it was signed, so a paper changed later no longer carries
 *   the signature. None on the signatures made before this migration.
 * - `web_signatures.image`: the signature as it looked that day, encrypted, so changing one's signature leaves the older
 *   papers as they were.
 * - A box can be signed again after its paper changed, so the one-signature-per-box index goes; the earlier signature
 *   stays, for its printed code to tell that the paper changed since.
 * - The images take a long text: an encrypted picture is larger than a plain text column holds on MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_user_signatures', function (Blueprint $table) {
            $table->longText('image')->change();
        });

        if (! Schema::hasColumn('web_signatures', 'content')) {
            Schema::table('web_signatures', function (Blueprint $table) {
                // Added before the unique index goes, so the box stays indexed throughout.
                $table->index(['document_type', 'document_id'], 'web_signatures_document_index');
            });

            Schema::table('web_signatures', function (Blueprint $table) {
                $table->dropUnique(['document_type', 'document_id', 'role']);
                $table->string('content', 64)->nullable();
                $table->longText('image')->nullable();
            });
        }
    }

    /** The unique index is not put back: a box may hold more than one signature by now, and none is deleted. */
    public function down(): void
    {
        if (Schema::hasColumn('web_signatures', 'content')) {
            Schema::table('web_signatures', function (Blueprint $table) {
                $table->dropIndex('web_signatures_document_index');
                $table->dropColumn(['content', 'image']);
            });
        }
    }
};
