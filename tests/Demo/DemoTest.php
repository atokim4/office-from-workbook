<?php

namespace Tests\Demo;

use App\Http\Middleware\DemoVisitor;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The public demo over real HTTP: a server of its own with DEMO=1, room for 3 copies, and visitors with their own cookies. */
class DemoTest extends TestCase
{
    private const string KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

    private static string $folder;

    private static int $port;

    /** @var resource */
    private static $server;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        self::$folder = sys_get_temp_dir().'/demo-'.bin2hex(random_bytes(4));
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $env = ['DEMO' => '1', 'DEMO_FOLDER' => self::$folder, 'DEMO_MOST' => '3', 'DEMO_BYTES' => '1000000', 'APP_KEY' => self::KEY, 'APP_ENV' => 'local', 'APP_DEBUG' => 'false',
            'PHP_CLI_SERVER_WORKERS' => '4', 'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'DB_CONNECTION' => 'sqlite', 'LOG_CHANNEL' => 'null'] + getenv();
        $null = ['file', '/dev/null', 'w'];
        $prepare = proc_open([PHP_BINARY, "$root/artisan", 'demo:prepare'], [['file', '/dev/null', 'r'], $null, $null], $_, $root, $env);
        self::assertSame(0, proc_close($prepare));
        self::$server = proc_open(['setsid', PHP_BINARY, '-d', 'memory_limit=128M', '-S', '127.0.0.1:'.self::$port, "$root/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"],
            [['file', '/dev/null', 'r'], $null, $null], $_, "$root/public", $env);
        for ($i = 0; $i < 100 && ! @fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(50_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        posix_kill(-proc_get_status(self::$server)['pid'], SIGTERM); // the server and its workers
        proc_close(self::$server);
        File::deleteDirectory(self::$folder);
    }

    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(self::$folder.'/visitors');
    }

    /** @return array{0: int, 1: mixed} */
    private function ask(CookieJar $jar, string $method, string $path, array $options = []): array
    {
        $token = $jar->getCookieByName('XSRF-TOKEN')?->getValue() ?? '';
        $r = (new Client(['base_uri' => 'http://127.0.0.1:'.self::$port, 'http_errors' => false]))->request($method, "/api/$path",
            $options + ['cookies' => $jar, 'headers' => ['Accept' => 'application/json', 'X-XSRF-TOKEN' => urldecode($token)]]);
        $body = (string) $r->getBody();

        return [$r->getStatusCode(), json_decode($body, true) ?? $body];
    }

    private function visitor(string $role = 'owner'): CookieJar
    {
        $jar = new CookieJar;
        $this->assertSame([200, $role], [($a = $this->ask($jar, 'POST', 'demo/session', ['json' => ['role' => $role]]))[0], $a[1]['role'] ?? $a[1]]);

        return $jar;
    }

    private static function id(CookieJar $jar): string
    {
        return strtok($jar->getCookieByName('demo_visitor')->getValue(), '.');
    }

    private static function lock(CookieJar $jar): string
    {
        return self::$folder.'/visitors/'.self::id($jar).'/lock';
    }

    private function with(CookieJar $jar, string $visitor): CookieJar
    {
        $other = new CookieJar;
        foreach ($jar->toArray() as $c) {
            $other->setCookie(new SetCookie($c['Name'] === 'demo_visitor' ? ['Value' => $visitor] + $c : $c));
        }

        return $other;
    }

    public function test_one_visitor_never_meets_another(): void
    {
        [$a, $b] = [$this->visitor(), $this->visitor()];
        [$status, $customer] = $this->ask($a, 'POST', 'customers', ['json' => ['name' => 'Only In A']]);
        $this->assertContains($status, [200, 201]);
        $names = fn ($jar) => array_column($this->ask($jar, 'GET', 'customers?q=Only')[1]['data'], 'name');
        $this->assertSame([['Only In A'], []], [$names($a), $names($b)]);
        $this->assertSame(404, $this->ask($b, 'GET', "customers/{$customer['id']}")[0]);
        $this->assertGreaterThanOrEqual(400, $this->ask($b, 'PATCH', "customers/{$customer['id']}", ['json' => ['name' => 'B was here', 'version' => 1]])[0]);
        $this->assertSame(['Only In A'], $names($a));

        // files and workbooks
        [$status, $import] = $this->ask($a, 'POST', 'demo/workbooks/thornbeck');
        $this->assertSame(200, $status);
        $this->assertSame(200, $this->ask($a, 'POST', "imports/{$import['id']}/preview")[0]);
        $this->assertNotSame(200, $this->ask($b, 'POST', "imports/{$import['id']}/preview")[0]);
        $this->assertSame([2, 1], array_map(fn ($jar) => count(glob(dirname(self::lock($jar)).'/files/imports/*')), [$a, $b]));
        $sheets = function (CookieJar $jar): string {
            [$status, $xlsx] = $this->ask($jar, 'GET', 'export');
            $this->assertSame(200, $status);
            file_put_contents($path = tempnam(sys_get_temp_dir(), 'x'), $xlsx);
            $zip = new \ZipArchive;
            $zip->open($path);
            $all = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $all .= $zip->getFromIndex($i);
            }

            return $all;
        };
        $this->assertStringContainsString('Only In A', $sheets($a));
        $this->assertStringNotContainsString('Only In A', $sheets($b));
    }

