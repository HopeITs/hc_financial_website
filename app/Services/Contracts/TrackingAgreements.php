<?php

namespace App\Services\Contracts;

use App\Enums\ContractRestriction;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractInstalment;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Ledger\Currencies;
use App\Support\DataLinks;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The link with HC Tracking (finance request of 2026-12-01). Tracking keeps the funding agreements the programs team
 * signs (its `donor_proposal` table, with the proposal, the donor, the instalment schedule and the transfers); this
 * program reads them through the read-only `tracking` connection, never writes there; once HC Hub is set up, through
 * the Hub's, where the same tables are (App\Support\DataLinks).
 *
 * An agreement of Tracking is imported as a draft agreement here, with its instalments, and stays linked by
 * `gl_contracts.tracking_agreement_id`: until it is approved it can be refreshed from Tracking, and its page shows
 * Tracking's transfers beside the receipts.
 */
class TrackingAgreements
{
    public const CONNECTION = 'tracking';

    /** The most agreements listed at once. */
    public const LIMIT = 200;

    private ?bool $reachable = null;

    public function __construct(private readonly Currencies $currencies) {}

    /** Whether the link is set up (the database is named) and Tracking's database answers. */
    public function isAvailable(): bool
    {
        if ($this->reachable !== null) {
            return $this->reachable;
        }

        if ((string) config('database.connections.'.DataLinks::tracking().'.database') === '' || ! Schema::hasColumn('gl_contracts', 'tracking_agreement_id')) {
            return $this->reachable = false;
        }

        try {
            $this->db()->table('donor_proposal')->limit(1)->get(['id']);

            return $this->reachable = true;
        } catch (Throwable $e) {
            report($e);

            return $this->reachable = false;
        }
    }

