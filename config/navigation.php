<?php

/*
|--------------------------------------------------------------------------
| Main navigation
|--------------------------------------------------------------------------
|
| The groups and screens of the main menu, in their order. Each screen is a
| slug; its label is lang `navigation.screens.<slug>` and a group's label is
| `navigation.groups.<group>`. A screen that is not built yet opens the
| placeholder page.
|
| The slug stays the permission key (config/permissions.php). The address a
| person sees is the screen's path below, and its route name is that path
| with dots (`reports/trial-balance` is `reports.trial-balance`). The old
| `screens/<slug>` addresses redirect to it.
|
*/

return [

    /*
     * The side menu's groups, in their order (finance request of 2026-12-02: the menu moved from the top bar to the
     * side, in clearer groups; the chart of accounts' tree stays on its own page). A hidden screen (`hidden` below)
     * keeps its group for its page's title and tab, without a line in the menu.
     */
    'groups' => [
        // The day's work: requests, purchases, advances, recurring payments, project revenues, and the warehouses and
        // fixed assets. Their page and the approvals waiting for the person are reached from the home page and the
        // top bar. Each screen's address is under its group (finance clean-up of 2026-12-18; see `moved`).
        'operations' => ['inbox', 'operations', 'requests', 'purchases', 'advance', 'recurring', 'revenues', 'assets', 'filecenter'],
        // The staff and their pay: the register of staff and contracts and the salary split are the payroll's tabs.
        'people' => ['payroll', 'salaries'],
        // The treasury's daily and monthly work; "My till" first, the cashier's day in one page.
        'treasury' => ['mytill', 'treasury', 'tills', 'transfers', 'alloc', 'monthend'],
        'funding' => ['donors', 'contracts', 'rdonor'],
        // Micro projects in one place; their own page is reached from its files.
        'micro' => ['microhome', 'microfiles', 'payments', 'loanfunds', 'loans'],
        // The accounting: the vouchers, the manual entry and Excel, the chart of accounts and the opening balances. The
        // payment and receipt vouchers are made by the operations (hidden).
        'entries' => ['vouchers', 'journal', 'multi', 'chart', 'opening', 'approval', 'single', 'receipt'],
        // The reports, in the parts of `sections` below; "All reports" is a link at their end.
        'reports' => ['reports', 'tb', 'statements', 'statement', 'rbalances', 'rdonorfin', 'rexp', 'rrev', 'recon', 'uncomp', 'xreserve', 'advances', 'rfixed', 'rattach'],
        'settings' => ['users', 'projects', 'currency', 'cities', 'programs', 'auditlog'],
    ],

    /* The icon of each group in the side menu (and of its line when the menu is folded to a rail). */
    'icons' => [
        'operations' => 'clipboard-document-list',
        'people' => 'user-group',
        'treasury' => 'banknotes',
        'funding' => 'hand-raised',
        'micro' => 'sparkles',
        'entries' => 'book-open',
        'reports' => 'chart-bar',
        'settings' => 'cog-6-tooth',
    ],

    /* The reports in parts, as the side menu shows them. */
    'sections' => [
        'reports' => [
            'statements' => ['tb', 'statements', 'statement', 'rbalances'],
            'donors' => ['rdonorfin', 'rexp', 'rrev'],
            'control' => ['recon', 'uncomp', 'xreserve', 'advances'],
            'other' => ['rfixed', 'rattach'],
        ],
    ],

    'paths' => [
        'operations' => 'operations',
        'inbox' => 'my-approvals',
        'recurring' => 'operations/recurring',
        'revenues' => 'operations/revenues',
        'assets' => 'operations/assets',
        // Every operation's papers in one place, to find and download (2026-12-22).
        'filecenter' => 'operations/files',
        'reports' => 'reports',
        'payroll' => 'people/payroll',

        'donors' => 'funding/donors',
        'contracts' => 'funding/agreements',
        'rdonor' => 'funding/donor-report',

        'single' => 'entries/payment',
        'receipt' => 'entries/receipt',
        'journal' => 'entries/journal',
        'advance' => 'operations/advances',
        'multi' => 'entries/multi',
        'microhome' => 'micro',
        'microfiles' => 'micro/files',
        'payments' => 'micro/loans',
        'loanfunds' => 'micro/instalment-funds',
        'vouchers' => 'entries/vouchers',
        'approval' => 'entries/approval',
        'requests' => 'operations/requests',
        'purchases' => 'operations/purchases',
        'salaries' => 'people/salary-split',

        'mytill' => 'treasury/my-till',
        'tills' => 'treasury/daily-count',
        'monthend' => 'treasury/month-end',
        'opening' => 'entries/opening-balances',
        'treasury' => 'treasury/position',
        'alloc' => 'treasury/exchange-rates',
        'transfers' => 'treasury/transfers',
        'currency' => 'settings/currencies',

        'rbalances' => 'reports/balances',
        'rexp' => 'reports/expenses',
        'rdonorfin' => 'reports/donor-financial',
        'rrev' => 'reports/revenue',
        'rfixed' => 'reports/fixed-assets',
        'rattach' => 'reports/attachments',
        'tb' => 'reports/trial-balance',
        'statement' => 'reports/account-statement',
        'statements' => 'reports/financial-statements',
        'recon' => 'reports/hawala-reconciliation',
        'uncomp' => 'reports/uncompensated-cash',
        'xreserve' => 'reports/exchange-difference-reserve',
        'advances' => 'reports/open-advances',
        'loans' => 'micro/loan-collection',

        'chart' => 'chart',
        'users' => 'settings/users',
        'cities' => 'settings/cities',
        'programs' => 'settings/programs',
        'projects' => 'settings/projects',
        'auditlog' => 'settings/audit-log',
    ],

    /*
     * Screens that keep their address and permission but are not in the menu (finance decisions of 2026-11-24/25):
     * the payment and receipt vouchers, made by the operations and the manual entry; the vouchers waiting for approval,
     * a tab of the vouchers. The old staff list, the old log, the cash balances and the monthly approvals were removed
     * with the clean-up of 2026-12-18 (the payroll's staff, the audit log and the liquidity position cover them), and the
     * old approval screen leads to "Waiting for my approval". The salary split is the payroll's third tab (its own
     * address leads there); its slug stays the permission to set the splits. The old donor report leads to the donor's financial reports.
     */
    'hidden' => ['inbox', 'operations', 'microhome', 'reports', 'single', 'receipt', 'approval', 'salaries', 'rdonor'],

    /*
     * Hidden screens another one fully covers: they leave the users' permission list, so nobody is given them any
     * more. None since the clean-up of 2026-12-18, which removed them. The payment and receipt vouchers and the
     * approval stay in the list: they still decide who pays, receives and approves.
     */
    'retired' => [],


    /*
     * Addresses that moved when each screen's address was put under its menu group (finance clean-up of
     * 2026-12-18): the old address => the screen. They lead to the screen's address, with their query, so bookmarks,
     * the page tabs a browser kept and links in old messages still open.
     */
    'moved' => [
        'entries/requests' => 'requests',
        'entries/purchases' => 'purchases',
        'entries/advances' => 'advance',
        'operations/payroll' => 'payroll',
        'entries/salaries' => 'salaries',
        'micro-projects' => 'microhome',
        'entries/micro-files' => 'microfiles',
        'entries/micro-loans' => 'payments',
        'entries/instalment-funds' => 'loanfunds',
        'reports/loan-collection' => 'loans',
        'treasury/opening-balances' => 'opening',
        'treasury/currencies' => 'currency',
    ],

];
