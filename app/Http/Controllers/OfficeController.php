<?php

namespace App\Http\Controllers;

use App\Office\Access;
use App\Office\Export;
use App\Office\Invoicing;
use App\Office\Labels;
use App\Office\Overview;
use App\Office\Records;
use App\Office\Refused;
use App\Office\Work;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfficeController
{
    private const array LISTS = ['customers' => 'customers', 'staff' => 'staff', 'jobs' => 'work_jobs', 'quotes' => 'quotes', 'hours' => 'hours', 'invoices' => 'invoices'];

    /** What the office may type into a record, with its rules. */
    private const array EDITABLE = [
        'customers' => ['name' => 'string|max:190', 'contact' => 'nullable|string|max:190', 'phone' => 'nullable|string|max:20', 'mobile' => 'nullable|string|max:20', 'email' => 'nullable|email|max:190', 'address' => 'nullable|string|max:2000', 'postcode' => 'nullable|string|max:20', 'notes' => 'nullable|string|max:5000'],
        'jobs' => ['title' => 'nullable|string|max:500', 'site' => 'nullable|string|max:500', 'starts_on' => 'nullable|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d', 'status' => 'in:quoted,booked,in progress,done,invoiced,cancelled', 'staff_id' => 'nullable|integer|exists:staff,id', 'price' => 'nullable|integer|min:0|max:99999999999', 'price_basis' => 'in:net,gross,unstated', 'notes' => 'nullable|string|max:5000'],
        'quotes' => ['status' => 'in:draft,sent,accepted,declined', 'notes' => 'nullable|string|max:5000'],
        'invoices' => ['status' => 'in:issued,sent,unpaid,paid', 'paid_on' => 'nullable|date_format:Y-m-d', 'notes' => 'nullable|string|max:5000'],
    ];

    private const array LINES = ['lines' => 'required|array|min:1|max:100', 'lines.*.description' => 'required|string|max:500', 'lines.*.quantity' => 'required|integer|min:1|max:10000000',
        'lines.*.unit_price' => 'required|integer|min:0|max:100000000', 'lines.*.vat_rate' => 'required|integer|in:0,500,2000'];

    private const array SEARCHED = ['customers' => ['name', 'contact', 'phone', 'mobile', 'email', 'address', 'postcode'], 'staff' => ['name', 'role'], 'jobs' => ['number', 'title', 'site'],
        'quotes' => ['number', 'title'], 'hours' => ['notes'], 'invoices' => ['number', 'notes']];

    private const array FILTERS = ['customers' => [], 'staff' => [], 'jobs' => ['status', 'customer_id', 'staff_id'], 'quotes' => ['status', 'customer_id', 'job_id'],
        'hours' => ['job_id', 'staff_id'], 'invoices' => ['status', 'customer_id', 'job_id']];

    private const array ORDER = ['customers' => [['name', 'asc'], ['id', 'asc']], 'staff' => [['name', 'asc'], ['id', 'asc']], 'jobs' => [['starts_on', 'desc'], ['id', 'desc']],
        'quotes' => [['quoted_on', 'desc'], ['id', 'desc']], 'hours' => [['worked_on', 'desc'], ['id', 'desc']], 'invoices' => [['issued_on', 'desc'], ['id', 'desc']]];

    public function index(Request $request, string $list)
    {
        $table = self::LISTS[$list] ?? throw Refused::access('There is no such list.');

        $access = Access::of($request->user());
        $q = $access->see($table);
        $in = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:20', 'customer_id' => 'nullable|integer', 'job_id' => 'nullable|integer', 'staff_id' => 'nullable|integer']);
        // Searching a column someone can't see would tell them what is in it.
        $may = $access->columns($table);
        $open = fn (string $c) => $may === null || in_array($c, $may, true);
        foreach (['status', 'customer_id', 'job_id', 'staff_id'] as $c) {
            if (isset($in[$c]) && in_array($c, self::FILTERS[$list], true) && $open($c)) {
                $q->where("$table.$c", $in[$c]);
            }
        }
        if (($word = trim($in['q'] ?? '')) !== '') {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $q->where(function ($w) use ($list, $table, $like, $open) {
                foreach (array_filter(self::SEARCHED[$list], $open) as $c) {
                    $w->orWhere("$table.$c", 'like', $like);
                }
                if (in_array('customer_id', self::FILTERS[$list], true)) {
                    $w->orWhereIn("$table.customer_id", fn ($s) => $s->from('customers')->select('id')->where('name', 'like', $like));
                }
            });
        }
        foreach (self::ORDER[$list] as [$column, $way]) {
            $q->orderBy("$table.$column", $way);
        }
        $page = $q->paginate(100);
        if ($table === 'invoices') {
            $credited = DB::table('invoices')->whereIn('credits_id', $page->getCollection()->pluck('id'))->pluck('credits_id')->flip();
            foreach ($page->getCollection() as $r) {
                $r->credited = $credited->has($r->id);
            }
        }
        Labels::add($page->getCollection());

        return $page;
    }

    public function show(Request $request, string $list, int $id)
    {
        $table = self::LISTS[$list] ?? throw Refused::access('There is no such list.');
        $record = Access::of($request->user())->see($table)->where("$table.id", $id)->first();

        // Someone else's record and a missing one look the same from outside.
        $record ?? throw new Refused('There is no such record.', 404);
        Labels::add(collect([$record]));
        if ($table === 'invoices') {
            $record->lines = DB::table('invoice_lines')->where('invoice_id', $id)->orderBy('id')->get();
            $record->credited_by = DB::table('invoices')->where('credits_id', $id)->first(['id', 'number']);
            $record->seller = config('firm');
            $record->bill_to = DB::table('customers')->where('id', $record->customer_id)->first(['name', 'address', 'postcode']);
            $record->credits = $record->credits_id ? DB::table('invoices')->where('id', $record->credits_id)->value('number') : null;
        }

        return response()->json($record);
    }

    public function update(Request $request, string $list, int $id)
    {
        Access::of($request->user())->office();
        $rules = self::EDITABLE[$list] ?? throw Refused::access('This can\'t be edited.');
        $changes = $request->validate(array_map(fn ($r) => "sometimes|$r", $rules));
        $version = $request->validate(['version' => 'required|integer'])['version'];
        Records::edit(self::LISTS[$list], $id, (int) $version, $changes, $request->user()->id);

        return $this->show($request, $list, $id);
    }

    public function addHours(Request $request)
    {
        $access = Access::of($request->user());
        $in = $request->validate(['staff_id' => 'nullable|integer|exists:staff,id', 'job_id' => 'nullable|integer', 'worked_on' => 'required|date_format:Y-m-d|before_or_equal:tomorrow',
            'seconds' => 'required|integer|min:900|max:57600', 'notes' => 'nullable|string|max:1000']);
        $staff = $access->hoursFor($in['staff_id'] ?? null);
        if (isset($in['job_id']) && ! $access->see('work_jobs')->where('work_jobs.id', $in['job_id'])->exists()) {
            throw new Refused('There is no such job.', 404);
        }
        $id = DB::transaction(function () use ($in, $staff, $request) {
            $id = DB::table('hours')->insertGetId(['staff_id' => $staff, 'job_id' => $in['job_id'] ?? null, 'worked_on' => $in['worked_on'], 'seconds' => $in['seconds'], 'notes' => $in['notes'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            Records::remember('hours', $id, 'added', null, $in, $request->user()->id);

            return $id;
        });

        return $this->show($request, 'hours', $id)->setStatusCode(201);
    }

    public function addCustomer(Request $request, Work $work)
    {
        Access::of($request->user())->office();
        $id = $work->customer($request->validate(['name' => 'required|string|max:190'] + self::EDITABLE['customers']), $request->user()->id);

        return $this->show($request, 'customers', $id)->setStatusCode(201);
    }

    public function addJob(Request $request, Work $work)
    {
        Access::of($request->user())->office();
        $in = $request->validate(['customer_id' => 'required|integer|exists:customers,id', 'title' => 'required|string|max:500'] + array_map(fn ($r) => "sometimes|$r", self::EDITABLE['jobs']));

        return $this->show($request, 'jobs', $work->job($in, $request->user()->id))->setStatusCode(201);
    }

    public function addQuote(Request $request, Work $work)
    {
        Access::of($request->user())->office();
        $in = $request->validate(['customer_id' => 'required|integer|exists:customers,id', 'title' => 'required|string|max:500', 'net' => 'required|integer|min:0|max:99999999999',
            'vat_rate' => 'required|integer|in:0,500,2000', 'notes' => 'nullable|string|max:5000']);

        return $this->show($request, 'quotes', $work->quote($in, $request->user()->id))->setStatusCode(201);
    }

    public function acceptQuote(Request $request, Work $work, int $id)
    {
        Access::of($request->user())->office();

        return $this->show($request, 'jobs', $work->accept($id, $request->user()->id));
    }

    public function overview(Request $request)
    {
        return Overview::of(Access::of($request->user()), $request->user()->role === 'owner');
    }

    public function redraftInvoice(Request $request, Invoicing $invoicing, int $id)
    {
        Access::of($request->user())->office();
        $in = $request->validate(['version' => 'required|integer'] + self::LINES);
        $invoicing->redraft($id, (int) $in['version'], $in['lines'], $request->user()->id);

        return $this->show($request, 'invoices', $id);
    }

    public function discardInvoice(Request $request, Invoicing $invoicing, int $id)
    {
        Access::of($request->user())->office();
        $invoicing->discard($id, $request->user()->id);

        return response()->noContent();
    }

    public function draftInvoice(Request $request, Invoicing $invoicing)
    {
        Access::of($request->user())->office();
        $in = $request->validate(['customer_id' => 'required|integer|exists:customers,id', 'job_id' => 'nullable|integer|exists:work_jobs,id'] + self::LINES);
        $id = $invoicing->draft($in['customer_id'], $in['job_id'] ?? null, $in['lines'], $request->user()->id);

        return $this->show($request, 'invoices', $id)->setStatusCode(201);
    }

    public function issueInvoice(Request $request, Invoicing $invoicing, int $id)
    {
        Access::of($request->user())->office();

        return ['number' => $invoicing->issue($id, $request->user()->id)];
    }

    public function creditInvoice(Request $request, Invoicing $invoicing, int $id)
    {
        Access::of($request->user())->office();

        return ['number' => $invoicing->credit($id, $request->user()->id)];
    }

    public function history(Request $request, string $list, int $id)
    {
        Access::of($request->user())->office();
        $this->show($request, $list, $id);
        // Changes to staff can hold pay rates.
        $list === 'staff' ? Access::of($request->user())->owner() : null;

        $rows = DB::table('history')->leftJoin('users', 'users.id', '=', 'history.user_id')->where('record_table', self::LISTS[$list])->where('record_id', $id)
            ->orderBy('history.id')->get(['history.action', 'history.before', 'history.after', 'history.at', 'users.name as by']);

        return $rows->each(function ($h) {
            foreach (['before', 'after'] as $side) {
                $values = json_decode($h->$side ?? 'null');
                // Names say more than ids; the ids stay in the table.
                $h->$side = $values === null ? null : array_diff_key((array) Labels::add(collect([$values]))->first(), array_flip(array_column(Labels::LINKS, 0)));
            }
        });
    }

    public function export(Request $request)
    {
        $path = tempnam(sys_get_temp_dir(), 'export');
        Export::write(Access::of($request->user()), $path);

        return response()->download($path, 'office-'.today()->toDateString().'.xlsx')->deleteFileAfterSend();
    }
}
