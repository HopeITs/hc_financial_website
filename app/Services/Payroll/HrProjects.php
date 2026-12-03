<?php

namespace App\Services\Payroll;

use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\HrProjectLink;
use App\Models\StaffMember;
use App\Services\Contracts\TrackingAgreements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * The finance project of a place of HC HR, a program in a city (and a center), for the payroll of the employees whose
 * position is there (finance request of 2026-12-02). First a link chosen by hand (gl_hr_project_links: the center's
 * own, else the one for any center). Else HC Tracking: its agreements' locations name HR's programs, cities and
 * centers, and each agreement linked here (gl_contracts.tracking_agreement_id) has its projects; the projects of
 * those agreements in that city are the answer. One project is taken by itself; several are offered to choose from.
 */
class HrProjects
{
    /** @var array<int, list<string>>|null HR city id => its names, in plain letters */
    private ?array $cityNames = null;

    /** @var array<string, array{codes: list<string>, via: string|null}> */
    private array $found = [];

    public function __construct(private TrackingAgreements $tracking) {}

    /** Forgets what was found, after a link changed. */
    public function forget(): void
    {
        $this->found = [];
    }

    /**
     * Links a place of HR to a project by hand ('' removes the link), and puts on it at once the employees there whose
     * project follows HR. Returns how many employees it moved.
     */
    public function link(int $program, int $city, ?int $center, string $project, ?int $by): int
    {
        $place = ['hr_program_id' => $program, 'hr_city_id' => $city, 'hr_center_id' => $center];
        $existing = HrProjectLink::query()->where('hr_program_id', $program)->where('hr_city_id', $city)
            ->when($center === null, fn ($query) => $query->whereNull('hr_center_id'), fn ($query) => $query->where('hr_center_id', $center));

        if ($project === '') {
            $existing->delete();
            $this->forget();

            return 0;
        }

        $link = $existing->first() ?? new HrProjectLink($place);
        $link->fill(['project_code' => $project, 'created_by' => $by])->save();
        $this->forget();

        return StaffMember::query()->where($place)
            ->where(fn ($query) => $query->where('project_code', '')->orWhereIn('project_source', [StaffMember::SOURCE_LINK, StaffMember::SOURCE_TRACKING]))
            ->update(['project_code' => $project, 'project_source' => StaffMember::SOURCE_LINK, 'project_options' => null, 'project_review' => false]);
    }

    /**
     * The places of HR where the employees on the register work, each with how many there are, the link chosen for it
     * and what HC Tracking gives it.
     *
     * @return list<array{key: string, program: int, city: int, center: int|null, people: int, linked: string, found: list<string>, via: string|null}>
     */
    public function places(): array
    {
        $links = HrProjectLink::query()->get()->keyBy(fn (HrProjectLink $link): string => $link->hr_program_id.'|'.$link->hr_city_id.'|'.$link->hr_center_id);

        return StaffMember::query()->whereNotNull('hr_employee_id')->whereNotNull('hr_program_id')->whereNotNull('hr_city_id')->where('active', true)
            ->get(['hr_program_id', 'hr_city_id', 'hr_center_id'])
            ->groupBy(fn (StaffMember $member): string => $member->hr_program_id.'|'.$member->hr_city_id.'|'.$member->hr_center_id)
            ->map(function ($people, string $key) use ($links): array {
                [$program, $city, $center] = explode('|', $key);
                $center = $center === '' ? null : (int) $center;
                $tracking = $this->fromTracking((int) $program, (int) $city, $center);

                return [
                    'key' => $key, 'program' => (int) $program, 'city' => (int) $city, 'center' => $center, 'people' => $people->count(),
                    'linked' => (string) $links->get($key)?->project_code, 'found' => $tracking, 'via' => $tracking === [] ? null : 'tracking',
                ];
            })
            ->sortByDesc('people')->values()->all();
    }

