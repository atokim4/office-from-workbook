<?php

namespace App\Http\Controllers;

use App\Demo\Demo;
use App\Office\Refused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class SessionController
{
    public function store(Request $request)
    {
        Demo::closed('This demo has no passwords. Choose who you want to be.');
        $login = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login|'.strtolower($login['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new Refused('Too many attempts. Try again in a minute.', 429);
        }
        if (! Auth::attempt($login)) {
            RateLimiter::hit($key);
            throw new Refused('This email and password don\'t match.');
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return $this->show($request);
    }

    public function show(Request $request)
    {
        return $request->user()->only(['id', 'name', 'role', 'staff_id']);
    }

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
