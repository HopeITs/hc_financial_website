<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Models\User;
use App\Services\Payroll\Payrolls;
use App\Services\Signatures\Signatures;
use App\Services\Signatures\SignedPapers;
use App\Support\AmountInWords;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * A payroll's papers, on the organisation's letterhead (finance request of 2026-11-24): the payroll summary of the
 * month, and the payslips, one page per employee, like the payslip template. The route's `screen` middleware checks
 * that the person may view payrolls.
 */
class PayrollPrintController extends Controller
{
    public const FORMS = ['summary', 'payslips'];

    public function __invoke(Request $request, int $payroll, string $form, Payrolls $payrolls, AmountInWords $words): View
    {
        abort_unless(in_array($form, self::FORMS, true), 404);
        $found = Payroll::query()->with(['lines', 'project'])->findOrFail($payroll);
        $totals = $payrolls->totals($found);

        // One employee's payslip on its own (`?employee=68`, finance request of 2026-12-18); the summary stays whole.
        $employee = $request->query('employee');
        if ($form === 'payslips' && is_string($employee) && ctype_digit($employee)) {
            $lines = $found->lines->where('employee_id', (int) $employee)->values();
            abort_if($lines->isEmpty(), 404);
            $found->setRelation('lines', $lines);
        }

        return view('payroll.print', [
            'payroll' => $found,
            'form' => $form,
            'totals' => $totals,
            'words' => fn (string $amount): string => $words->english($amount, $found->pay_currency),
            'preparer' => User::query()->find($found->prepared_by)?->name ?? '',
            // The accountant's signature on the payroll stands on its summary and on each payslip (2026-12-22).
            'signed' => app(Signatures::class)->forDocument(SignedPapers::PAYROLL, (string) $found->id),
        ]);
    }
}