    /**
     * Tracking's funding agreements, newest first, with the agreement here each one is linked to.
     *
     * @return list<array{id: int, donor: string, title: string, internal_number: string, external_number: string, budget: string, currency: string, starts: string|null, ends: string|null, status: string, instalments: int, contract_id: int|null, contract_number: string|null}>
     */
    public function agreements(string $search = ''): array
    {
        $search = trim($search);
        $rows = $this->base()
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('p.name', 'like', '%'.$search.'%')
                ->orWhere('d.name', 'like', '%'.$search.'%')
                ->orWhere('p.internal_project_number', 'like', '%'.$search.'%')
                ->orWhere('a.external_project_number', 'like', '%'.$search.'%')))
            ->orderByDesc('a.id')
            ->limit(self::LIMIT)
            ->get();

        $counts = $this->db()->table('funding_agreement_installments')
            ->whereIn('funding_agreement_id', $rows->pluck('id')->all())
            ->groupBy('funding_agreement_id')
            ->selectRaw('funding_agreement_id, count(*) as total')
            ->pluck('total', 'funding_agreement_id');

        $linked = Contract::query()->whereIn('tracking_agreement_id', $rows->pluck('id')->all())->get(['id', 'number', 'tracking_agreement_id'])->keyBy('tracking_agreement_id');

        return $rows->map(fn (object $row): array => $this->row($row) + [
            'instalments' => (int) ($counts[$row->id] ?? 0),
            'contract_id' => $linked->get($row->id)?->id,
            'contract_number' => $linked->get($row->id)?->number,
        ])->values()->all();
    }

    /**
     * One agreement of Tracking, with its instalment schedule, or null when Tracking has no such agreement.
     *
     * @return array{id: int, donor: string, title: string, internal_number: string, external_number: string, budget: string, currency: string, starts: string|null, ends: string|null, status: string, schedule: list<array{sequence: int, amount: string, currency: string, due: string}>}|null
     */
    public function agreement(int $id): ?array
    {
        $row = $this->base()->where('a.id', $id)->first();
        if ($row === null) {
            return null;
        }

        $schedule = $this->db()->table('funding_agreement_installments')
            ->where('funding_agreement_id', $id)
            ->orderBy('sequence')
            ->get()
            ->map(fn (object $instalment): array => [
                'sequence' => (int) $instalment->sequence,
                'amount' => $this->money($instalment->amount),
                'currency' => strtoupper((string) $instalment->currency),
                'due' => substr((string) $instalment->scheduled_date, 0, 10),
            ])->all();

        return $this->row($row) + ['schedule' => $schedule];
    }

    /**
     * The transfers Tracking follows for a linked agreement: what was sent, when, and what arrived.
     *
     * @return list<array{scheduled: string|null, sent: string|null, arrived: string|null, received_on: string|null, amount: string, currency: string, received: string|null, received_currency: string, status: string}>
     */
    public function transfers(Contract $contract): array
    {
        if ($contract->tracking_agreement_id === null || ! $this->isAvailable()) {
            return [];
        }

        return $this->db()->table('transfers_tracking')
            ->where('donor_proposal_id', $contract->tracking_agreement_id)
            ->orderBy('scheduled_date')
            ->get()
            ->map(fn (object $transfer): array => [
                'scheduled' => $this->day($transfer->scheduled_date ?? null),
                'sent' => $this->day($transfer->transfer_date ?? null),
                'arrived' => $this->day($transfer->arrival_date ?? null),
                'received_on' => $this->day($transfer->receive_date ?? null),
                'amount' => $this->money($transfer->payment_amount ?? 0),
                'currency' => strtoupper((string) ($transfer->amount_transfered_currency ?? '')),
                'received' => ($transfer->amount_received ?? null) === null ? null : $this->money($transfer->amount_received),
                'received_currency' => strtoupper((string) ($transfer->amount_received_currency ?? '')),
                'status' => (string) ($transfer->ar_status ?? ''),
            ])->all();
    }

    /** The donor here whose English or Arabic name is Tracking's donor name, to propose it. */
    public function matchingDonor(string $name): ?int
    {
        $name = mb_strtolower(trim($name));
        if ($name === '') {
            return null;
        }

        $donor = Donor::query()->active()->get()->first(fn (Donor $donor): bool => in_array($name, [mb_strtolower(trim((string) $donor->name_en)), mb_strtolower(trim((string) $donor->name_ar))], true));

        return $donor?->id;
    }

    /**
     * Imports an agreement of Tracking as a draft agreement here, with its instalments (none for an archive one), and
     * links the project whose code is its internal project number when there is one.
     *
     * @throws ContractException
     */
    public function import(int $trackingId, int $donorId, ?string $fixedRate, bool $archive, User $by): Contract
    {
        $agreement = $this->agreement($trackingId);
        if ($agreement === null) {
            throw new ContractException([__('tracking.not_found')]);
        }

        $existing = Contract::query()->where('tracking_agreement_id', $trackingId)->first();
        if ($existing !== null) {
            throw new ContractException([__('tracking.already_linked', ['number' => $existing->number])]);
        }

        $donor = Donor::query()->active()->find($donorId);
        if ($donor === null) {
            throw new ContractException([__('tracking.choose_donor')]);
        }

        $currency = $agreement['currency'];
        if (! in_array($currency, $this->currencies->codes(), true)) {
            throw new ContractException([__('tracking.bad_currency', ['currency' => $currency])]);
        }

        $rate = $currency === Currencies::BASE ? '1' : str_replace(',', '', trim((string) $fixedRate));
        if (! is_numeric($rate) || (float) $rate <= 0) {
            throw new ContractException([__('tracking.rate_needed', ['currency' => $currency])]);
        }

        if ($agreement['starts'] === null || $agreement['ends'] === null || bccomp($agreement['budget'], '0', 2) <= 0) {
            throw new ContractException([__('tracking.incomplete')]);
        }

        return DB::transaction(function () use ($agreement, $trackingId, $donor, $currency, $rate, $archive, $by): Contract {
            $contract = Contract::query()->create([
                'number' => Contract::nextNumber((int) substr((string) $agreement['starts'], 0, 4)),
                'donor_reference' => $agreement['external_number'] !== '' ? $agreement['external_number'] : null,
                'donor_id' => $donor->id,
                'title' => mb_substr($agreement['title'], 0, 255),
                'starts_on' => $agreement['starts'],
                'ends_on' => $agreement['ends'],
                'currency' => $currency,
                'amount' => $agreement['budget'],
                'fixed_rate' => $rate,
                'restriction' => ContractRestriction::Restricted->value,
                'is_yearly_general' => false,
                ...(Schema::hasColumn('gl_contracts', 'is_archive') ? ['is_archive' => $archive] : []),
                'status' => ContractStatus::Draft->value,
                'notes' => __('tracking.imported_note', ['id' => $trackingId]),
                'created_by' => (int) $by->getKey(),
                'tracking_agreement_id' => $trackingId,
            ]);

            if (! $archive) {
                $this->writeSchedule($contract, $agreement['schedule']);
            }

            $code = ContractProjects::normalCode($agreement['internal_number']);
            if ($code !== '' && GlProject::query()->whereKey($code)->exists()) {
                ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => $code, 'amount' => $agreement['budget']]);
            }

            return $contract;
        });
    }

    /**
     * Links an agreement already entered here to its counterpart in Tracking (or the Hub), without changing anything of
     * it (finance report of 2026-12-04: agreements entered by hand were linked to nothing, so no employee's project could
     * be found through them). Its own amounts, dates and instalments stay as entered here.
     *
     * @throws ContractException
     */
    public function linkExisting(int $trackingId, int $contractId): Contract
    {
        if ($this->agreement($trackingId) === null) {
            throw new ContractException([__('tracking.not_found')]);
        }

        $existing = Contract::query()->where('tracking_agreement_id', $trackingId)->first();
        if ($existing !== null) {
            throw new ContractException([__('tracking.already_linked', ['number' => $existing->number])]);
        }

        $contract = Contract::query()->find($contractId);
        if ($contract === null) {
            throw new ContractException([__('tracking.choose_contract')]);
        }

        if ($contract->tracking_agreement_id !== null) {
            throw new ContractException([__('tracking.contract_linked', ['number' => $contract->number])]);
        }

        $contract->forceFill(['tracking_agreement_id' => $trackingId])->save();

        return $contract;
    }

    /** Undoes a link with Tracking (or the Hub); the agreement here stays as it is. */
    public function unlink(Contract $contract): void
    {
        $contract->forceFill(['tracking_agreement_id' => null])->save();
    }

    /**
     * Takes Tracking's title, reference, dates, amount and instalments again for an agreement not yet approved. The
     * currency stays: a changed currency in Tracking is reported, not copied.
     *
     * @return list<string> what could not be taken
     *
     * @throws ContractException
     */
    public function refresh(Contract $contract): array
    {
        if ($contract->tracking_agreement_id === null) {
            throw new ContractException([__('tracking.not_linked')]);
        }

        if ($contract->isApproved()) {
            throw new ContractException([__('contracts.problem_locked')]);
        }

        $agreement = $this->agreement((int) $contract->tracking_agreement_id);
        if ($agreement === null) {
            throw new ContractException([__('tracking.not_found')]);
        }

        $notes = [];
        if ($agreement['currency'] !== $contract->currency) {
            $notes[] = __('tracking.currency_changed', ['tracking' => $agreement['currency'], 'here' => $contract->currency]);
        }

        DB::transaction(function () use ($contract, $agreement, &$notes): void {
            $contract->update(array_filter([
                'title' => mb_substr($agreement['title'], 0, 255),
                'donor_reference' => $agreement['external_number'] !== '' ? $agreement['external_number'] : null,
                'starts_on' => $agreement['starts'],
                'ends_on' => $agreement['ends'],
                'amount' => $agreement['currency'] === $contract->currency && bccomp($agreement['budget'], '0', 2) > 0 ? $agreement['budget'] : null,
            ], fn ($value): bool => $value !== null));

            if (! $contract->isArchive()) {
                $notes = [...$notes, ...$this->writeSchedule($contract, $agreement['schedule'])];
            }
        });

        return $notes;
    }

    /**
     * Writes Tracking's schedule as the agreement's instalments, by number; an instalment Tracking no longer has is
     * removed unless a receipt is linked to it.
     *
     * @param  list<array{sequence: int, amount: string, currency: string, due: string}>  $schedule
     * @return list<string> the instalments kept although Tracking dropped them
     */
    private function writeSchedule(Contract $contract, array $schedule): array
    {
        $numbers = [];
        foreach ($schedule as $instalment) {
            $numbers[] = $instalment['sequence'];
            ContractInstalment::query()->updateOrCreate(
                ['contract_id' => $contract->id, 'number' => $instalment['sequence']],
                ['due_on' => $instalment['due'], 'amount' => $instalment['amount'], 'is_conditional' => false],
            );
        }

        $kept = [];
        $linked = Schema::hasTable('gl_contract_receipts')
            ? DB::table('gl_contract_receipts')->where('contract_id', $contract->id)->pluck('instalment_id')->map(fn ($id): int => (int) $id)->all()
            : [];

        foreach ($contract->instalments()->whereNotIn('number', $numbers)->get() as $extra) {
            if (in_array($extra->id, $linked, true)) {
                $kept[] = __('tracking.instalment_kept', ['number' => $extra->number]);

                continue;
            }
            $extra->delete();
        }

        return $kept;
    }

    private function base(): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('donor_proposal as a')
            ->join('donors as d', 'd.id', '=', 'a.donor_id')
            ->join('proposals as p', 'p.id', '=', 'a.proposal_id')
            ->select([
                'a.id', 'a.budget', 'a.currency', 'a.external_project_number', 'd.name as donor', 'p.name as title', 'p.internal_project_number',
                'p.status', 'p.planned_date_begin', 'p.planned_date_end', 'p.actual_date_begin', 'p.actual_date_end', 'p.extended_date_end',
            ]);
    }

    /** @return array{id: int, donor: string, title: string, internal_number: string, external_number: string, budget: string, currency: string, starts: string|null, ends: string|null, status: string} */
    private function row(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'donor' => (string) $row->donor,
            'title' => (string) $row->title,
            'internal_number' => (string) ($row->internal_project_number ?? ''),
            'external_number' => (string) ($row->external_project_number ?? ''),
            'budget' => $this->money($row->budget),
            'currency' => strtoupper((string) $row->currency),
            'starts' => $this->day($row->actual_date_begin ?? null) ?? $this->day($row->planned_date_begin ?? null),
            'ends' => $this->day($row->extended_date_end ?? null) ?? $this->day($row->actual_date_end ?? null) ?? $this->day($row->planned_date_end ?? null),
            'status' => (string) ($row->status ?? ''),
        ];
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(DataLinks::tracking());
    }

    private function day(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : substr((string) $value, 0, 10);
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
