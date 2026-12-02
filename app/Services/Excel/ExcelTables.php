<?php

namespace App\Services\Excel;

use RuntimeException;
use ZipArchive;

/**
 * Turns ranges of a written workbook into real Excel tables (finance request of 2026-12-02): filter buttons on the
 * heading row, the rows kept together when sorted, and a name Excel shows in "Format as table". OpenSpout writes no
 * tables, so they are added to the finished file: one table part per range, its relationship on the sheet, and its
 * content type. The cells keep their own Hope colours; the table style only adds the table's behaviour.
 *
 * @phpstan-type Range array{sheet: int, from: int, to: int, columns: list<string>}
 */
class ExcelTables
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_TABLE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/table';

    private const TYPE_TABLE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml';

    /**
     * Adds the tables to the workbook at the path. A range is a sheet (1 for the first), its first row (the heading
     * row) and last row, and its column headings exactly as written in the heading row.
     *
     * @param  list<Range>  $ranges
     */
    public function add(string $path, array $ranges): void
    {
        if ($ranges === []) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The workbook cannot be opened to add its tables.');
        }

        try {
            $types = (string) $zip->getFromName('[Content_Types].xml');
            $bySheet = [];

            foreach (array_values($ranges) as $n => $range) {
                $id = $n + 1;
                $zip->addFromString("xl/tables/table{$id}.xml", $this->tableXml($id, $range));
                $types = str_replace('</Types>', '<Override PartName="/xl/tables/table'.$id.'.xml" ContentType="'.self::TYPE_TABLE.'"/></Types>', $types);
                $bySheet[$range['sheet']][] = $id;
            }

            foreach ($bySheet as $sheet => $ids) {
                $this->linkToSheet($zip, (int) $sheet, $ids);
            }

            $zip->addFromString('[Content_Types].xml', $types);
        } finally {
            $zip->close();
        }
    }

    /** The column letters of a column, from 1: A, B, … Z, AA. */
    public static function column(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $rest = ($number - 1) % 26;
            $letters = chr(65 + $rest).$letters;
            $number = intdiv($number - 1, 26);
        }

        return $letters;
    }

    /**
     * Headings a table can take: each one written, and once only (Excel refuses a table whose headings repeat).
     *
     * @param  list<string>  $headings
     * @return list<string>
     */
    public static function uniqueHeadings(array $headings): array
    {
        $seen = [];
        $unique = [];

        foreach (array_values($headings) as $i => $heading) {
            $name = trim(preg_replace('/\s+/u', ' ', $heading) ?? '');
            $name = $name === '' ? 'Column '.($i + 1) : $name;
            $base = $name;
            $copy = 2;

            while (isset($seen[mb_strtolower($name)])) {
                $name = $base.' ('.$copy++.')';
            }

            $seen[mb_strtolower($name)] = true;
            $unique[] = $name;
        }

        return $unique;
    }

    /** @param  Range  $range */
    private function tableXml(int $id, array $range): string
    {
        $ref = 'A'.$range['from'].':'.self::column(count($range['columns'])).$range['to'];
        $columns = '';
        foreach ($range['columns'] as $i => $name) {
            $columns .= '<tableColumn id="'.($i + 1).'" name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<table xmlns="'.self::MAIN.'" id="'.$id.'" name="Hope'.$id.'" displayName="Hope'.$id.'" ref="'.$ref.'" headerRowCount="1" totalsRowShown="0">'
            .'<autoFilter ref="'.$ref.'"/>'
            .'<tableColumns count="'.count($range['columns']).'">'.$columns.'</tableColumns>'
            .'<tableStyleInfo name="TableStyleLight1" showFirstColumn="0" showLastColumn="0" showRowStripes="0" showColumnStripes="0"/>'
            .'</table>';
    }

    /**
     * Gives a sheet its tables: their relationships, and the tableParts element at the end of the sheet.
     *
     * @param  list<int>  $ids
     */
    private function linkToSheet(ZipArchive $zip, int $sheet, array $ids): void
    {
        $sheetPath = "xl/worksheets/sheet{$sheet}.xml";
        $relsPath = "xl/worksheets/_rels/sheet{$sheet}.xml.rels";
        $xml = $zip->getFromName($sheetPath);
        if ($xml === false) {
            return;
        }

        $rels = $zip->getFromName($relsPath);
        if ($rels === false) {
            $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>';
        }

        $parts = '';
        foreach ($ids as $id) {
            $rels = str_replace('</Relationships>', '<Relationship Id="rIdHopeTable'.$id.'" Type="'.self::REL_TABLE.'" Target="../tables/table'.$id.'.xml"/></Relationships>', $rels);
            $parts .= '<tablePart r:id="rIdHopeTable'.$id.'"/>';
        }

        // The relationships namespace is needed for r:id; OpenSpout declares it, another writer may not.
        if (! str_contains($xml, 'xmlns:r=')) {
            $xml = (string) preg_replace('/<worksheet\b/', '<worksheet xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"', $xml, 1);
        }

        // tableParts comes last in a sheet, before any extension list.
        $tableParts = '<tableParts count="'.count($ids).'">'.$parts.'</tableParts>';
        $xml = str_contains($xml, '<extLst>')
            ? (string) preg_replace('/<extLst>/', $tableParts.'<extLst>', $xml, 1)
            : str_replace('</worksheet>', $tableParts.'</worksheet>', $xml);

        $zip->addFromString($sheetPath, $xml);
        $zip->addFromString($relsPath, $rels);
    }
}
