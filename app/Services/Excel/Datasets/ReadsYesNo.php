<?php

namespace App\Services\Excel\Datasets;

/** Yes or no in a cell, in English, Arabic or as 1 and 0 (the asset datasets, 2026-12-02). */
trait ReadsYesNo
{
    /** True, false, or null when the cell says neither; an empty cell is the default. */
    private function yesNo(string $text, bool $empty): ?bool
    {
        $text = mb_strtolower(trim($text));

        return match (true) {
            $text === '' => $empty,
            in_array($text, ['1', 'yes', 'y', 'true', 'active', 'نعم', 'فعال', 'فعّال'], true) => true,
            in_array($text, ['0', 'no', 'n', 'false', 'inactive', 'لا', 'موقوف'], true) => false,
            default => null,
        };
    }
}
