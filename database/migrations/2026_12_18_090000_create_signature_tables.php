<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Electronic signatures (finance request of 2026-12-18): each person's own signature, kept encrypted and used only with
 * their PIN, and every paper they signed with it.
 *
 * - `web_user_signatures`: one row per person: the signature image (encrypted with the application key) and the hash of
 *   the PIN that unlocks it.
 * - `web_signatures`: one row per signature put on a paper: who signed, which paper (`document_type`, `document_id`),
 *   in which box (`role`: prepared, approved...), when, a short code printed beside it to check it, and a keyed digest
 *   of all of it, so a row changed by hand no longer checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('web_user_signatures')) {
            Schema::create('web_user_signatures', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->text('image');
                $table->string('pin_hash');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('web_signatures')) {
            Schema::create('web_signatures', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->string('document_type', 30);
                $table->string('document_id', 40);
                $table->string('role', 30);
                $table->string('code', 16)->unique();
                $table->string('digest', 64);
                $table->timestamp('signed_at');
                $table->timestamps();

                $table->unique(['document_type', 'document_id', 'role']);
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_signatures');
        Schema::dropIfExists('web_user_signatures');
    }
};