    public function test_a_session_is_worth_nothing_in_another_copy(): void
    {
        [$a, $b] = [$this->visitor(), $this->visitor('worker')];
        $mixed = $this->with($a, $b->getCookieByName('demo_visitor')->getValue());
        $this->assertSame(401, $this->ask($mixed, 'GET', 'session')[0]);
        $this->assertSame(401, $this->ask($mixed, 'GET', 'customers')[0]);
    }

    /** @return array<string, array{0: string}> */
    public static function badCookies(): array
    {
        $signed = fn (string $id) => "$id.".hash_hmac('sha256', "demo visitor $id", self::KEY);

        return ['forged' => ['{A}.'.str_repeat('0', 64)], 'no signature' => ['{A}'], 'a path with a true signature' => [$signed('../visitors/{A}')],
            'a parent folder' => [$signed('..')], 'empty' => [''], 'line break' => ["{SIGNED}\n"], 'another key' => ['{A}.'.hash_hmac('sha256', 'demo visitor {A}', 'x')]];
    }

    #[DataProvider('badCookies')]
    public function test_a_cookie_that_is_not_ours_opens_nothing(string $cookie): void
    {
        $a = $this->visitor();
        $id = self::id($a);
        $cookie = str_contains($cookie, '../visitors/') ? "../visitors/$id.".hash_hmac('sha256', "demo visitor ../visitors/$id", self::KEY)
            : strtr($cookie, ['{SIGNED}' => $a->getCookieByName('demo_visitor')->getValue(), '{A}' => $id]);
        $cookies = 'demo_visitor='.rawurlencode($cookie);
        foreach ($a->toArray() as $c) {
            $c['Name'] === 'demo_visitor' || $cookies .= "; $c[Name]=$c[Value]";
        }
        $r = (new Client(['http_errors' => false]))->get('http://127.0.0.1:'.self::$port.'/api/session', ['headers' => ['Accept' => 'application/json', 'Cookie' => $cookies]]);
        $this->assertSame(401, $r->getStatusCode());
        $this->assertCount(1, glob(self::$folder.'/visitors/*'));
    }

    public function test_no_files_passwords_or_logins_in_the_demo(): void
    {
        $a = $this->visitor();
        $file = ['multipart' => [['name' => 'workbook', 'contents' => file_get_contents(base_path('practice/books/1-tidy.xlsx')), 'filename' => 'mine.xlsx']]];
        $token = urldecode($a->getCookieByName('XSRF-TOKEN')->getValue());
        foreach (['imports', 'imports/', '/imports', 'imports?x=1'] as $path) {
            $this->assertContains($this->ask($a, 'POST', $path, $file + ['headers' => ['Accept' => 'application/json', 'X-XSRF-TOKEN' => $token]])[0], [403, 404, 405], $path);
        }
        $this->assertSame(403, $this->ask($a, 'POST', 'imports', $file + ['headers' => ['Accept' => 'application/json', 'X-XSRF-TOKEN' => $token]])[0]);
        $this->assertCount(1, glob(dirname(self::lock($a)).'/files/imports/*'));
        $me = $this->ask($a, 'GET', 'session')[1]['id'];
        $this->assertSame(403, $this->ask($a, 'POST', 'logins', ['json' => ['name' => 'x', 'email' => 'x@larkmoor.example', 'role' => 'owner', 'password' => 'long enough 1']])[0]);
        $this->assertSame(403, $this->ask($a, 'PATCH', "logins/$me", ['json' => ['password' => 'long enough 1']])[0]);
        $this->assertSame(403, $this->ask($a, 'DELETE', 'logins/2')[0]);
        $this->assertSame(403, $this->ask($a, 'POST', 'session', ['json' => ['email' => 'maeve@larkmoor.example', 'password' => 'larkmoor-demo']])[0]);
        $this->assertSame(404, $this->ask($a, 'POST', 'demo/workbooks/..%2F..%2Fcomposer.json')[0]);
        foreach (['office', 'worker'] as $role) {
            $this->assertSame(403, $this->ask($this->visitor($role), 'POST', 'demo/workbooks/thornbeck')[0]);
        }
    }

