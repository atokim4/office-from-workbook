<?php

namespace Tests\Office;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Import\ImportCase;

/** Every API route, asked by every role. A new route fails here until someone decides who may use it. */
class RoutesTest extends ImportCase
{
    protected array $exceptTables = ['migrations', 'import_gate', 'number_series'];

    /** route => roles that may use it */
    private const array MAY = [
        'GET session' => ['owner', 'office', 'worker'], 'DELETE session' => ['owner', 'office', 'worker'],
        'GET imports' => ['owner'], 'POST imports' => ['owner'], 'POST imports/{id}/preview' => ['owner'], 'POST imports/{id}/commit' => ['owner'],
        'POST imports/{id}/answer' => ['owner'], 'POST imports/{id}/undo' => ['owner'],
        'GET imports/{id}' => ['owner'], 'GET logins' => ['owner'], 'POST logins' => ['owner'], 'PATCH logins/{id}' => ['owner'], 'DELETE logins/{id}' => ['owner'],
        'GET overview' => ['owner', 'office'], 'POST customers' => ['owner', 'office'], 'POST jobs' => ['owner', 'office'], 'POST quotes' => ['owner', 'office'],
        'POST quotes/{id}/accept' => ['owner', 'office'], 'PUT invoices/{id}/lines' => ['owner', 'office'], 'DELETE invoices/{id}' => ['owner', 'office'],
        'GET export' => ['owner', 'office', 'worker'], 'POST hours' => ['owner', 'office', 'worker'],
        'POST invoices' => ['owner', 'office'], 'POST invoices/{id}/issue' => ['owner', 'office'], 'POST invoices/{id}/credit' => ['owner', 'office'],
        'GET {list}' => ['owner', 'office', 'worker'], 'GET {list}/{id}' => ['owner', 'office', 'worker'],
        'GET {list}/{id}/history' => ['owner', 'office'], 'PATCH {list}/{id}' => ['owner', 'office'],
    ];

    private array $users;

    private int $import;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->import] = $this->import(self::book('1-tidy'));
        foreach (['owner' => null, 'office' => null, 'worker' => 'Tomasz Wilk'] as $role => $name) {
            $u = new User(['name' => $role, 'email' => "$role@larkmoor.example", 'password' => 'correct horse']);
            $u->role = $role;
            $u->staff_id = $name ? DB::table('staff')->where('name', $name)->value('id') : null;
            $u->save();
            $this->users[$role] = $u;
        }
    }

    protected function tearDown(): void
    {
        DB::table('users')->delete(); // before staff is emptied for the next test
        parent::tearDown();
    }

    public function test_every_route_is_closed_to_everyone_not_named(): void
    {
        $seen = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $uri = substr($route->uri(), 4);
            $method = $route->methods()[0];
            if ("$method $uri" === 'POST session') {
                continue;
            }
            $seen[] = "$method $uri";
            $url = '/api/'.strtr($uri, ['{list}' => 'jobs', '{id}' => (string) DB::table('work_jobs')->where('number', '2001')->value('id')]);
            $this->app['auth']->forgetGuards();
            $this->json($method, $url)->assertUnauthorized();
            foreach ($this->users as $role => $user) {
                if (! in_array($role, self::MAY["$method $uri"] ?? [], true)) {
                    $this->assertSame(403, $this->actingAs($user)->json($method, $url)->status(), "$role: $method $uri");
                }
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::MAY), $seen);
    }

    public function test_a_worker_never_gets_others_records_or_any_money(): void
    {
        $me = $this->users['worker'];
        $this->actingAs($me);
        foreach (['staff', 'quotes', 'invoices', 'imports', 'users', 'history'] as $list) {
            $this->getJson("/api/$list")->assertForbidden();
            $list === 'imports' ?: $this->getJson("/api/$list/1")->assertForbidden();
        }
        foreach (['jobs' => 'work_jobs', 'hours' => 'hours'] as $list => $table) {
            $body = $this->getJson("/api/$list")->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('~price|rate|extra|net"|gross|import_id~', $body);
            foreach (DB::table($table)->get(['id', 'staff_id']) as $r) {
                $this->getJson("/api/$list/{$r->id}")->assertStatus((int) $r->staff_id === $me->staff_id ? 200 : 404);
            }
        }
    }

    public function test_a_worker_adds_only_their_own_hours_on_their_own_jobs(): void
    {
        $me = $this->users['worker'];
        $mine = DB::table('work_jobs')->where('staff_id', $me->staff_id)->value('id');
        $other = DB::table('work_jobs')->where('staff_id', '<>', $me->staff_id)->first();
        $hours = ['worked_on' => today()->toDateString(), 'seconds' => 27000];
        $this->actingAs($me);

        $this->postJson('/api/hours', [...$hours, 'job_id' => $mine, 'staff_id' => $other->staff_id])->assertCreated()->assertJson(['staff_id' => $me->staff_id]);
        $this->postJson('/api/hours', [...$hours, 'job_id' => $other->id])->assertNotFound();
    }

    public function test_an_owner_imports_over_http(): void
    {
        $this->actingAs($this->users['owner']);
        $file = new \Illuminate\Http\UploadedFile(self::book('5-layout'), 'office.xlsx', null, null, true);
        $id = $this->post('/api/imports', ['workbook' => $file])->assertOk()->json('id');
        $page = $this->postJson("/api/imports/$id/preview")->assertOk();
        $this->postJson("/api/imports/$id/commit", ['digest' => str_repeat('0', 64)])->assertUnprocessable();
        $this->postJson("/api/imports/$id/commit", ['digest' => $page->json('digest')])->assertOk()->assertJson(['counts' => $page->json('counts')]);
        $this->postJson("/api/imports/$id/undo")->assertNoContent();
        $this->postJson("/api/imports/$id/undo")->assertUnprocessable()->assertJson(['message' => 'Only a finished import can be undone.']);
    }
}
