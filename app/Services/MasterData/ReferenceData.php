<?php

namespace App\Services\MasterData;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The master-data lists that only show what the Windows program keeps (decision of T38): donors, currencies, cash
 * tills and fiscal bonds. The old cities and denominations lists left on 2026-11-25: the cities are the ledger's own,
 * kept with the chart of accounts, and the daily count does not count notes. The employees (the staff come from the
 * Hub, on the payroll) and the log (the audit log shows it) left with the clean-up of 2026-12-18. They read through
 * the SELECT-only `legacy` connection and never write.
 *
 * Each screen is a query, its columns and the columns a search looks in. A column is [key, label, type], the type being
 * text, code, date, number or yesno.
 */
class ReferenceData
{
    public const PER_PAGE = 25;

    /** @var list<string> */
    public const SLUGS = ['donors', 'currency', 'tills', 'bonds'];

    public function has(string $slug): bool
    {
        return in_array($slug, self::SLUGS, true);
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    public function columns(string $slug): array
    {
        return match ($slug) {
            'donors' => [['name', 'master.col.name', 'text'], ['abbreviation', 'master.col.abbreviation', 'text']],
            'currency' => [['name', 'master.col.name', 'text'], ['local', 'master.col.local', 'yesno'], ['divisor', 'master.col.divisor', 'number']],
            'tills' => [['name', 'master.col.name', 'text'], ['currency', 'master.col.currency', 'text'], ['city', 'master.col.city', 'text']],
            'bonds' => [['name', 'master.col.name', 'text'], ['date', 'master.col.date', 'date'], ['account', 'master.col.account', 'text'], ['notes', 'master.col.notes', 'text']],
            default => [],
        };
    }

    /**
     * One page of a screen, as rows keyed by the column keys.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(string $slug, string $search = ''): LengthAwarePaginator
    {
        [$query, $searchIn] = $this->query($slug);
        $term = trim($search);

        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->where(function (Builder $inner) use ($searchIn, $like) {
                foreach ($searchIn as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }

        $page = $query->paginate(self::PER_PAGE);

        return $page->through(fn (object $row) => $this->row($slug, $row));
    }

    /**
     * @return array{0: Builder, 1: list<string>} the query and the columns a search looks in
     */
    private function query(string $slug): array
    {
        $legacy = fn (string $table) => DB::connection('legacy')->table($table);

        return match ($slug) {
            'donors' => [$legacy('donor')->select('ID as id', 'Name as name', 'Abb_Name as abbreviation')->orderBy('Name'), ['Name', 'Abb_Name']],
            'currency' => [$legacy('tilltypes')->select('ID as id', 'Name as name', 'is_local_currency as local', 'base_divisor as divisor')->orderBy('ID'), ['Name']],
            'tills' => [$legacy('cashaccount as c')->leftJoin('tilltypes as t', 't.ID', '=', 'c.currency_tilltype_id')->leftJoin('city as y', 'y.ID', '=', 'c.city_id')
                ->select('c.id as id', 'c.Name as name', 't.Name as currency', 'y.Name as city')->orderBy('y.Name')->orderBy('c.Name'), ['c.Name', 'y.Name', 't.Name']],
            default => [$legacy('fiscalbond as f')->leftJoin('account as a', 'a.ID', '=', 'f.Account_ID')
                ->select('f.ID as id', 'f.Name as name', 'f.Date as date', 'f.Notes as notes', 'a.Name as account')->orderByDesc('f.Date')->orderByDesc('f.ID'), ['f.Name', 'f.Notes', 'a.Name']],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $slug, object $row): array
    {
        $values = (array) $row;

        if ($slug === 'currency') {
            $values['local'] = (bool) $values['local'];
            $values['divisor'] = rtrim(rtrim(number_format((float) $values['divisor'], 6, '.', ''), '0'), '.');
        }

        return $values;
    }
}
