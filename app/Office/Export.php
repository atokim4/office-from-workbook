<?php

namespace App\Office;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Everything a person may see, as a workbook. Text is always written as text, so "=…" typed by someone never runs. */
final class Export
{
    /** heading => column, or [column, type] */
    private const array SHEETS = [
        'customers' => ['Customer' => 'name', 'Contact' => 'contact', 'Phone' => 'phone', 'Mobile' => 'mobile', 'Email' => 'email', 'Address' => 'address', 'Postcode' => 'postcode', 'Notes' => 'notes'],
        'staff' => ['Name' => 'name', 'Role' => 'role', 'Phone' => 'phone', 'Mobile' => 'mobile', 'Email' => 'email', 'Hourly rate' => ['rate', 'money'], 'Notes' => 'notes'],
        'work_jobs' => ['Job No' => 'number', 'Customer' => 'customer', 'Description' => 'title', 'Site' => 'site', 'Start' => ['starts_on', 'date'], 'Finish' => ['ends_on', 'date'], 'Status' => 'status', 'Engineer' => 'worker', 'Price' => ['price', 'money'], 'Notes' => 'notes'],
        'quotes' => ['Quote No' => 'number', 'Date' => ['quoted_on', 'date'], 'Customer' => 'customer', 'Job No' => 'job', 'Description' => 'title', 'Net' => ['net', 'money'], 'VAT' => ['vat', 'money'], 'Gross' => ['gross', 'money'], 'Status' => 'status', 'Notes' => 'notes'],
        'hours' => ['Date' => ['worked_on', 'date'], 'Staff' => 'worker', 'Job No' => 'job', 'Hours' => ['seconds', 'hours'], 'Notes' => 'notes'],
        'invoices' => ['Invoice No' => 'number', 'Date' => ['issued_on', 'date'], 'Due' => ['due_on', 'date'], 'Customer' => 'customer', 'Job No' => 'job', 'Net' => ['net', 'money'], 'VAT' => ['vat', 'money'], 'Gross' => ['gross', 'money'], 'Status' => 'status', 'Paid on' => ['paid_on', 'date'], 'Notes' => 'notes'],
    ];

    public static function write(Access $access, string $path): void
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach (self::SHEETS as $table => $columns) {
            try {
                $rows = $access->see($table)->orderBy("$table.id")->get();
            } catch (Refused) {
                continue;
            }
            Labels::add($rows);
            $first = (array) ($rows->first() ?? []);
            // A column the person may not see is left out altogether instead of being empty.
            $columns = array_filter($columns, fn ($c) => ! $first || array_key_exists(is_array($c) ? $c[0] : $c, $first));
            $sheet = new Worksheet($book, ucfirst(str_replace('work_', '', $table)));
            $book->addSheet($sheet);
            $at = 0;
            foreach ($columns as $heading => $column) {
                [$name, $type] = is_array($column) ? $column : [$column, 'text'];
                $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(++$at);
                $sheet->setCellValueExplicit("{$letter}1", $heading, DataType::TYPE_STRING);
                foreach ($rows as $i => $r) {
                    $value = $r->$name;
                    // A credit note takes money back.
                    $value = $type === 'money' && $value !== null && ($r->type ?? '') === 'credit' ? -$value : $value;
                    self::cell($sheet, $letter.($i + 2), $value, $type);
                }
                if ($type !== 'text') {
                    $sheet->getStyle("{$letter}2:{$letter}".max(2, count($rows) + 1))->getNumberFormat()->setFormatCode(['money' => '#,##0.00', 'date' => 'dd/mm/yyyy', 'hours' => '0.00'][$type]);
                }
                $sheet->getColumnDimension($letter)->setWidth($type === 'text' ? 24 : 13);
            }
            $sheet->freezePane('A2');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
        }
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    private static function cell(Worksheet $sheet, string $at, mixed $value, string $type): void
    {
        if ($value === null || $value === '') {
            return;
        }
        match ($type) {
            'money' => $sheet->setCellValueExplicit($at, $value / 100, DataType::TYPE_NUMERIC),
            'hours' => $sheet->setCellValueExplicit($at, $value / 3600, DataType::TYPE_NUMERIC),
            'date' => $sheet->setCellValueExplicit($at, Date::PHPToExcel(new DateTimeImmutable($value)), DataType::TYPE_NUMERIC),
            default => $sheet->setCellValueExplicit($at, (string) $value, DataType::TYPE_STRING),
        };
        if ($type === 'text' && preg_match('~^[=+\-@\t\r]~', (string) $value)) {
            // Keeps it text even after someone edits the cell in Excel.
            $sheet->getStyle($at)->setQuotePrefix(true);
        }
    }
}
