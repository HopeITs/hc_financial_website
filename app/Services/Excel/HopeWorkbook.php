<?php

namespace App\Services\Excel;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Every Excel file of the program in one look (finance request of 2026-12-02): real Excel tables in Hope's colours.
 * A table's heading row is white on Hope red, its rows alternate white and light grey with thin grey lines, amounts
 * show with thousands and two decimals, the columns fit their text, and a sheet that starts with its table keeps its
 * heading row in view. Titles and notes above a table (a report's name, its period) are red and grey text.
 *
 * Used as: (new HopeWorkbook($rtl))->sheet('Name')->title(…)->line(…)->table($headings, $rows)->save().
 * Import templates start each sheet with their table, so the heading row stays row 1 for the import to read.
 */
class HopeWorkbook
{
    public const RED = 'BE1F24';

    public const INK = '58595B';

    public const MUTED = '6D6E71';

    public const LINE = 'DCDDDE';

    public const BAND = 'F3F3F4';

    public const WHITE = 'FFFFFF';

    /** The widest a column gets, in characters. */
    private const MAX_WIDTH = 60;

    /** @var list<array{name: string, blocks: list<array<string, mixed>>}> */
    private array $sheets = [];

    public function __construct(private readonly bool $rtl) {}

    /** Starts a new sheet; the blocks that follow go on it. */
    public function sheet(string $name): static
    {
        $this->sheets[] = ['name' => $name, 'blocks' => []];

        return $this;
    }

    /** A report's name, in Hope red. */
    public function title(string $text): static
    {
        return $this->block(['kind' => 'title', 'text' => $text]);
    }

    /** A line of text under a title, such as the period or the project. */
    public function line(string $text): static
    {
        return $this->block(['kind' => 'line', 'text' => $text]);
    }

    /** A section's name over its table. */
    public function heading(string $text): static
    {
        return $this->block(['kind' => 'heading', 'text' => $text]);
    }

    public function blank(): static
    {
        return $this->block(['kind' => 'blank']);
    }

    /**
     * A table: its heading row, then its rows. The rows given in $strong are written bold (a total or a section line).
     *
     * @param  list<string>  $headings
     * @param  iterable<list<mixed>>  $rows
     * @param  list<int>  $strong  the indexes of the rows to write bold, from 0
     */
    public function table(array $headings, iterable $rows, array $strong = []): static
    {
        return $this->block(['kind' => 'table', 'headings' => $headings, 'rows' => $rows, 'strong' => $strong]);
    }

    /**
     * Writes the workbook.
     *
     * @return string the path of a temporary file the caller sends and deletes
     */
    public function save(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'hope');
        $writer = new Writer;
        $writer->openToFile($path);
        $ranges = [];

        if ($this->sheets === []) {
            $this->sheet('Sheet1');
        }

        foreach ($this->sheets as $index => $sheet) {
            $target = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $target->setName($this->sheetName($sheet['name'], $index));

            $row = 0;
            $widths = [];
            $freeze = null;

            foreach ($sheet['blocks'] as $b => $block) {
                if ($block['kind'] !== 'table') {
                    $row++;
                    $writer->addRow($block['kind'] === 'blank' ? new Row([]) : new Row([Cell::fromValue((string) $block['text'], $this->textStyle($block['kind']))]));

                    continue;
                }

                $headings = ExcelTables::uniqueHeadings(array_map('strval', $block['headings']));
                $columns = count($headings);
                if ($columns === 0) {
                    continue;
                }

                $from = ++$row;
                $writer->addRow(new Row(array_map(fn (string $heading): Cell => Cell::fromValue($heading, $this->headStyle()), $headings)));
                $this->measure($widths, $headings, true);

                // The heading row stays in view when the sheet starts with its only table.
                if ($b === 0 && count($sheet['blocks']) === 1) {
                    $freeze = $from + 1;
                }

                $n = 0;
                foreach ($block['rows'] as $values) {
                    $values = array_pad(array_slice(array_values((array) $values), 0, $columns), $columns, null);
                    $strong = in_array($n, $block['strong'], true);
                    $writer->addRow(new Row(array_map(fn (mixed $value): Cell => $this->cell($value, $n, $strong), $values)));
                    $this->measure($widths, $values, false);
                    $row++;
                    $n++;
                }

                // A table needs one row under its headings: an empty one to type into.
                if ($n === 0) {
                    $writer->addRow(new Row(array_map(fn (): Cell => $this->cell(null, 0, false), $headings)));
                    $row++;
                }

                $ranges[] = ['sheet' => $index + 1, 'from' => $from, 'to' => $row, 'columns' => $headings];
            }

            $this->applyWidths($target, $widths);
            $view = (new SheetView)->withRightToLeft($this->rtl)->withShowGridLines(false);
            $target->setSheetView($freeze === null ? $view : $view->withFreezeRow($freeze));
        }

        $writer->close();
        (new ExcelTables)->add($path, $ranges);

        return $path;
    }

    /** @param  array<string, mixed>  $block */
    private function block(array $block): static
    {
        if ($this->sheets === []) {
            $this->sheet('Sheet1');
        }

        $this->sheets[array_key_last($this->sheets)]['blocks'][] = $block;

        return $this;
    }

    private function cell(mixed $value, int $row, bool $strong): Cell
    {
        $style = $this->bodyStyle($row % 2 === 1, $strong);

        if ($value instanceof DateTimeInterface) {
            return Cell::fromValue($value->format('Y-m-d'), $style);
        }

        if (is_float($value)) {
            return Cell::fromValue($value, $style->withFormat('#,##0.00'));
        }

        if (is_int($value) || is_bool($value)) {
            return Cell::fromValue($value, $style);
        }

        return Cell::fromValue($value === null ? '' : (string) $value, $style);
    }

    private function headStyle(): Style
    {
        return (new Style)
            ->withFontBold(true)
            ->withFontColor(self::WHITE)
            ->withBackgroundColor(self::RED)
            ->withBorder($this->border())
            ->withCellAlignment(CellAlignment::CENTER)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withShouldWrapText(true);
    }

    private function bodyStyle(bool $banded, bool $strong): Style
    {
        $style = (new Style)
            ->withFontColor(self::INK)
            ->withBorder($this->border())
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withBackgroundColor($banded ? self::BAND : self::WHITE);

        return $strong ? $style->withFontBold(true) : $style;
    }

    private function textStyle(string $kind): Style
    {
        return match ($kind) {
            'title' => (new Style)->withFontBold(true)->withFontSize(14)->withFontColor(self::RED),
            'heading' => (new Style)->withFontBold(true)->withFontColor(self::RED),
            default => (new Style)->withFontColor(self::MUTED),
        };
    }

    private function border(): Border
    {
        return new Border(...array_map(
            fn (BorderName $name): BorderPart => new BorderPart($name, self::LINE, BorderWidth::THIN),
            [BorderName::LEFT, BorderName::RIGHT, BorderName::TOP, BorderName::BOTTOM],
        ));
    }

    /**
     * Keeps the widest text of each column.
     *
     * @param  array<int, int>  $widths
     * @param  list<mixed>  $values
     */
    private function measure(array &$widths, array $values, bool $heading): void
    {
        foreach ($values as $i => $value) {
            $text = match (true) {
                is_float($value) => number_format($value, 2),
                $value instanceof DateTimeInterface => '0000-00-00',
                default => (string) $value,
            };
            // A heading wraps: half its length is enough, but never less than its longest word.
            $length = $heading
                ? max((int) ceil(mb_strlen($text) / 2), max(array_map('mb_strlen', explode(' ', $text) ?: [''])))
                : mb_strlen($text);
            $widths[$i + 1] = max($widths[$i + 1] ?? 0, $length);
        }
    }

    /** @param  array<int, int>  $widths */
    private function applyWidths(Sheet $sheet, array $widths): void
    {
        foreach ($widths as $column => $length) {
            $sheet->setColumnWidth((float) min(self::MAX_WIDTH, max(10, $length + 3)), $column);
        }
    }

    /** A sheet name Excel accepts: 31 characters at most, none of : \ / ? * [ ]. */
    private function sheetName(string $name, int $index): string
    {
        $name = trim(mb_substr((string) preg_replace('/[:\\\\\/?*\[\]]/u', ' ', $name), 0, 31));

        return $name === '' ? 'Sheet'.($index + 1) : $name;
    }
}