    public function test_room_is_made_from_the_longest_idle_copy_only(): void
    {
        $jars = [$this->visitor(), $this->visitor(), $this->visitor()];
        $late = new CookieJar;
        [$status, $said] = $this->ask($late, 'POST', 'demo/session', ['json' => ['role' => 'owner']]);
        $this->assertSame([503, 3], [$status, count(glob(self::$folder.'/visitors/*'))], json_encode($said));

        // All three idle, the oldest with a request still running: the next oldest goes.
        foreach ([3000, 2000, 1000] as $i => $ago) {
            touch(self::lock($jars[$i]), time() - $ago);
        }
        $working = fopen(self::lock($jars[0]), 'r');
        flock($working, LOCK_SH);
        $this->assertSame(200, $this->ask($late, 'POST', 'demo/session', ['json' => ['role' => 'owner']])[0]);
        fclose($working);
        $this->assertSame([true, false, true], array_map(fn ($j) => is_dir(dirname(self::lock($j))), $jars));

        // Whose copy went gets a sentence, then a fresh one.
        [$status, $said] = $this->ask($jars[1], 'GET', 'customers');
        $this->assertSame([401, true], [$status, $said['gone'] ?? null]);
        $this->assertNull($jars[1]->getCookieByName('demo_visitor')?->getValue() ?: null);
        $this->assertSame(200, $this->ask($jars[1], 'POST', 'demo/session', ['json' => ['role' => 'office']])[0]);
    }

    public function test_starting_again_and_the_size_of_a_copy(): void
    {
        $a = $this->visitor();
        $this->ask($a, 'POST', 'customers', ['json' => ['name' => 'Only In A']]);
        $old = self::id($a);
        $this->assertSame(200, $this->ask($a, 'POST', 'demo/session', ['json' => ['role' => 'office']])[0]);
        $this->assertSame($old, self::id($a), 'another role keeps the copy');
        $this->assertCount(1, $this->ask($a, 'GET', 'customers?q=Only')[1]['data']);

        file_put_contents(dirname(self::lock($a)).'/files/big', str_repeat('x', 1_000_000));
        $this->assertSame(403, $this->ask($a, 'POST', 'customers', ['json' => ['name' => 'Too much']])[0]);
        $this->assertSame(200, $this->ask($a, 'POST', 'demo/session', ['json' => ['role' => 'owner', 'fresh' => true]])[0]);
        $this->assertNotSame($old, self::id($a));
        $this->assertSame([], $this->ask($a, 'GET', 'customers?q=Only')[1]['data']);
        $this->assertCount(1, glob(self::$folder.'/visitors/*'));
    }

    public function test_the_calendar_stands_still_and_pages_need_no_copy(): void
    {
        $jar = new CookieJar;
        $page = (string) (new Client)->get('http://127.0.0.1:'.self::$port.'/jobs', ['cookies' => $jar])->getBody();
        $this->assertStringContainsString('content="2026-12-28"', $page);
        $this->assertSame([401, 0], [$this->ask($jar, 'GET', 'customers')[0], count(glob(self::$folder.'/visitors/*'))]);
        $a = $this->visitor();
        [$status, $quote] = $this->ask($a, 'POST', 'quotes', ['json' => ['customer_id' => $this->ask($a, 'GET', 'customers')[1]['data'][0]['id'], 'title' => 'x', 'net' => 100, 'vat_rate' => 2000]]);
        $this->assertLessThan(300, $status, json_encode($quote));
        $this->assertSame('2026-12-28', $this->ask($a, 'GET', "quotes/{$quote['id']}")[1]['quoted_on']);
        $this->assertGreaterThan(time() + 3600, $a->getCookieByName('XSRF-TOKEN')->getExpires());
    }

    public function test_without_a_copy_there_is_no_database_behind_a_request(): void
    {
        config(['demo.on' => true, 'demo.folder' => self::$folder]);
        $seen = (new DemoVisitor)->handle(Request::create('/'), fn () => response(config('database.connections.sqlite.database').' '.config('session.driver').' '.config('cache.default')));
        $this->assertSame(':memory: array array', $seen->getContent());
    }

    public function test_without_the_setting_there_is_no_demo(): void
    {
        $this->postJson('/api/demo/session', ['role' => 'owner'])->assertNotFound();
        $this->get('/')->assertDontSee('demo-today')->assertCookieMissing('demo_visitor');
    }
}
