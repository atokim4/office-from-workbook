<?php

namespace App\Http\Middleware;

use App\Demo\Visitors;
use App\Office\Refused;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Cookie;

/** Demo only: chooses the visitor's own database before session and login start, because those are in it too. */
class DemoVisitor
{
    public function handle(Request $request, Closure $next)
    {
        if (! config('demo.on')) {
            return $next($request);
        }
        $this->stopTheCalendar();
        if ($request->headers->get('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }
        // Without a copy of their own a visitor reaches no stored data at all.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array', 'cache.default' => 'array']);

        $visitors = new Visitors;
        $cookie = null;
        $state = $visitors->open($request->cookies->get(Visitors::COOKIE));
        if ($request->isMethod('POST') && $request->is('api/demo/session')) {
            if ($state === 'open' && $request->boolean('fresh')) {
                $visitors->leave();
                $state = 'none';
            }
            try {
                $cookie = $state === 'open' ? null : $visitors->create();
            } catch (Refused $e) {
                return $e->render();
            }
        } elseif ($state === 'gone' && $request->is('api/*')) {
            return response()->json(['message' => 'Your copy of the demo was cleared because it wasn\'t used for a while. Choose who you are to start with a fresh one.', 'gone' => true], 401)
                ->withCookie($this->cookie('', 1));
        }
        if ($visitors->folder !== null) {
            if (! $request->isMethodSafe() && ! $request->is('api/demo/session', 'api/session') && $visitors->isFull()) {
                return (new Refused('This copy of the demo is full. Sign out and start with a fresh one.', 403))->render();
            }
            config(['database.connections.sqlite.database' => "$visitors->folder/office.sqlite", 'filesystems.disks.local.root' => "$visitors->folder/files", 'session.driver' => 'database']);
        }
        $response = $next($request);
        if ($cookie !== null) {
            $response->headers->setCookie($this->cookie($cookie, 0));
        }

        return $response;
    }

    /** The workbook's dates stay "this week". Cookies still have to live by the browser's clock, so the session gets the difference on top. */
    private function stopTheCalendar(): void
    {
        $real = Carbon::now();
        $shown = Carbon::parse(config('demo.today'))->setTimeFrom($real);
        config(['session.lifetime' => config('session.lifetime') + max(0, (int) ceil($shown->diffInMinutes($real, false)))]);
        Carbon::setTestNow($shown);
    }

    private function cookie(string $value, int $expires): Cookie
    {
        return Cookie::create(Visitors::COOKIE, $value, $expires, '/', null, (bool) config('session.secure'), true, false, Cookie::SAMESITE_LAX);
    }
}
