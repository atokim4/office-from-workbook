<?php

namespace App\Import;

/** The headings the app knows for each table (RULES 2). Order of tables = who wins a tie. */
final class Headings
{
    private const array NOTES = ['notes', 'note', 'comments', 'remarks'];

    private const array STAFF = ['staff', 'staff name', 'worker', 'engineer', 'employee', 'electrician'];

    private const array CUSTOMER = ['customer', 'customer name', 'client', 'client name'];

    private const array JOB = ['job no', 'job number', 'job', 'job ref', 'job id'];

    private const array TITLE = ['description', 'job description', 'work', 'details', 'work required'];

    private const array NET = ['net', 'net amount', 'ex vat', 'amount ex vat', 'total ex vat', 'subtotal'];

    private const array VAT = ['vat', 'vat amount'];

    private const array GROSS = ['gross', 'gross amount', 'inc vat', 'amount inc vat', 'total inc vat', 'invoice total'];

    private const array PHONES = [
        'phone' => ['phone', 'phone no', 'phone number', 'tel', 'tel no', 'telephone', 'telephone no', 'contact number', 'landline'],
        'mobile' => ['mobile', 'mobile no', 'mobile number', 'mob', 'cell'],
        'email' => ['email', 'e mail', 'email address'],
    ];

    /** Money fields, in the order they are shown. */
    public const array MONEY = ['staff' => ['rate'], 'jobs' => ['price'], 'quotes' => ['net', 'vat', 'gross'], 'invoices' => ['net', 'vat', 'gross'], 'customers' => [], 'hours' => []];

    public const array REQUIRED = [
        'invoices' => [['number'], ['customer']],
        'quotes' => [['number'], ['customer']],
        'hours' => [['worker'], ['worked_on'], ['seconds']],
        'jobs' => [['number'], ['customer'], ['title', 'status', 'price', 'starts_on']],
        'staff' => [['name'], ['role', 'rate']],
        'customers' => [['name'], ['phone', 'mobile', 'email', 'address', 'postcode', 'contact']],
    ];

    /** @return array<string, array<string, list<string>>> */
    public static function all(): array
    {
        static $all;

        return $all ??= [
            'invoices' => ['number' => ['invoice no', 'invoice number', 'invoice', 'inv no', 'inv', 'invoice ref'], 'customer' => self::CUSTOMER,
                'issued_on' => ['date', 'invoice date', 'date issued'], 'due_on' => ['due', 'due date', 'payment due'],
                'net' => self::NET, 'vat' => self::VAT, 'gross' => self::GROSS, 'amount' => ['amount', 'total'],
                'status' => ['status'], 'paid_on' => ['paid', 'paid on', 'date paid', 'paid date'], 'job' => self::JOB, 'notes' => self::NOTES],
            'quotes' => ['number' => ['quote no', 'quote number', 'quote', 'quote ref', 'estimate no'], 'customer' => self::CUSTOMER,
                'quoted_on' => ['date', 'quote date'], 'title' => self::TITLE, 'net' => self::NET, 'vat' => self::VAT, 'gross' => self::GROSS,
                'amount' => ['amount', 'total'], 'status' => ['status'], 'job' => self::JOB, 'notes' => self::NOTES],
            'hours' => ['worker' => [...self::STAFF, 'name'], 'worked_on' => ['date', 'day', 'work date', 'date worked'],
                'seconds' => ['hours', 'hrs', 'hours worked', 'time'], 'job' => self::JOB, 'notes' => ['notes', 'note', 'comments', 'work', 'description', 'details']],
            'jobs' => ['number' => self::JOB, 'customer' => self::CUSTOMER, 'title' => self::TITLE,
                'site' => ['site', 'site address', 'address', 'location'], 'starts_on' => ['start', 'start date', 'date', 'date booked', 'booked'],
                'ends_on' => ['end', 'end date', 'finish', 'finish date', 'completed', 'date completed'], 'status' => ['status'],
                'worker' => ['engineer', 'assigned to', 'electrician', 'worker', 'staff'],
                'price' => ['price', 'job price', 'value', 'job value', 'quoted', 'price ex vat', 'price inc vat'], 'notes' => self::NOTES],
            'staff' => ['name' => [...self::STAFF, 'name'], 'role' => ['role', 'position', 'trade'], 'rate' => ['rate', 'hourly rate', 'pay rate', 'rate per hour'],
                ...self::PHONES, 'notes' => self::NOTES],
            'customers' => ['name' => [...self::CUSTOMER, 'name', 'company', 'company name', 'account name'],
                'contact' => ['contact', 'contact name', 'contact person', 'main contact'], ...self::PHONES,
                'address' => ['address', 'address 1', 'address 2', 'address 3', 'address line 1', 'address line 2', 'address line 3', 'street', 'town', 'city', 'county'],
                'postcode' => ['postcode', 'post code'], 'notes' => self::NOTES],
        ];
    }

    public static function plain(string $heading): string
    {
        $h = strtolower(preg_replace('~\([^)]*\)|\[[^\]]*\]~', ' ', $heading));
        $h = preg_replace('~[^a-z0-9]+~', ' ', str_replace('#', ' no ', $h));

        return trim(preg_replace('~\s+~', ' ', $h));
    }

    /** 'dmy' or 'mdy' if the heading says how dates are written. */
    public static function dateOrder(string $heading): ?string
    {
        return match (true) {
            (bool) preg_match('~\bdd?\s*[-/.]\s*mm?\b~i', $heading) => 'dmy',
            (bool) preg_match('~\bmm?\s*[-/.]\s*dd?\b~i', $heading) => 'mdy',
            default => null,
        };
    }

    /**
     * The best table type for a set of headings.
     *
     * @param  array<int, string>  $headings  column => heading
     * @return array{table:string, fields:array<int, string>, unknown:array<int, string>}|null
     */
    public static function match(array $headings): ?array
    {
        $best = null;
        foreach (self::all() as $table => $known) {
            $fields = $unknown = $seen = [];
            foreach ($headings as $col => $heading) {
                $plain = self::plain($heading);
                $field = array_find_key($known, fn (array $names) => in_array($plain, $names, true));
                if ($field === null || (isset($seen[$field]) && $field !== 'address')) {
                    $unknown[$col] = $heading;
                } else {
                    $fields[$col] = $field;
                    $seen[$field] = true;
                }
            }
            $complete = array_all(self::REQUIRED[$table], fn (array $any) => array_any($any, fn ($f) => isset($seen[$f])));
            if ($complete && ($best === null || count($fields) > count($best['fields']))) {
                $best = ['table' => $table, 'fields' => $fields, 'unknown' => $unknown];
            }
        }

        return $best;
    }
}
