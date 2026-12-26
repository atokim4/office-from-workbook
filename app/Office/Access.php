<?php

namespace App\Office;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a person may see, decided in the query itself. Every screen, export and file starts from see(), so a forgotten
 * check shows too little, not too much: a table or role that is not named here gives nothing.
 */
final readonly class Access
{
    /** Columns a field worker may see. No prices, rates, customer lists or other people's hours. */
    private const array WORKER = [
        'work_jobs' => ['id', 'number', 'customer_id', 'title', 'site', 'starts_on', 'ends_on', 'status', 'version'],
        'hours' => ['id', 'staff_id', 'job_id', 'worked_on', 'seconds', 'notes', 'version'],
        'customers' => ['id', 'name', 'contact', 'phone', 'mobile', 'address', 'postcode'],
    ];

    private const array STAFF_FOR_OFFICE = ['id', 'name', 'role', 'phone', 'mobile', 'email', 'version'];

    private const array OFFICE = ['customers', 'staff', 'work_jobs', 'quotes', 'hours', 'invoices'];

    public function __construct(private string $role, private ?int $staffId) {}

    public function see(string $table): Builder
    {
        $q = DB::table($table);
        if (! in_array($table, self::OFFICE, true)) {
            throw Refused::access('There is no such list.');
        }
        if ($this->role === 'owner') {
            return $q;
        }
        if ($this->role === 'office') {
            // Pay is between the owner and each member of staff. "extra" may hold any column of the old workbook.
            return $table === 'staff' ? $q->select(self::STAFF_FOR_OFFICE) : $q;
        }
        if ($this->role !== 'worker' || $this->staffId === null || ! isset(self::WORKER[$table])) {
            throw Refused::access();
        }
        $q->select(array_map(fn ($c) => "$table.$c", self::WORKER[$table]));

        return match ($table) {
            'work_jobs', 'hours' => $q->where("$table.staff_id", $this->staffId),
            'customers' => $q->whereExists(fn ($j) => $j->from('work_jobs')->whereColumn('work_jobs.customer_id', 'customers.id')->where('work_jobs.staff_id', $this->staffId)),
        };
    }

    /** @return list<string>|null the columns this person gets, null = all of them */
    public function columns(string $table): ?array
    {
        return match (true) {
            $this->role === 'worker' => self::WORKER[$table] ?? [],
            $this->role !== 'owner' && $table === 'staff' => self::STAFF_FOR_OFFICE,
            default => null,
        };
    }

    public static function of(User $user): self
    {
        return new self($user->role, $user->staff_id);
    }

    public function office(): void
    {
        in_array($this->role, ['owner', 'office'], true) ?: throw Refused::access('Only the office can do this.');
    }

    /** Imports show pay rates and whole old workbooks. */
    public function owner(): void
    {
        $this->role === 'owner' ?: throw Refused::access('Only the owner can do this.');
    }

    /** The staff member whose hours this person may write: their own, or anyone's for the office. */
    public function hoursFor(?int $asked): int
    {
        if ($this->role === 'worker') {
            return $this->staffId ?? throw Refused::access('Your login is not linked to a staff member yet.');
        }
        $this->office();

        return $asked ?? $this->staffId ?? throw new Refused('Whose hours are these?');
    }
}
