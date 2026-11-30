<?php

namespace App\Services\MasterData;

use App\Models\GlCity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The list of cities (finance request of 2026-11-30, in the settings): adding, renaming, switching off, and deleting a
 * city that nothing is linked to. A city is linked by its name: an account, a project, a voucher line, a rate, a loan,
 * a fund exchange, a warehouse or a person's profile. A rename follows every one of them.
 */
class Cities
{
    /** The tables that name a city, and the column they name it in. */
    public const LINKS = [
        'gl_accounts' => 'accounts',
        'gl_projects' => 'projects',
        'gl_voucher_lines' => 'voucher_lines',
        'gl_allocation_rates' => 'rates',
        'gl_micro_loans' => 'loans',
        'gl_fund_exchanges' => 'fund_exchanges',
        'gl_warehouses' => 'warehouses',
        'web_user_profiles' => 'people',
    ];

    /**
     * What is linked to a city, by kind.
     *
     * @return array<string, int> kind => how many, only the kinds that have some
     */
    public function links(GlCity $city): array
    {
        $links = [];

        foreach (self::LINKS as $table => $kind) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'city')) {
                continue;
            }

            $count = DB::table($table)->where('city', $city->name)->count();
            if ($count > 0) {
                $links[$kind] = $count;
            }
        }

        return $links;
    }

    /** Deletes a city nothing is linked to; returns what still links it otherwise (and deletes nothing). @return array<string, int> */
    public function delete(GlCity $city): array
    {
        $links = $this->links($city);

        if ($links === []) {
            $city->delete();
        }

        return $links;
    }

    /** Renames a city everywhere it is named. */
    public function rename(GlCity $city, string $name, ?string $nameAr): void
    {
        DB::transaction(function () use ($city, $name, $nameAr): void {
            if ($city->name !== $name) {
                foreach (array_keys(self::LINKS) as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'city')) {
                        DB::table($table)->where('city', $city->name)->update(['city' => $name]);
                    }
                }
            }

            $city->update(['name' => $name, 'name_ar' => $nameAr]);
        });
    }
}
