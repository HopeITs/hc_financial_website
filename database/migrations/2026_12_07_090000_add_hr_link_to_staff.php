<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The link of the staff register with HC HR (finance request of 2026-12-02): each employee kept in step with their
 * record and current contract in HR.
 * - `hr_employee_id`, `hr_contract_id`: the employee and the contract in HR this row follows (null: entered here);
 * - `contract_starts_on`, `contract_ends_on`: the contract's dates;
 * - `pay_basis`: what the contract's salary is for (month, hour or session); only a monthly salary becomes the pay;
 * - `hr_synced_at`: when HR was last read for this row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_staff', function (Blueprint $table) {
            $table->unsignedBigInteger('hr_employee_id')->nullable()->unique()->after('employee_id');
            $table->unsignedBigInteger('hr_contract_id')->nullable()->after('hr_employee_id');
            $table->date('contract_starts_on')->nullable()->after('currency');
            $table->date('contract_ends_on')->nullable()->after('contract_starts_on');
            $table->string('pay_basis', 8)->nullable()->after('contract_ends_on');
            $table->timestamp('hr_synced_at')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('gl_staff', function (Blueprint $table) {
            $table->dropUnique(['hr_employee_id']);
            $table->dropColumn(['hr_employee_id', 'hr_contract_id', 'contract_starts_on', 'contract_ends_on', 'pay_basis', 'hr_synced_at']);
        });
    }
};
