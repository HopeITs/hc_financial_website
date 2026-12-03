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
        // The day's work: requests, purchases, advances, recurring payments and project revenues. Their page and the
        // approvals waiting for the person are reached from the home page and the top bar.
        'operations' => ['inbox', 'operations', 'requests', 'purchases', 'advance', 'recurring', 'revenues'],
        // The staff and their pay: the register of staff and contracts is the payroll's second tab.
        'people' => ['payroll', 'salaries'],
        // The treasury's daily and monthly work; "My till" first, the cashier's day in one page.
        'treasury' => ['mytill', 'treasury', 'tills', 'transfers', 'alloc', 'monthend'],
        'funding' => ['donors', 'contracts', 'rdonor'],
        // Micro projects in one place; their own page is reached from its files.
        'micro' => ['microhome', 'microfiles', 'payments', 'loanfunds', 'loans'],
        // The accounting: the vouchers, the manual entry and Excel, the chart of accounts, the opening balances and
        // the warehouses and fixed assets. The payment and receipt vouchers are made by the operations (hidden).
        'entries' => ['vouchers', 'journal', 'multi', 'chart', 'opening', 'assets', 'approval', 'single', 'receipt'],
        // The reports, in the parts of `sections` below; "All reports" is a link at their end.
        'reports' => ['reports', 'tb', 'statements', 'statement', 'rbalances', 'rdonorfin', 'rexp', 'rrev', 'recon', 'uncomp', 'xreserve', 'advances', 'rfixed', 'rattach', 'rcash', 'mapprovals'],
        'settings' => ['users', 'projects', 'currency', 'cities', 'programs', 'auditlog', 'employees', 'log'],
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
        'reports' => 'reports',
        'payroll' => 'operations/payroll',

        'donors' => 'funding/donors',
        'contracts' => 'funding/agreements',
        'rdonor' => 'funding/donor-report',

        'single' => 'entries/payment',
        'receipt' => 'entries/receipt',
        'journal' => 'entries/journal',
        'advance' => 'entries/advances',
        'multi' => 'entries/multi',
        'microhome' => 'micro-projects',
        'microfiles' => 'entries/micro-files',
        'payments' => 'entries/micro-loans',
        'loanfunds' => 'entries/instalment-funds',
        'vouchers' => 'entries/vouchers',
        'approval' => 'entries/approval',
        'requests' => 'entries/requests',
        'purchases' => 'entries/purchases',
        'salaries' => 'entries/salaries',

        'mytill' => 'treasury/my-till',
        'tills' => 'treasury/daily-count',
        'monthend' => 'treasury/month-end',
        'opening' => 'treasury/opening-balances',
        'treasury' => 'treasury/position',
        'alloc' => 'treasury/exchange-rates',
        'transfers' => 'treasury/transfers',
        'currency' => 'treasury/currencies',

        'rbalances' => 'reports/balances',
        'rexp' => 'reports/expenses',
        'rdonorfin' => 'reports/donor-financial',
        'rcash' => 'reports/cash-balances',
        'rrev' => 'reports/revenue',
        'rfixed' => 'reports/fixed-assets',
        'rattach' => 'reports/attachments',
        'tb' => 'reports/trial-balance',
        'statement' => 'reports/account-statement',
        'statements' => 'reports/financial-statements',
        'recon' => 'reports/hawala-reconciliation',
        'mapprovals' => 'reports/monthly-approvals',
        'uncomp' => 'reports/uncompensated-cash',
        'xreserve' => 'reports/exchange-difference-reserve',
        'advances' => 'reports/open-advances',
        'loans' => 'reports/loan-collection',

        'chart' => 'chart',
        'users' => 'settings/users',
        'cities' => 'settings/cities',
        'programs' => 'settings/programs',
        'projects' => 'settings/projects',
        'employees' => 'settings/employees',
        'log' => 'settings/log',
        'auditlog' => 'settings/audit-log',
    ],

    /*
     * Screens that keep their address and permission but are not in the menu (finance decisions of 2026-11-24/25):
     * the payment and receipt vouchers, made by the operations and the manual entry; the vouchers waiting for approval,
     * a tab of the vouchers; the salary split, a tab of the payroll; and screens another one covers: the old staff list
     * and log (the payroll's staff, the audit log), the cash balances (the liquidity position), the open advances (the
     * advances screen) and the old program's monthly approvals. The open advances came back on 2026-11-26 (role review):
     * the project manager follows their projects' advances there.
     */
    'hidden' => ['inbox', 'operations', 'microhome', 'reports', 'single', 'receipt', 'approval', 'employees', 'log', 'rcash', 'mapprovals'],

    /*
     * Hidden screens another one fully covers (2026-11-26): they leave the users' permission list, so nobody is given
     * them any more. The payment and receipt vouchers, the approval and the salary split stay there: they still decide
     * who pays, receives, approves and splits salaries.
     */
    'retired' => ['employees', 'log', 'rcash', 'mapprovals'],

];
