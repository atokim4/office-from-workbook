<?php

namespace App\Http\Controllers;

use App\Demo\Demo;
use App\Models\User;
use App\Office\Access;
use App\Office\Refused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Who may sign in, and as what. Owner only. */
class LoginsController
{
    private const string FIXED = 'Logins can\'t be changed in this demo.';

    private const array SHOWN = ['id', 'name', 'email', 'role', 'staff_id'];

    public function index(Request $request)
    {
        Access::of($request->user())->owner();

        return User::query()->orderBy('name')->get(self::SHOWN);
    }

    public function store(Request $request)
    {
        Access::of($request->user())->owner();
        Demo::closed(self::FIXED);

        return response()->json($this->save(new User, $request, true), 201);
    }

    public function update(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        Demo::closed(self::FIXED);

        return $this->save($this->find($id), $request, false);
    }

    public function destroy(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        Demo::closed(self::FIXED);
        if ($id === $request->user()->id) {
            throw new Refused('You can\'t remove your own login.');
        }
        $this->find($id)->delete();
        $this->signOut($id);

        return response()->noContent();
    }

    private function find(int $id): User
    {
        return User::query()->find($id) ?? throw new Refused('There is no such login.', 404);
    }

    private function save(User $user, Request $request, bool $new): array
    {
        $need = $new ? 'required' : 'sometimes|required';
        $in = $request->validate([
            'name' => "$need|string|max:190", 'email' => [...explode('|', $need), 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'role' => "$need|in:owner,office,worker", 'password' => "$need|string|min:10|max:200",
            'staff_id' => ['nullable', 'integer', 'exists:staff,id', Rule::unique('users')->ignore($user->id)],
        ], ['staff_id.unique' => 'This staff member already has a login.', 'password.min' => 'Use at least 10 characters.']);
        $user->fill(array_intersect_key($in, array_flip(['name', 'email', 'password'])));
        $user->role = $in['role'] ?? $user->role;
        $user->staff_id = array_key_exists('staff_id', $in) ? $in['staff_id'] : $user->staff_id;
        if ($user->role === 'worker' && $user->staff_id === null) {
            throw new Refused('A field worker\'s login needs a staff member, or they would see nothing.');
        }
        if (! $new && $user->id === $request->user()->id && $user->role !== 'owner') {
            throw new Refused('You can\'t take the owner role from yourself.');
        }
        $signOut = ! $new && $user->isDirty(['password', 'role', 'staff_id']) && $user->id !== $request->user()->id;
        $user->save();
        $signOut && $this->signOut($user->id);

        return $user->only(self::SHOWN);
    }

    /** A changed or removed login ends where it is still open. */
    private function signOut(int $id): void
    {
        DB::table('sessions')->where('user_id', $id)->delete();
    }
}
