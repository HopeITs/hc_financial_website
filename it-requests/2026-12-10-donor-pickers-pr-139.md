# IT request: Review and merge PR #139 (donor pickers use the donors list)

| | |
|---|---|
| Requested by | Shadi Makdessi (finance) |
| Department | finance |
| Date | 2026-12-10 |
| Website / page | Financial website: operational reports (donor filter), project editor |
| Branch | claude/project-thread-wbrnjy |
| Status | Waiting for IT |

## 1. What is wanted (plain language)

The donor filter of the operational reports still took donor names from the Income accounts of the chart, so it only showed "4001 Grant revenue". Older donor names already on entries (for example "ACN") could not be chosen. PR #139 makes the donor pickers use the donors list (Funding > Donors) and keeps the older names that are already in use.

Pull request: https://github.com/HopeITs/hc_financial_website/pull/139

## 2. What changed

- `app/Models/Donor.php`: new `Donor::choices()`. It lists the active donors (by English name) plus any donor name already in use.
- `app/Models/GlAccount.php`: `donorNames()` removed, nothing uses it any more.
- `app/Livewire/OperationalReport.php` and its view: the donor filter uses `Donor::choices()` with the donor names found on entry lines.
- `app/Livewire/ProjectEditor.php`: same fix. Note: this component has no route and no view today (projects are created from agreements), so it is only fixed for when it is used again. Tell us if it should be deleted instead.
- `tests/Feature/Ledger/OperationalReportsTest.php`: one new test.

No database change, no migration, no route or permission change.

## 3. What IT needs to do

1. Review PR #139 (it changes existing backend files, so it needs your approval).
2. Run the tests. They could **not** be run in the cloud session (no vendor / PHP 8.5 there):
   `php artisan test --compact tests/Feature/Ledger/OperationalReportsTest.php`
   then the full suite: `php artisan test --compact`
3. If they pass, merge. Rollback: revert the PR.

## 4. Separate, urgent: payroll key

The payroll (Hub salary) key was exposed earlier. Please rotate it and put the new value in `.env` on the server. This is not part of PR #139.

## IT answers

| | |
|---|---|
| Decision | Approved / Approved with changes / Rejected |
| Answered by | |
| Date | |
| Implemented by | |
| Pull request | #139 |
