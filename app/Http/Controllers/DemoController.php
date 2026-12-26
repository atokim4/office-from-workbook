<?php

namespace App\Http\Controllers;

use App\Import\ImportService;
use App\Models\User;
use App\Office\Access;
use App\Office\Refused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The public demo's own routes: sign in with one click, and workbooks that are ours instead of an upload. */
class DemoController
{
    public function enter(Request $request)
    {
        $role = $request->validate(['role' => 'required|in:owner,office,worker'])['role'];
        Auth::login(User::query()->where('role', $role)->orderBy('id')->firstOrFail());
        $request->session()->regenerate();

        return (new SessionController)->show($request);
    }

    public function index(Request $request)
    {
        Access::of($request->user())->owner();

        return array_map(fn ($key, $w) => ['key' => $key, 'name' => $w[1], 'about' => $w[2]], array_keys(config('demo.workbooks')), config('demo.workbooks'));
    }

    public function show(Request $request, string $key)
    {
        Access::of($request->user())->owner();
        [$path, $name] = $this->find($key);

        return response()->download($path, $name);
    }

    public function import(Request $request, string $key, ImportService $imports)
    {
        Access::of($request->user())->owner();
        [$path, $name] = $this->find($key);

        return $imports->upload($path, $name, $request->user()->id);
    }

    /** @return array{0: string, 1: string} */
    private function find(string $key): array
    {
        $w = config('demo.workbooks')[$key] ?? throw new Refused('There is no such workbook.', 404);

        return [base_path($w[0]), $w[1]];
    }
}
