<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff/admins/Index', [
            'admins' => User::with('role')->whereNotNull('role_id')->orderBy('name')->get()->map(fn (User $user) => $this->row($user)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('staff/admins/Create', ['roles' => $this->roles()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_handle' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9-]+$/', 'unique:users,user_handle'],
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'role_id' => 'required|exists:roles,id',
            'password' => 'required|string|min:8|confirmed',
        ]);

        User::create($validated + ['status' => 'admin']);

        return to_route('staff.admins.index')->with('success', 'Admin created successfully.');
    }

    /** Takes the role away. The account and everything it wrote stay. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot remove your own admin role.');
        }

        $user->update(['role_id' => null, 'status' => 'user']);

        return to_route('staff.admins.index')->with('success', 'Admin role removed. The account is a regular user again.');
    }

    public function promoteList(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        $users = User::whereNull('role_id')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('user_handle', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (User $user) => $this->row($user));

        return Inertia::render('staff/admins/Promote', ['users' => $users, 'roles' => $this->roles(), 'search' => $search]);
    }

    public function promote(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role_id' => 'required|exists:roles,id']);
        abort_if($user->is($request->user()), 403);

        $user->update($data + ['status' => 'admin']);

        return to_route('staff.admins.index')->with('success', "User '{$user->user_handle}' promoted successfully.");
    }

    private function roles()
    {
        return Role::orderBy('name')->get(['id', 'name']);
    }

    private function row(User $user): array
    {
        return $user->only(['user_handle', 'name', 'email']) + ['role' => $user->role?->name];
    }
}
