<?php

namespace Tests\Office;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Import\ImportCase;

/** Quote to job to invoice, logins and searching, over HTTP. */
class FlowTest extends ImportCase
{
    protected array $exceptTables = ['migrations', 'import_gate', 'number_series'];

    private User $owner;

    private User $worker;

    private int $import;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->import] = $this->import(self::book('1-tidy'));
        $this->owner = $this->login('owner');
        $this->worker = $this->login('worker', 'Tomasz Wilk');
        $this->actingAs($this->owner);
    }

    private function login(string $role, ?string $staff = null): User
    {
        $u = new User(['name' => $role, 'email' => "$role@larkmoor.example", 'password' => 'correct horse']);
        $u->role = $role;
        $u->staff_id = $staff ? DB::table('staff')->where('name', $staff)->value('id') : null;
        $u->save();

        return $u;
    }

    private function newQuote(int $net = 10003): array
    {
        $customer = $this->postJson('/api/customers', ['name' => 'Quillfeather Books'])->assertCreated()->json('id');

        return $this->postJson('/api/quotes', ['customer_id' => $customer, 'title' => 'Shop lights', 'net' => $net, 'vat_rate' => 2000])->assertCreated()->json();
    }

    public function test_a_quote_becomes_one_job_and_the_job_one_invoice(): void
    {
        $quote = $this->newQuote();
        $this->assertSame([10003, 2001, 12004], [$quote['net'], $quote['vat'], $quote['gross']]);
        $job = $this->postJson("/api/quotes/{$quote['id']}/accept")->assertOk()->json();
        $this->assertSame([10003, 'net', 'Quillfeather Books', 'booked'], [$job['price'], $job['price_basis'], $job['customer'], $job['status']]);
        $this->postJson("/api/quotes/{$quote['id']}/accept")->assertOk()->assertJson(['id' => $job['id']]);
        $this->getJson("/api/quotes/{$quote['id']}")->assertJson(['status' => 'accepted', 'job' => $job['number']]);
        $this->getJson("/api/jobs/{$job['id']}/history")->assertJson([['action' => 'added', 'by' => 'owner', 'after' => ['customer' => 'Quillfeather Books']]])->assertJsonMissingPath('0.after.customer_id');

        $this->patchJson("/api/jobs/{$job['id']}", ['version' => $job['version'], 'status' => 'done'])->assertOk();
        $line = ['description' => 'Shop lights', 'quantity' => 1000, 'unit_price' => 10003, 'vat_rate' => 2000];
        $draft = $this->postJson('/api/invoices', ['customer_id' => $job['customer_id'], 'job_id' => $job['id'], 'lines' => [$line]])->assertCreated()->json();
        $this->patchJson("/api/invoices/{$draft['id']}", ['version' => $draft['version'], 'status' => 'paid'])->assertUnprocessable();
        $draft = $this->putJson("/api/invoices/{$draft['id']}/lines", ['version' => $draft['version'], 'lines' => [$line, [...$line, 'unit_price' => 500, 'vat_rate' => 500]]])->assertOk()->json();
        $this->putJson("/api/invoices/{$draft['id']}/lines", ['version' => $draft['version'] - 1, 'lines' => [$line]])->assertUnprocessable();
        $this->assertSame([10503, 2026, 12529], [$draft['net'], $draft['vat'], $draft['gross']]);
        $number = $this->postJson("/api/invoices/{$draft['id']}/issue")->assertOk()->json('number');
        $this->getJson("/api/jobs/{$job['id']}")->assertJson(['status' => 'invoiced']);
        $this->putJson("/api/invoices/{$draft['id']}/lines", ['version' => $draft['version'] + 1, 'lines' => [$line]])->assertUnprocessable();
        $this->deleteJson("/api/invoices/{$draft['id']}")->assertUnprocessable();
        $credit = $this->postJson("/api/invoices/{$draft['id']}/credit")->assertOk()->json('number');
        $this->getJson("/api/invoices/{$draft['id']}")->assertJson(['number' => $number, 'credited_by' => ['number' => $credit]]);
    }

    public function test_a_discarded_draft_leaves_no_gap(): void
    {
        $customer = DB::table('customers')->value('id');
        $lines = [['description' => 'Work', 'quantity' => 1500, 'unit_price' => 3333, 'vat_rate' => 0]];
        [$a, $b] = array_map(fn () => $this->postJson('/api/invoices', ['customer_id' => $customer, 'lines' => $lines])->json('id'), [1, 2]);
        $this->deleteJson("/api/invoices/$a")->assertNoContent();
        $next = DB::table('number_series')->where('name', 'invoice')->value('next');
        $this->assertSame(sprintf('LE-%04d', $next), $this->postJson("/api/invoices/$b/issue")->json('number'));
        $this->assertSame('discarded', DB::table('history')->where('record_table', 'invoices')->where('record_id', $a)->orderByDesc('id')->value('action'));
    }

    public function test_a_number_the_old_workbook_used_is_stepped_over(): void
    {
        $next = DB::table('number_series')->where('name', 'quote')->value('next');
        DB::table('quotes')->insert(['number' => sprintf('LQ-%04d', $next), 'customer_id' => DB::table('customers')->value('id')]);
        $this->assertSame(sprintf('LQ-%04d', $next + 1), $this->newQuote()['number']);
    }

    public function test_a_declined_quote_does_not_become_a_job(): void
    {
        $quote = $this->newQuote();
        $this->patchJson("/api/quotes/{$quote['id']}", ['version' => $quote['version'], 'status' => 'declined'])->assertOk();
        $this->postJson("/api/quotes/{$quote['id']}/accept")->assertUnprocessable();
        $this->assertSame(0, DB::table('work_jobs')->where('title', 'Shop lights')->count());
    }

    public function test_searching_takes_signs_as_they_are_and_never_tells_a_worker_what_they_cannot_see(): void
    {
        $this->assertSame(0, $this->getJson('/api/customers?q=%25')->assertOk()->json('total'));
        $this->assertSame(1, $this->getJson('/api/customers?q=kestrel')->json('total'));
        $this->assertGreaterThan(0, $this->getJson('/api/jobs?q=kestrel')->json('total'));

        $mine = DB::table('work_jobs')->where('staff_id', $this->worker->staff_id);
        $other = DB::table('work_jobs')->where('staff_id', '<>', $this->worker->staff_id)->first();
        $this->actingAs($this->worker);
        $this->assertSame((clone $mine)->count(), $this->getJson('/api/jobs')->json('total'));
        $this->assertSame(0, $this->getJson("/api/jobs?q={$other->number}")->json('total'));
        // A worker can't see who a customer's email belongs to, so it can't be searched for either.
        DB::table('customers')->update(['email' => 'zebra@larkmoor.example', 'notes' => 'zebra']);
        $this->assertSame(0, $this->getJson('/api/customers?q=zebra')->json('total'));
        // A filter on a column outside their list is ignored, not answered.
        $this->assertSame((clone $mine)->count(), $this->getJson("/api/jobs?staff_id={$other->staff_id}")->json('total'));
    }

    public function test_logins(): void
    {
        $new = ['name' => 'Priti', 'email' => 'priti@larkmoor.example', 'role' => 'worker', 'password' => 'ten letters or more'];
        $this->postJson('/api/logins', $new)->assertUnprocessable();
        $priti = DB::table('staff')->where('name', 'Priti Nair')->value('id');
        $id = $this->postJson('/api/logins', [...$new, 'staff_id' => $priti])->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->postJson('/api/logins', [...$new, 'email' => 'second@larkmoor.example', 'staff_id' => $priti])->assertUnprocessable();
        $this->patchJson("/api/logins/{$this->owner->id}", ['role' => 'office'])->assertUnprocessable();
        $this->deleteJson("/api/logins/{$this->owner->id}")->assertUnprocessable();

        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
        $this->patchJson("/api/logins/$id", ['password' => 'another long one'])->assertOk();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $id)->count());

        // Their staff records can't be pulled out from under them.
        $this->postJson("/api/imports/{$this->import}/undo")->assertUnprocessable();
        $this->deleteJson("/api/logins/$id")->assertNoContent();
    }

    public function test_signing_in(): void
    {
        $this->app['auth']->forgetGuards();
        $try = fn (string $password) => $this->postJson('/api/session', ['email' => 'worker@larkmoor.example', 'password' => $password]);
        $try('wrong')->assertUnprocessable();
        $this->getJson('/api/session')->assertUnauthorized();
        $try('correct horse')->assertOk()->assertJson(['role' => 'worker'])->assertJsonMissingPath('password');
        $this->getJson('/api/session')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        foreach (range(1, 5) as $_) {
            $try('wrong')->assertUnprocessable();
        }
        $try('correct horse')->assertStatus(429);
    }

    public function test_a_finished_import_shows_what_was_stored(): void
    {
        $page = $this->getJson("/api/imports/{$this->import}")->assertOk();
        $this->assertSame($page->json('counts.rows'), count($page->json('rows')));
        $this->assertNotNull($page->json('rows.0.record_id'));
        $this->getJson('/api/imports/999999')->assertNotFound();
    }

    public function test_the_overview_counts_only_what_is_owed(): void
    {
        $owed = fn () => $this->getJson('/api/overview')->assertOk()->json('owed.gross');
        $expected = (int) DB::table('invoices')->where('status', 'sent')->sum('gross');
        $this->assertSame($expected, $owed());
        $customer = DB::table('customers')->value('id');
        $id = $this->postJson('/api/invoices', ['customer_id' => $customer, 'lines' => [['description' => 'Work', 'quantity' => 1000, 'unit_price' => 1000, 'vat_rate' => 0]]])->json('id');
        $this->assertSame($expected, $owed());
        $this->postJson("/api/invoices/$id/issue");
        $this->assertSame($expected + 1000, $owed());
        $this->postJson("/api/invoices/$id/credit");
        $this->assertSame($expected, $owed());
        $list = collect($this->getJson("/api/invoices?customer_id=$customer")->json('data'))->pluck('credited', 'id');
        $this->assertSame([$id], $list->filter()->keys()->all());
    }
}