    /**
     * @return array{codes: list<string>, via: string|null} the projects of the place, and how they were found
     */
    public function resolve(?int $program, ?int $city, ?int $center): array
    {
        if ($program === null || $city === null) {
            return ['codes' => [], 'via' => null];
        }

        return $this->found["{$program}|{$city}|{$center}"] ??= $this->find($program, $city, $center);
    }

    /** @return array{codes: list<string>, via: string|null} */
    private function find(int $program, int $city, ?int $center): array
    {
        if (Schema::hasTable('gl_hr_project_links')) {
            $link = HrProjectLink::query()->where('hr_program_id', $program)->where('hr_city_id', $city)
                ->where(fn ($query) => $query->where('hr_center_id', $center)->orWhereNull('hr_center_id'))
                ->orderByRaw('hr_center_id is null')->first();

            if ($link !== null) {
                return ['codes' => [$link->project_code], 'via' => 'link'];
            }
        }

        $codes = $this->fromTracking($program, $city, $center);

        return ['codes' => $codes, 'via' => $codes === [] ? null : 'tracking'];
    }

    /** @return list<string> */
    private function fromTracking(int $program, int $city, ?int $center): array
    {
        if (! Schema::hasColumn('gl_contracts', 'tracking_agreement_id') || ! $this->tracking->isAvailable()) {
            return [];
        }

        try {
            $db = DB::connection('tracking');
            $locations = $db->table('proposal_locations')->where('program_id', $program)->where('city_id', $city)->get(['id', 'proposal_id']);
            if ($locations->isEmpty()) {
                return [];
            }

            // A location with centers is only for those centers; one without any covers the whole city.
            if ($center !== null) {
                $centers = $db->table('proposal_location_centers')->whereIn('proposal_location_id', $locations->pluck('id')->all())->get(['proposal_location_id', 'center_id'])->groupBy('proposal_location_id');
                $locations = $locations->filter(fn (object $location): bool => ! $centers->has($location->id) || $centers->get($location->id)->contains('center_id', $center));
            }

            $agreements = $db->table('donor_proposal')->whereIn('proposal_id', $locations->pluck('proposal_id')->unique()->all())->pluck('id')->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $contracts = Contract::query()->whereIn('tracking_agreement_id', $agreements)->get();
        // An agreement still running is preferred to one that ended.
        $open = $contracts->filter(fn (Contract $contract): bool => $contract->isOpen());
        $contracts = $open->isNotEmpty() ? $open : $contracts;

        // A stopped project is no longer offered (2026-12-03).
        $shares = ContractProject::query()->with('project')->whereIn('contract_id', $contracts->pluck('id')->all())->get()
            ->filter(fn (ContractProject $share): bool => $share->project !== null && ! $share->project->isStopped());
        $names = $this->cityNames()[$city] ?? [];
        $inCity = $shares->filter(fn (ContractProject $share): bool => $share->project !== null && in_array($this->plain((string) $share->project->city), $names, true));
        // An agreement with one project gives it, whatever city the project names.
        $chosen = $inCity->isNotEmpty() ? $inCity : $shares->groupBy('contract_id')->filter(fn ($theirs): bool => $theirs->count() === 1)->flatten();

        return $chosen->pluck('project_code')->unique()->sort()->values()->all();
    }

    /** @return array<int, list<string>> */
    private function cityNames(): array
    {
        if ($this->cityNames !== null) {
            return $this->cityNames;
        }

        try {
            return $this->cityNames = DB::connection(HrStaff::CONNECTION)->table('cities')->get(['id', 'name_en', 'name_ar'])
                ->mapWithKeys(fn (object $city): array => [(int) $city->id => array_values(array_filter([$this->plain((string) $city->name_en), $this->plain((string) $city->name_ar)]))])
                ->all();
        } catch (Throwable $e) {
            report($e);

            return $this->cityNames = [];
        }
    }

    private function plain(string $name): string
    {
        $name = str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $name);

        return Str::of($name)->lower()->squish()->toString();
    }
}
