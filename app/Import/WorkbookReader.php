<?php

namespace App\Import;

use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Turns an .xlsx into plain Sheet and Cell objects. No meaning is given to anything here. */
final class WorkbookReader
{
    public const int MAX_CELLS = 200_000;

    private const string CHANGES_BY_ITSELF = '~\b(TODAY|NOW|RAND|RANDBETWEEN|RANDARRAY|OFFSET|INDIRECT)\s*\(~i';

    /** @return array{sheets: list<Sheet>, package: array} */
    public function read(string $path): array
    {
        $package = PackageCheck::inspect($path);
        $reader = new Xlsx;
        $reader->setReadEmptyCells(false);
        $reader->setIncludeCharts(false);
        try {
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            throw new RefusedFile('The workbook could not be opened: it looks damaged.', previous: $e);
        }
        try {
            $sheets = [];
            $count = 0;
            $is1904 = $book->getExcelCalendar() === Date::CALENDAR_MAC_1904;
            foreach ($book->getAllSheets() as $ws) {
                $sheets[] = $this->sheet($book, $ws, $is1904, $count);
            }

            return ['sheets' => $sheets, 'package' => $package];
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function sheet(Spreadsheet $book, Worksheet $ws, bool $is1904, int &$count): Sheet
    {
        $sheet = new Sheet($ws->getTitle(), $ws->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE);
        foreach ($ws->getCoordinates() as $at) {
            $cell = $ws->getCell($at);
            $xf = $book->getCellXfByIndex($cell->getXfIndex());
            $format = (string) $xf->getNumberFormat()->getFormatCode();
            [$value, $formula, $state, $here] = $this->value($book, $cell);
            if ($value === null || (is_string($value) && trim($value, " \t\r\n\u{00A0}") === '' && $formula === null)) {
                continue;
            }
            if (++$count > self::MAX_CELLS) {
                throw new RefusedFile('The workbook has more than 200,000 filled cells.');
            }
            [$col, $row] = Coordinate::indexesFromString($at);
            $sheet->cells[$row][$col] = new Cell(
                row: $row, col: $col, at: $at, value: $value, format: $format,
                isDate: (is_int($value) || is_float($value)) && Date::isDateTimeFormatCode($format),
                formula: $formula, formulaState: $state, calculatedHere: $here,
                crossedOut: $xf->getFont()->getStrikethrough() === true, date1904: $is1904,
            );
        }
        ksort($sheet->cells);
        foreach ($sheet->cells as &$row) {
            ksort($row);
        }
        unset($row);
        foreach ($ws->getRowDimensions() as $r => $dimension) {
            if (! $dimension->getVisible()) {
                $sheet->hiddenRows[(int) $r] = true;
            }
        }
        foreach ($ws->getMergeCells() as $range) {
            [[$c1, $r1], [$c2, $r2]] = Coordinate::rangeBoundaries($range);
            $sheet->merges[] = [(int) $r1, (int) $c1, (int) $r2, (int) $c2];
        }
        foreach ($ws->getComments() as $at => $comment) {
            $text = trim($comment->getText()->getPlainText());
            if ($text !== '') {
                $sheet->comments[$at] = $text;
            }
        }

        return $sheet;
    }

    /** @return array{0: string|int|float|bool|null, 1: ?string, 2: ?string, 3: bool} value, formula, state, calculated here */
    private function value(Spreadsheet $book, \PhpOffice\PhpSpreadsheet\Cell\Cell $cell): array
    {
        $raw = $cell->getValue();
        if ($raw instanceof RichText) {
            $raw = $raw->getPlainText();
        }
        if ($cell->getDataType() !== DataType::TYPE_FORMULA) {
            return [$cell->getDataType() === DataType::TYPE_NUMERIC && is_string($raw) ? $raw + 0 : $raw, null, null, false];
        }

        $formula = (string) $raw;
        $stored = $cell->getOldCalculatedValue();
        $stored = is_array($stored) ? null : $stored;
        if (is_string($stored) && is_numeric($stored)) {
            $stored += 0;
        }
        $has = $stored !== null;
        // Something must be shown even when nothing is stored, or the cell would vanish from the count.
        $show = $has ? $stored : $formula;

        if (is_string($stored) && preg_match('~^#[A-Z/0]+[!?A]$~', $stored)) {
            return [$stored, $formula, null, false]; // Cell::trusted() refuses every error value
        }
        if (preg_match('~\[[^\]]*\]~', $formula)) {
            return [$show, $formula, 'the formula reads another workbook', false];
        }
        if (preg_match(self::CHANGES_BY_ITSELF, $formula)) {
            return [$show, $formula, 'the formula gives a new value every time the workbook is opened', false];
        }
        try {
            $new = Calculation::getInstance($book)->calculateCellValue($cell);
            while (is_array($new)) {
                $new = reset($new);
            }
        } catch (\Throwable) {
            $new = null;
        }
        if ($new === null || (is_string($new) && str_starts_with($new, '#'))) {
            return [$show, $formula, 'the formula could not be worked out again', false];
        }
        if (! $has) {
            return [$new === '' ? null : $new, $formula, Cell::OK, true];
        }
        $same = (is_int($new) || is_float($new)) && (is_int($stored) || is_float($stored))
            ? abs($new - $stored) <= 1e-7 * max(1.0, abs($new))
            : (string) $new === (string) $stored;

        // A formula that shows nothing, such as =IF(A2="","",…), is an empty cell.
        return $same
            ? [$stored === '' ? null : $stored, $formula, Cell::OK, false]
            : [$stored, $formula, 'the workbook shows '.self::say($stored).' but the formula gives '.self::say($new), false];
    }

    private static function say(mixed $v): string
    {
        return is_float($v) ? Cell::plain($v) : (is_bool($v) ? ($v ? 'TRUE' : 'FALSE') : (string) $v);
    }
}
