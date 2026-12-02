<?php

namespace App\Services\Excel;

use DateTimeInterface;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Writing and reading the simple Excel tables of the data screens (finance request of 2026-11-20): the headings on the
 * first row, one record per row, the sheets right to left in Arabic. Since 2026-12-02 each sheet is a real Excel table
 * in Hope's colours (HopeWorkbook); reading is unchanged.
 */
class ExcelSheet
{
    /**
     * Writes the sheets in order, the first being the one the import reads.
     *
     * @param  array<string, array{headings: list<string>, rows: iterable<list<string|int|float|null>>}>  $sheets  sheet name => its table
     * @return string the path of a temporary file the caller sends and deletes
     */
    public function write(array $sheets, bool $rtl): string
    {
        // Each sheet is one Excel table in Hope's colours, its heading row on row 1 for the import (2026-12-02).
        $book = new HopeWorkbook($rtl);

        foreach ($sheets as $name => $table) {
            $book->sheet((string) $name)->table($table['headings'], $table['rows']);
        }

        return $book->save();
    }

    /**
     * Reads the first sheet under its heading row: the given number of cells of each row that is not blank, as text,
     * with its row number in the sheet.
     *
     * @return list<array{row: int, cells: list<string>}>
     *
     * @throws InvalidArgumentException when the file cannot be read, holds no row or too many
     */
    public function read(string $path, int $columns, int $maxRows): array
    {
        $reader = new Reader;

        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw new InvalidArgumentException(__('excel.unreadable'));
        }

        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number === 1) {
                        continue;
                    }

                    $cells = array_pad(array_map($this->text(...), array_slice($row->toArray(), 0, $columns)), $columns, '');
                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $rows[] = ['row' => (int) $number, 'cells' => $cells];

                    if (count($rows) > $maxRows) {
                        throw new InvalidArgumentException(__('excel.too_many', ['max' => $maxRows]));
                    }
                }

                break;
            }
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            throw new InvalidArgumentException(__('excel.empty'));
        }

        return $rows;
    }

    /**
     * Reads a sheet found by one of its names, under its heading row, as {@see read()} does. An optional sheet: none, or
     * one with no row, gives no rows.
     *
     * @param  list<string>  $names
     * @return list<array{row: int, cells: list<string>}>
     *
     * @throws InvalidArgumentException when the file cannot be read or the sheet holds too many rows
     */
    public function readNamed(string $path, array $names, int $columns, int $maxRows): array
    {
        $reader = new Reader;

        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw new InvalidArgumentException(__('excel.unreadable'));
        }

        $rows = [];
        $wanted = array_map(fn (string $name): string => mb_substr(trim($name), 0, 31), $names);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! in_array(trim($sheet->getName()), $wanted, true)) {
                    continue;
                }

                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number === 1) {
                        continue;
                    }

                    $cells = array_pad(array_map($this->text(...), array_slice($row->toArray(), 0, $columns)), $columns, '');
                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $rows[] = ['row' => (int) $number, 'cells' => $cells];

                    if (count($rows) > $maxRows) {
                        throw new InvalidArgumentException(__('excel.too_many', ['max' => $maxRows]));
                    }
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function text(mixed $cell): string
    {
        if ($cell instanceof DateTimeInterface) {
            return $cell->format('Y-m-d');
        }

        if (is_bool($cell)) {
            return $cell ? '1' : '0';
        }

        if (is_float($cell) || is_int($cell)) {
            return rtrim(rtrim(number_format((float) $cell, 6, '.', ''), '0'), '.');
        }

        return trim((string) $cell);
    }
}
