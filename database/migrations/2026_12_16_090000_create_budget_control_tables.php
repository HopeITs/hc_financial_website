<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budget control, phase 1 (finance decisions of 2026-11-16 and 2026-12-16):
 *
 * - `gl_voucher_budget_decisions`: the Financial Manager's written decision on a pending voucher that goes over a
 *   budget line, or spends on an agreement's project with no budget line. Approval waits for it. A spend outside the
 *   budget either stays on the agreement or moves to CHC's own funds (CORE).
 * - `gl_budget_versions` and `gl_budget_version_lines`: a saved copy of an agreement's budget (the original, then each
 *   revision) with its reason and the donor's approval, approved by the Financial Manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gl_voucher_budget_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_id', 20);
            $table->string('kind', 16);
            $table->string('budget_line_key')->nullable();
            $table->string('project_code', 16)->nullable();
            $table->string('account_code', 4)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3);
            $table->string('decision', 16);
            $table->text('reason');
            $table->unsignedBigInteger('decided_by');
            $table->timestamps();

            $table->index('voucher_id');
        });

        Schema::create('gl_budget_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('gl_contracts')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->text('reason')->nullable();
            $table->string('approval_file_path')->nullable();
            $table->string('approval_file_name')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['contract_id', 'number']);
        });

        Schema::create('gl_budget_version_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('gl_budget_versions')->cascadeOnDelete();
            $table->string('budget_line_key');
            $table->string('project_code', 16);
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('account_code', 4);
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3);

            $table->index(['version_id', 'budget_line_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_budget_version_lines');
        Schema::dropIfExists('gl_budget_versions');
        Schema::dropIfExists('gl_voucher_budget_decisions');
    }
};
