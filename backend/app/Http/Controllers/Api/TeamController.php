<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    private const FIELDS = ['id', 'name', 'email', 'role', 'active'];

    public function index()
    {
        return User::orderBy('name')->get(self::FIELDS);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'role' => ['required', Rule::in(User::ROLES)],
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = new User();
            $user->forceFill($data + ['active' => true])->save();
            AuditEvent::record('user.created', $user);
            return $user;
        });
        return response()->json($user->only(self::FIELDS), 201);
    }

    public function update(Request $request, User $user)
    {
        $changes = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(User::ROLES)],
            'active' => ['sometimes', 'required', 'boolean'],
        ]);
        if (! $changes) throw ValidationException::withMessages(['role' => 'Informe uma alteração.']);
        DB::transaction(function () use ($request, $user, $changes) {
            // Recheck both accounts under the same locks even for simultaneous admin edits.
            $accounts = User::whereKey([$request->user()->id, $user->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts->get($request->user()->id);
            abort_unless($actor?->active && $actor->role === User::ROLE_ADMIN, 403);
            $target = $accounts->get($user->id);
            abort_unless($target, 404);
            $target->forceFill($changes);
            if ($actor->id === $target->id && (! $target->active || $target->role !== User::ROLE_ADMIN)) {
                throw ValidationException::withMessages(['role' => 'Sua conta precisa manter o acesso administrativo.']);
            }
            if ($target->isDirty()) {
                $target->save();
                AuditEvent::record('user.updated', $target);
            }
        }, 3);
        return $user->refresh()->only(self::FIELDS);
    }
}
