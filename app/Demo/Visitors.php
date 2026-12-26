<?php

namespace App\Demo;

use App\Office\Refused;
use Illuminate\Support\Facades\File;

/** One folder per visitor of the public demo: a database of their own and the workbooks they brought in. The cookie names the folder. */
final class Visitors
{
    public const string COOKIE = 'demo_visitor';

    /** @var resource|null held until the process has answered, so that a copy in use is never replaced */
    private static $inUse = null;

    public ?string $folder = null;

    private function root(): string
    {
        return config('demo.folder').'/visitors';
    }

    /** Points $this->folder at the copy this cookie belongs to. 'none': not a cookie of ours; 'gone': it was, but the copy has been replaced. */
    public function open(mixed $cookie): string
    {
        if (! is_string($cookie) || ! preg_match('~\A([a-f0-9]{32})\.([a-f0-9]{64})\z~', $cookie, $m)) {
            return 'none';
        }
        if (! hash_equals($this->sign($m[1]), $m[2])) {
            return 'none';
        }
        $folder = $this->root()."/$m[1]";
        $lock = @fopen("$folder/lock", 'r');
        if (! $lock || ! flock($lock, LOCK_SH) || ! is_file("$folder/office.sqlite")) {
            return 'gone';
        }
        touch("$folder/lock");
        self::$inUse = $lock;
        $this->folder = $folder;

        return 'open';
    }

    /** Makes a new copy, opens it and returns its cookie. */
    public function create(): string
    {
        File::ensureDirectoryExists($this->root());
        $gate = fopen(config('demo.folder').'/gate', 'c');
        flock($gate, LOCK_EX); // one at a time, or two visitors would both take the last place
        $this->makeRoom();
        $id = bin2hex(random_bytes(16));
        $folder = $this->root()."/$id";
        mkdir($folder, 0700);
        copy(config('demo.folder').'/template.sqlite', "$folder/office.sqlite") ?: throw new \RuntimeException('Run php artisan demo:prepare first.');
        File::copyDirectory(config('demo.folder').'/template-files', "$folder/files");
        touch("$folder/lock");
        fclose($gate);
        $cookie = "$id.".$this->sign($id);
        $this->open($cookie);

        return $cookie;
    }

    /** Starting again: the visitor's own old copy goes at once. */
    public function leave(): void
    {
        if ($this->folder !== null) {
            flock(self::$inUse, LOCK_UN);
            $this->remove($this->folder);
            $this->folder = null;
        }
    }

    public function isFull(): bool
    {
        return array_sum(array_map(fn ($f) => $f->getSize(), File::allFiles($this->folder))) > config('demo.bytes');
    }

    private function makeRoom(): void
    {
        $seen = [];
        foreach (glob($this->root().'/*/lock') as $lock) {
            $seen[dirname($lock)] = @filemtime($lock) ?: 0;
        }
        asort($seen);
        $over = count($seen) - config('demo.most') + 1;
        foreach ($seen as $folder => $last) {
            if ($over <= 0) {
                return;
            }
            if ($last < time() - config('demo.idle') && $this->remove($folder)) {
                $over--;
            }
        }
        if ($over > 0) {
            throw new Refused('Every copy of the demo is in use right now. Try again in a few minutes.', 503);
        }
    }

    private function remove(string $folder): bool
    {
        $lock = @fopen("$folder/lock", 'r');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return false; // a request is still working in it
        }

        return File::deleteDirectory($folder);
    }

    private function sign(string $id): string
    {
        return hash_hmac('sha256', "demo visitor $id", config('app.key'));
    }
}
