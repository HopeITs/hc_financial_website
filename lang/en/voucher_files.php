<?php

return [
    'attachments_hint' => 'Invoices, receipts, payslips and signed papers kept with this voucher. PDF, JPG or PNG, up to 5 MB each, ten at a time.',
    'add' => 'Attach files',
    'choose' => 'Choose files',
    'save' => 'Attach',
    'open' => 'Open',
    'remove' => 'Remove',
    'remove_confirm' => 'Take this file off the voucher?',
    'attached' => '{1} 1 file attached.|[2,*] :count files attached.',
    'removed' => ':name is taken off the voucher.',
    'sources_title' => 'Documents of the operation',
    'sources_hint' => 'The papers of the operation this voucher records, found from it: nothing to attach by hand.',
    'sources' => [
        'payroll_payslips' => 'Payslips · payroll :project :month',
        'payroll_summary' => 'Payroll summary · :project :month',
        'purchase_form' => ':form · :number',
        'supplier_quote' => 'Quote of :supplier',
        'micro_form' => ':form · :beneficiary',
        'micro_invoice' => 'Invoice :number · :merchant',
        'request' => 'Request #:number',
        'request_quote' => 'Request quote · :name',
        'agreement' => 'Agreement :number · :title',
        'asset_movement' => 'Asset note · :kind',
    ],
];
