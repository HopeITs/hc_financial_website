<?php

namespace App\Services\Ledger;

use App\Services\Excel\HopeWorkbook;
use Mpdf\Mpdf;

/**
 * Writes a statement as XLSX or PDF. Both take the same flat rows, and in Arabic both are laid out right to left:
 * the sheet opens mirrored and the PDF has right-to-left direction.
 *
 * A row is [label, current, previous|null, kind] where kind is title, section, line or total.
 */
class StatementExport
{
    /**
     * @param  list<string>  $headings
     * @param  list<array{0: string, 1: string|null, 2: string|null, 3: string}>  $rows
     * @return string Path of a temporary file the caller reads and deletes.
     */
    public function xlsx(string $title, array $headings, array $rows, bool $rtl): string
    {
        // One Excel table in Hope's colours; the titles, sections and totals in bold (2026-12-02).
        $values = [];
        $strong = [];
        foreach (array_values($rows) as $n => [$label, $current, $previous, $kind]) {
            $values[] = [$label, $current !== null ? (float) $current : null, $previous !== null ? (float) $previous : null];
            if ($kind !== 'line') {
                $strong[] = $n;
            }
        }

        return (new HopeWorkbook($rtl))->sheet($title)->table($headings, $values, $strong)->save();
    }

    /**
     * @param  list<string>  $headings
     * @param  list<array{0: string, 1: string|null, 2: string|null, 3: string}>  $rows
     */
    public function pdf(string $title, string $subtitle, array $headings, array $rows, bool $rtl): string
    {
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);

        $mpdf = new Mpdf(['mode' => 'utf-8', 'tempDir' => $dir, 'autoScriptToLang' => true, 'autoLangToFont' => true, 'default_font_size' => 10]);
        if ($rtl) {
            $mpdf->SetDirectionality('rtl');
        }

        $align = $rtl ? 'right' : 'left';
        $num = $rtl ? 'left' : 'right';
        $html = '<h2>'.e($title).'</h2><p>'.e($subtitle).'</p><table width="100%" cellpadding="4" style="border-collapse:collapse"><thead><tr>';
        foreach ($headings as $i => $heading) {
            $html .= '<th style="border-bottom:1px solid #000;text-align:'.($i === 0 ? $align : $num).'">'.e($heading).'</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($rows as [$label, $current, $previous, $kind]) {
            $weight = $kind === 'line' ? 'normal' : 'bold';
            $border = $kind === 'total' ? 'border-top:1px solid #000;' : '';
            $html .= '<tr style="font-weight:'.$weight.';'.$border.'"><td style="text-align:'.$align.'">'.e($label).'</td>';
            foreach ([$current, $previous] as $value) {
                if ($value !== null) {
                    $html .= '<td dir="ltr" style="text-align:'.$num.'">'.e(number_format((float) $value, 2)).'</td>';
                }
            }
            $html .= '</tr>';
        }

        $mpdf->WriteHTML($html.'</tbody></table>');

        return $mpdf->Output('', 'S');
    }
}
